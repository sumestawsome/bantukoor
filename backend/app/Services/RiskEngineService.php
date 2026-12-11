<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventMember;
use App\Models\Task;
use App\Models\TaskStatusLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class RiskEngineService
{
    public const WEIGHTS = [
        'deadline_urgency' => 35,
        'status_and_sla' => 25,
        'pic_workload' => 20,
        'checklist_progress' => 10,
        'revision_frequency' => 5,
        'priority' => 5,
    ];

    public static function bumpCacheVersion(): void
    {
        $cur = (int) Cache::get('bantukoor:risk_cache_ver', 1);
        Cache::forever('bantukoor:risk_cache_ver', $cur + 1);
    }

    /**
     * Hitung ringkasan risiko deterministik untuk dashboard & export sesuai cakupan RBAC user.
     */
    public function analyzeForUser(User $user, array $filters = []): array
    {
        $ver = (int) Cache::get('bantukoor:risk_cache_ver', 1);
        $filterHash = md5(json_encode($filters));
        $cacheKey = "bantukoor:risk_summary:v{$ver}:u{$user->id}:{$filterHash}";

        return Cache::remember($cacheKey, 60, function () use ($user, $filters) {
            return $this->computeAnalysis($user, $filters);
        });
    }

    /**
     * Hitung skor risiko (0-100) untuk koleksi Task secara batch tanpa N+1 query.
     */
    public function evaluateTasksCollection(Collection $tasks): Collection
    {
        if ($tasks->isEmpty()) {
            return collect();
        }

        $nowWita = Carbon::now('Asia/Makassar');
        $workloadMap = $this->buildPicWorkloadMap($tasks, $nowWita);

        return $tasks->map(function (Task $task) use ($nowWita, $workloadMap) {
            return $this->scoreSingleTask($task, $nowWita, $workloadMap);
        });
    }

    private function computeAnalysis(User $user, array $filters): array
    {
        $nowWita = Carbon::now('Asia/Makassar');
        $query = $this->buildScopedTaskQuery($user, $filters);

        $tasks = $query->with([
            'pic:id,name',
            'pics:id,name',
            'coordinator:id,name',
            'event:id,name,event_date,status',
            'division:id,name',
            'checklists:id,task_id,is_done',
            'statusLogs:id,task_id,to_status,created_at',
        ])->get();

        $evaluated = $this->evaluateTasksCollection($tasks);

        $activeEvaluated = $evaluated->where('active_risk', true)->values();
        $lowCount = $activeEvaluated->where('risk_level', 'LOW')->count();
        $mediumCount = $activeEvaluated->where('risk_level', 'MEDIUM')->count();
        $highCount = $activeEvaluated->where('risk_level', 'HIGH')->count();
        $criticalCount = $activeEvaluated->where('risk_level', 'CRITICAL')->count();

        $priorityActions = $activeEvaluated
            ->sortByDesc('risk_score')
            ->take(10)
            ->values()
            ->all();

        // Hitung beban kerja PIC berdasarkan tugas aktif yang belum approved
        $picStats = [];
        foreach ($tasks->where('status', '!=', 'approved') as $task) {
            $assignedPics = $task->pics->isNotEmpty() ? $task->pics : ($task->pic ? collect([$task->pic]) : collect());
            foreach ($assignedPics as $pic) {
                $pid = (int) $pic->id;
                if (! isset($picStats[$pid])) {
                    $picStats[$pid] = [
                        'pic_id' => $pid,
                        'pic_name' => $pic->name,
                        'active_tasks' => 0,
                        'near_deadline_tasks' => 0,
                        'overdue_tasks' => 0,
                    ];
                }
                $picStats[$pid]['active_tasks']++;
                if ($task->deadline) {
                    if ($task->deadline->lt($nowWita)) {
                        $picStats[$pid]['overdue_tasks']++;
                    } elseif ($task->deadline->lte($nowWita->copy()->addDays(3))) {
                        $picStats[$pid]['near_deadline_tasks']++;
                    }
                }
            }
        }

        usort($picStats, fn ($a, $b) => $b['active_tasks'] <=> $a['active_tasks']);

        return [
            'disclaimer' => 'Risk score (0-100) merupakan indikator operasional deterministik berbasis aturan, bukan prediksi probabilistik.',
            'weights' => self::WEIGHTS,
            'metrics' => [
                'total_evaluated' => $tasks->count(),
                'at_risk_count' => $mediumCount + $highCount + $criticalCount,
                'low_count' => $lowCount,
                'medium_count' => $mediumCount,
                'high_count' => $highCount,
                'critical_count' => $criticalCount,
                'near_deadline_count' => $activeEvaluated->where('is_near_deadline', true)->count(),
                'overdue_count' => $activeEvaluated->where('is_overdue', true)->count(),
                'stuck_count' => $tasks->whereIn('status', ['stuck', 'butuh_bantuan'])->count(),
            ],
            'pic_workloads' => array_slice(array_values($picStats), 0, 8),
            'priority_actions' => $priorityActions,
        ];
    }

    public function buildScopedTaskQuery(User $user, array $filters = [])
    {
        $isGlobalManager = in_array($user->global_role, ['super_admin', 'koordinator_divisi', 'sekretaris_divisi'], true);

        $query = Task::query();
        if (empty($filters['include_archived'])) {
            $query->where('is_archived', false);
        }

        if (! $isGlobalManager) {
            $memberEventIds = EventMember::where('user_id', $user->id)->pluck('event_id')->all();
            $ownedEventIds = Event::where(function ($q) use ($user) {
                $q->where('coordinator_id', $user->id)
                    ->orWhere('secretary_id', $user->id)
                    ->orWhere('created_by', $user->id);
            })->pluck('id')->all();
            $allowedEventIds = array_values(array_unique(array_merge($memberEventIds, $ownedEventIds)));

            $query->where(function ($q) use ($user, $allowedEventIds) {
                $q->where('pic_id', $user->id)
                    ->orWhereHas('pics', fn ($pq) => $pq->where('users.id', $user->id));
                if (! empty($allowedEventIds)) {
                    $q->orWhereIn('event_id', $allowedEventIds);
                }
                if ($user->division_id) {
                    $q->orWhere('division_id', $user->division_id);
                }
            });
        }

        if (! empty($filters['event_id'])) {
            $query->where('event_id', (int) $filters['event_id']);
        }
        if (! empty($filters['division_id'])) {
            $query->where('division_id', (int) $filters['division_id']);
        }
        if (! empty($filters['pic_id'])) {
            $picId = (int) $filters['pic_id'];
            $query->where(function ($q) use ($picId) {
                $q->where('pic_id', $picId)
                    ->orWhereHas('pics', fn ($pq) => $pq->where('users.id', $picId));
            });
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['priority'])) {
            $query->where('priority', $filters['priority']);
        }
        if (! empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        return $query;
    }

    private function buildPicWorkloadMap(Collection $tasks, Carbon $nowWita): array
    {
        $picIds = [];
        foreach ($tasks as $t) {
            if ($t->pic_id) {
                $picIds[] = (int) $t->pic_id;
            }
            if ($t->relationLoaded('pics')) {
                foreach ($t->pics as $p) {
                    $picIds[] = (int) $p->id;
                }
            }
        }
        $picIds = array_values(array_unique($picIds));
        if (empty($picIds)) {
            return [];
        }

        // Ambil seluruh tugas aktif milik PIC terkait sekaligus (1 query agregasi tanpa N+1)
        $activePicTasks = Task::with(['pics:id'])
            ->where('is_archived', false)
            ->where('status', '!=', 'approved')
            ->where(function ($q) use ($picIds) {
                $q->whereIn('pic_id', $picIds)
                    ->orWhereHas('pics', fn ($pq) => $pq->whereIn('users.id', $picIds));
            })
            ->get(['id', 'pic_id', 'deadline']);

        $map = [];
        foreach ($activePicTasks as $pt) {
            $owners = $pt->pics->pluck('id')->push($pt->pic_id)->filter()->unique();
            foreach ($owners as $oid) {
                $id = (int) $oid;
                if (! in_array($id, $picIds, true)) {
                    continue;
                }
                if (! isset($map[$id])) {
                    $map[$id] = ['active_count' => 0, 'window_deadlines' => []];
                }
                $map[$id]['active_count']++;
                if ($pt->deadline) {
                    $map[$id]['window_deadlines'][] = $pt->deadline->copy()->timezone('Asia/Makassar');
                }
            }
        }

        return $map;
    }

    private function scoreSingleTask(Task $task, Carbon $nowWita, array $workloadMap): array
    {
        $pics = $task->pics && $task->pics->isNotEmpty()
            ? $task->pics
            : ($task->pic ? collect([$task->pic]) : collect());
        $picName = $pics->isNotEmpty() ? $pics->pluck('name')->implode(', ') : 'Belum ditugaskan';
        $primaryPicId = (int) ($pics->first()?->id ?? $task->pic_id ?? 0);

        $checklistTotal = $task->checklists ? $task->checklists->count() : 0;
        $checklistDone = $task->checklists ? $task->checklists->where('is_done', true)->count() : 0;

        $revisionCount = $task->statusLogs
            ? $task->statusLogs->where('to_status', 'perlu_revisi')->count()
            : 0;

        if ($task->status === 'approved') {
            return [
                'task_id' => $task->id,
                'name' => $task->name,
                'event_name' => $task->event?->name,
                'division_name' => $task->division?->name,
                'pic_name' => $picName,
                'status' => $task->status,
                'priority' => $task->priority,
                'deadline_wita' => $task->deadline?->copy()->timezone('Asia/Makassar')->format('d M Y, H:i').' WITA',
                'checklist_total' => $checklistTotal,
                'checklist_done' => $checklistDone,
                'revision_count' => $revisionCount,
                'active_risk' => false,
                'is_overdue' => false,
                'is_near_deadline' => false,
                'risk_score' => 0,
                'risk_level' => 'LOW',
                'risk_explanation' => 'Tugas telah selesai (approved).',
                'factors' => [],
                'workspace_url' => WhatsappMessageTemplates::buildTaskWorkspaceUrl($task, false),
            ];
        }

        $reasons = [];
        $factors = [];

        // 1. Deadline Urgency / Overdue (35%)
        $deadlinePoints = 0;
        $isOverdue = false;
        $isNearDeadline = false;

        if (! $task->deadline) {
            $deadlinePoints = 10;
            $reasons[] = 'belum memiliki tenggat waktu';
            $deadlineDetail = 'Belum ada tenggat (10/35)';
        } else {
            $deadlineWita = $task->deadline->copy()->timezone('Asia/Makassar');
            $hoursDiff = (int) $nowWita->diffInHours($deadlineWita, false);

            if ($hoursDiff < 0) {
                $isOverdue = true;
                $overdueDays = max(1, (int) ceil(abs($hoursDiff) / 24));
                $deadlinePoints = 35;
                $reasons[] = "terlambat {$overdueDays} hari";
                $deadlineDetail = "Overdue {$overdueDays} hari (35/35)";
            } elseif ($hoursDiff <= 24) {
                $isNearDeadline = true;
                $deadlinePoints = 31;
                $reasons[] = 'deadline <= 24 jam (Hari-H / H-1)';
                $deadlineDetail = 'H-0 / H-1 (31/35)';
            } elseif ($hoursDiff <= 72) {
                $isNearDeadline = true;
                $deadlinePoints = 24;
                $reasons[] = 'deadline <= 3 hari (H-3)';
                $deadlineDetail = 'H-3 (24/35)';
            } elseif ($hoursDiff <= 168) {
                $deadlinePoints = 14;
                $reasons[] = 'deadline <= 7 hari';
                $deadlineDetail = 'H-7 (14/35)';
            } else {
                $deadlinePoints = 4;
                $deadlineDetail = 'Deadline > 7 hari (4/35)';
            }
        }
        $factors[] = ['key' => 'deadline_urgency', 'label' => 'Urgensi Deadline', 'weight' => 35, 'points' => $deadlinePoints, 'detail' => $deadlineDetail];

        // 2. Status & SLA Duration (25%)
        $statusPoints = 0;
        /** @var ?TaskStatusLog $latestStatusLog */
        $latestStatusLog = $task->statusLogs
            ? $task->statusLogs->where('to_status', $task->status)->sortByDesc('id')->first()
            : null;
        $statusSince = $latestStatusLog?->created_at ?? $task->updated_at ?? $task->created_at;
        $hoursInStatus = $statusSince ? (int) $statusSince->copy()->timezone('Asia/Makassar')->diffInHours($nowWita, false) : 0;

        if (in_array($task->status, ['stuck', 'butuh_bantuan'], true)) {
            $statusPoints = $hoursInStatus >= 12 ? 25 : 19;
            $reasons[] = $hoursInStatus >= 12 ? "status {$task->status} > 12 jam ({$hoursInStatus}j)" : "status {$task->status}";
            $statusDetail = "{$task->status} ({$hoursInStatus} jam)";
        } elseif ($task->status === 'perlu_revisi') {
            $statusPoints = 21;
            $reasons[] = 'sedang menunggu perbaikan revisi';
            $statusDetail = 'Perlu revisi';
        } elseif ($task->status === 'menunggu_materi') {
            $statusPoints = $hoursInStatus >= 24 ? 19 : 13;
            if ($hoursInStatus >= 24) {
                $reasons[] = "menunggu materi > 24 jam ({$hoursInStatus}j)";
            }
            $statusDetail = "Menunggu materi ({$hoursInStatus} jam)";
        } elseif ($task->status === 'menunggu_approval') {
            $statusPoints = $hoursInStatus >= 24 ? 14 : 6;
            if ($hoursInStatus >= 24) {
                $reasons[] = "menunggu approval > 24 jam ({$hoursInStatus}j)";
            }
            $statusDetail = "Waiting review ({$hoursInStatus} jam)";
        } elseif ($task->status === 'belum_dimulai') {
            $statusPoints = 15;
            $reasons[] = 'belum dimulai';
            $statusDetail = 'Belum dimulai';
        } else {
            $statusPoints = 6;
            $statusDetail = $task->status;
        }
        $factors[] = ['key' => 'status_and_sla', 'label' => 'Status & SLA', 'weight' => 25, 'points' => $statusPoints, 'detail' => $statusDetail];

        // 3. PIC Workload & Concurrent Deadlines (20%)
        $workloadPoints = 0;
        if ($primaryPicId <= 0) {
            $workloadPoints = 14;
            $reasons[] = 'belum memiliki PIC';
            $workloadDetail = 'Belum ada PIC (14/20)';
        } else {
            $picLoad = $workloadMap[$primaryPicId] ?? ['active_count' => 1, 'window_deadlines' => []];
            $activeCount = (int) $picLoad['active_count'];
            $concurrentWindow = 0;
            if ($task->deadline) {
                $dWita = $task->deadline->copy()->timezone('Asia/Makassar');
                foreach ($picLoad['window_deadlines'] as $otherDeadline) {
                    if (abs($dWita->diffInDays($otherDeadline, false)) <= 2) {
                        $concurrentWindow++;
                    }
                }
            }

            if ($activeCount >= 5 || $concurrentWindow >= 3) {
                $workloadPoints = 20;
                $reasons[] = "PIC memiliki {$activeCount} tugas aktif";
            } elseif ($activeCount >= 3 || $concurrentWindow >= 2) {
                $workloadPoints = 13;
                $reasons[] = "PIC memegang {$activeCount} tugas aktif";
            } elseif ($activeCount === 2) {
                $workloadPoints = 7;
            } else {
                $workloadPoints = 2;
            }
            $workloadDetail = "{$activeCount} tugas aktif ({$concurrentWindow} di rentang ±2 hari)";
        }
        $factors[] = ['key' => 'pic_workload', 'label' => 'Beban PIC', 'weight' => 20, 'points' => $workloadPoints, 'detail' => $workloadDetail];

        // 4. Checklist Progress (10%) — Jika tidak ada checklist (total=0), JANGAN dihitung tidak selesai!
        $checklistPoints = 0;
        if ($checklistTotal === 0) {
            $checklistPoints = 0;
            $checklistDetail = 'Tidak ada checklist (0/10)';
        } else {
            $ratioRemaining = ($checklistTotal - $checklistDone) / $checklistTotal;
            $checklistPoints = (int) round($ratioRemaining * 10);
            if ($ratioRemaining >= 0.7 && ($isNearDeadline || $isOverdue)) {
                $reasons[] = "checklist baru {$checklistDone}/{$checklistTotal}";
            }
            $checklistDetail = "{$checklistDone}/{$checklistTotal} selesai ({$checklistPoints}/10)";
        }
        $factors[] = ['key' => 'checklist_progress', 'label' => 'Progres Checklist', 'weight' => 10, 'points' => $checklistPoints, 'detail' => $checklistDetail];

        // 5. Revision Frequency (5%)
        $revisionPoints = match (true) {
            $revisionCount >= 3 => 5,
            $revisionCount === 2 => 4,
            $revisionCount === 1 => 2,
            default => 0,
        };
        if ($revisionCount >= 2) {
            $reasons[] = "sudah {$revisionCount}x revisi";
        }
        $factors[] = ['key' => 'revision_frequency', 'label' => 'Frekuensi Revisi', 'weight' => 5, 'points' => $revisionPoints, 'detail' => "{$revisionCount}x revisi ({$revisionPoints}/5)"];

        // 6. Priority (5%)
        $priorityPoints = match ($task->priority) {
            'kritis' => 5,
            'tinggi' => 4,
            'sedang' => 2,
            default => 1,
        };
        $factors[] = ['key' => 'priority', 'label' => 'Prioritas', 'weight' => 5, 'points' => $priorityPoints, 'detail' => strtoupper((string) $task->priority)." ({$priorityPoints}/5)"];

        $totalScore = min(100, $deadlinePoints + $statusPoints + $workloadPoints + $checklistPoints + $revisionPoints + $priorityPoints);

        // Overdue wajib punya indikator risiko tinggi minimal (>= 65)
        if ($isOverdue && $totalScore < 65) {
            $totalScore = 65;
        }

        $riskLevel = match (true) {
            $totalScore >= 75 => 'CRITICAL',
            $totalScore >= 50 => 'HIGH',
            $totalScore >= 25 => 'MEDIUM',
            default => 'LOW',
        };

        $explanation = ! empty($reasons)
            ? 'Risiko '.strtolower($riskLevel).' karena '.implode(', ', array_slice($reasons, 0, 3)).'.'
            : 'Progres tugas terpantau stabil tanpa faktor risiko kritis.';

        return [
            'task_id' => $task->id,
            'name' => $task->name,
            'event_name' => $task->event?->name,
            'division_name' => $task->division?->name,
            'pic_name' => $picName,
            'status' => $task->status,
            'priority' => $task->priority,
            'deadline_wita' => $task->deadline ? $task->deadline->copy()->timezone('Asia/Makassar')->format('d M Y, H:i').' WITA' : 'Tanpa tenggat',
            'checklist_total' => $checklistTotal,
            'checklist_done' => $checklistDone,
            'revision_count' => $revisionCount,
            'active_risk' => true,
            'is_overdue' => $isOverdue,
            'is_near_deadline' => $isNearDeadline,
            'risk_score' => $totalScore,
            'risk_level' => $riskLevel,
            'risk_explanation' => $explanation,
            'factors' => $factors,
            'workspace_url' => WhatsappMessageTemplates::buildTaskWorkspaceUrl($task, false),
        ];
    }
}
