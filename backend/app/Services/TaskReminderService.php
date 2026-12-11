<?php

namespace App\Services;

use App\Models\Division;
use App\Models\Event;
use App\Models\Task;
use App\Models\TaskStatusLog;
use App\Models\User;
use App\Models\WhatsappLog;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class TaskReminderService
{
    public function __construct(
        protected WhatsappGatewayService $gatewayService
    ) {}

    /**
     * Hitung milestone tenggat tugas berdasarkan kalender WITA (Asia/Makassar).
     */
    public function calculateMilestone(Task $task): ?array
    {
        if ($task->is_archived || $task->status === 'approved' || ! $task->deadline) {
            return null;
        }

        $nowWita = Carbon::now('Asia/Makassar')->startOfDay();
        $deadlineWita = $task->deadline->copy()->timezone('Asia/Makassar')->startOfDay();
        $diffDays = (int) $nowWita->diffInDays($deadlineWita, false);

        if ($diffDays < 0) {
            $daysOverdue = abs($diffDays);

            return [
                'key' => 'overdue',
                'badge' => '[OVERDUE]',
                'label' => "Terlambat {$daysOverdue} hari",
                'diff_days' => $diffDays,
                'urgent' => true,
            ];
        }

        return match ($diffDays) {
            0 => [
                'key' => 'hari_h',
                'badge' => '[HARI-H]',
                'label' => 'Hari Ini (Deadline Hari-H)',
                'diff_days' => 0,
                'urgent' => true,
            ],
            1 => [
                'key' => 'h-1',
                'badge' => '[H-1]',
                'label' => 'Besok (1 Hari Lagi)',
                'diff_days' => 1,
                'urgent' => true,
            ],
            3 => [
                'key' => 'h-3',
                'badge' => '[H-3]',
                'label' => '3 Hari Lagi',
                'diff_days' => 3,
                'urgent' => false,
            ],
            5 => [
                'key' => 'h-5',
                'badge' => '[H-5]',
                'label' => '5 Hari Lagi',
                'diff_days' => 5,
                'urgent' => false,
            ],
            7 => [
                'key' => 'h-7',
                'badge' => '[H-7]',
                'label' => '7 Hari Lagi (1 Minggu)',
                'diff_days' => 7,
                'urgent' => false,
            ],
            default => null,
        };
    }

    /**
     * Jalankan reminder harian terjadwal (12.00 WITA):
     * 1) Digest milestone grup,
     * 2) Eskalasi SLA status macet/tertahan,
     * 3) Digest acara kosong & tugas tanpa tenggat,
     * 4) Personal DM PIC (H-3 belum_dimulai & H-1 belum menunggu_approval/approved),
     * dengan Silent Skip otomatis bila seluruh antrean kosong.
     */
    public function sendScheduledReminders(bool $dryRun = false): array
    {
        $nowWita = Carbon::now('Asia/Makassar');
        $witaStartUtc = $nowWita->copy()->startOfDay()->utc();
        $witaEndUtc = $nowWita->copy()->endOfDay()->utc();

        $config = $this->gatewayService->getConfig();
        $skippedAntiSpamCount = 0;

        // ------------------------------------------------------------------
        // 1. TUGAS AKTIF & EVALUASI MILESTONE DIGEST + PERSONAL DM PIC
        // ------------------------------------------------------------------
        $deadlineTasks = Task::with([
            'pic',
            'pics',
            'coordinator',
            'event.coordinator',
            'event.secretary',
            'division.coordinator',
            'ormawa',
        ])
            ->where('is_archived', false)
            ->where('status', '!=', 'approved')
            ->whereNotNull('deadline')
            ->orderBy('deadline', 'asc')
            ->get();

        $eligibleItems = [];
        $dmCandidates = [];

        foreach ($deadlineTasks as $task) {
            $milestone = $this->calculateMilestone($task);
            if (! $milestone) {
                continue;
            }

            // Anti-Spam Grup Digest
            $alreadySentGroupToday = WhatsappLog::where('task_id', $task->id)
                ->where('milestone', $milestone['key'])
                ->whereIn('type', ['task_milestone_recorded', 'reminder_digest', 'reminder'])
                ->whereBetween('created_at', [$witaStartUtc, $witaEndUtc])
                ->exists();

            if ($alreadySentGroupToday && ! $dryRun) {
                $skippedAntiSpamCount++;
            } else {
                $eligibleItems[] = [
                    'task' => $task,
                    'milestone' => $milestone,
                ];
            }

            // Cek kriteria Personal DM PIC (H-3 masih belum_dimulai ATAU H-1 belum menunggu_approval/approved)
            $dmKey = null;
            if ($milestone['key'] === 'h-3' && $task->status === 'belum_dimulai') {
                $dmKey = 'dm_h3';
            } elseif (
                $milestone['key'] === 'h-1'
                && ! in_array($task->status, ['menunggu_approval', 'approved'], true)
            ) {
                $dmKey = 'dm_h1';
            }

            if ($dmKey !== null) {
                $alreadySentDmToday = WhatsappLog::where('task_id', $task->id)
                    ->where('type', 'personal_dm_reminder')
                    ->where('milestone', $dmKey)
                    ->whereBetween('created_at', [$witaStartUtc, $witaEndUtc])
                    ->exists();

                if ($alreadySentDmToday && ! $dryRun) {
                    $skippedAntiSpamCount++;
                } else {
                    $pics = $this->resolveTaskPicsWithValidPhone($task);
                    $dmCandidates[] = [
                        'task' => $task,
                        'milestone' => $milestone,
                        'dm_key' => $dmKey,
                        'pics' => $pics,
                    ];
                }
            }
        }

        // ------------------------------------------------------------------
        // 2. EVALUASI ESKALASI SLA OTOMATIS
        // ------------------------------------------------------------------
        $slaCandidates = $this->collectSlaEscalationCandidates(
            $nowWita,
            $witaStartUtc,
            $witaEndUtc,
            $dryRun,
            $skippedAntiSpamCount
        );

        // ------------------------------------------------------------------
        // 3. EVALUASI DIGEST ACARA KOSONG & TUGAS TANPA TENGGAT
        // ------------------------------------------------------------------
        $emptyEventCandidates = $this->collectEmptyEventCandidates(
            $witaStartUtc,
            $witaEndUtc,
            $dryRun,
            $skippedAntiSpamCount
        );

        $noDeadlineCandidates = $this->collectNoDeadlineDigestCandidates(
            $witaStartUtc,
            $witaEndUtc,
            $dryRun,
            $skippedAntiSpamCount
        );

        // ------------------------------------------------------------------
        // 4. SILENT SKIP BILA TIDAK ADA ITEM AKTIF SAMA SEKALI
        // ------------------------------------------------------------------
        if (
            empty($eligibleItems)
            && empty($slaCandidates)
            && empty($emptyEventCandidates)
            && empty($noDeadlineCandidates)
            && empty($dmCandidates)
        ) {
            return [
                'success' => true,
                'skipped' => true,
                'dry_run' => $dryRun,
                'message' => 'Silent skip: tidak ada tugas aktif, eskalasi SLA, digest acara, atau DM PIC yang perlu dikirim hari ini.',
                'groups_count' => 0,
                'tasks_count' => 0,
                'sla_escalations_count' => 0,
                'empty_events_count' => 0,
                'no_deadline_groups_count' => 0,
                'personal_dms_count' => 0,
                'skipped_anti_spam' => $skippedAntiSpamCount,
                'dispatches' => [],
                'details' => [
                    'sla_escalations' => [],
                    'empty_events' => [],
                    'no_deadline_digests' => [],
                    'personal_dms' => [],
                ],
            ];
        }

        // ------------------------------------------------------------------
        // 5. EKSEKUSI PENGIRIMAN GRUP DIGEST MILESTONE
        // ------------------------------------------------------------------
        $dispatches = $this->dispatchGroupMilestoneDigests($eligibleItems, $config, $dryRun);

        // ------------------------------------------------------------------
        // 6. EKSEKUSI ESKALASI SLA GRUP
        // ------------------------------------------------------------------
        $slaResults = $this->dispatchSlaEscalations($slaCandidates, $dryRun);

        // ------------------------------------------------------------------
        // 7. EKSEKUSI DIGEST KELENGKAPAN ACARA & TANPA TENGGAT
        // ------------------------------------------------------------------
        $emptyEventResults = $this->dispatchEmptyEventDigests($emptyEventCandidates, $config, $dryRun);
        $noDeadlineResults = $this->dispatchNoDeadlineDigests($noDeadlineCandidates, $config, $dryRun);

        // ------------------------------------------------------------------
        // 8. EKSEKUSI PERSONAL DM KE PIC
        // ------------------------------------------------------------------
        $personalDmResults = $this->dispatchPersonalPicReminders($dmCandidates, $config, $dryRun);

        return [
            'success' => true,
            'skipped' => false,
            'dry_run' => $dryRun,
            'message' => 'Proses Smart Reminder & SLA Escalation berhasil dieksekusi.',
            'groups_count' => count($dispatches),
            'tasks_count' => count($eligibleItems),
            'sla_escalations_count' => count($slaResults),
            'empty_events_count' => count($emptyEventResults),
            'no_deadline_groups_count' => count($noDeadlineResults),
            'personal_dms_count' => count($personalDmResults),
            'skipped_anti_spam' => $skippedAntiSpamCount,
            'dispatches' => $dispatches,
            'details' => [
                'sla_escalations' => $slaResults,
                'empty_events' => $emptyEventResults,
                'no_deadline_digests' => $noDeadlineResults,
                'personal_dms' => $personalDmResults,
            ],
        ];
    }

    /**
     * Kirim pemicu notifikasi instan saat job desk baru dibuat atau diperbarui dengan tenggat mendesak.
     */
    public function sendInstantReminderForTask(Task $task): ?array
    {
        $milestone = $this->calculateMilestone($task);
        if (! $milestone) {
            return null;
        }

        $event = $task->event;
        $division = $task->division;
        $targetResolution = $this->gatewayService->resolveTargetGroup($event, $division);
        $target = $targetResolution['target'];
        $contextLabel = $targetResolution['context_label'];

        $message = $this->buildInstantTaskMessage($task, $milestone, $contextLabel);

        $sendResult = $this->gatewayService->sendMessage($target, $message, [
            'type' => 'instant_reminder',
            'milestone' => $milestone['key'],
            'event_id' => $event?->id,
            'division_id' => $division?->id,
            'task_id' => $task->id,
            'context_label' => $contextLabel,
        ]);

        return [
            'sent' => true,
            'milestone' => $milestone,
            'target' => $target,
            'status' => $sendResult['status'],
            'log_id' => $sendResult['log_id'] ?? null,
        ];
    }

    /**
     * Bangun teks pesan rekap harian per grup WhatsApp.
     */
    public function buildGroupDigestMessage(Collection $items, string $contextLabel): string
    {
        return WhatsappMessageTemplates::scheduledReminderDigest($items, $contextLabel);
    }

    /**
     * Bangun pesan pengingat instan khusus untuk satu tugas mendesak.
     */
    public function buildInstantTaskMessage(Task $task, array $milestone, string $contextLabel): string
    {
        return WhatsappMessageTemplates::instantUrgentReminder($task, $milestone, $contextLabel);
    }

    /**
     * Kelompokkan & kirim rekap reminder milestone per grup WhatsApp.
     */
    private function dispatchGroupMilestoneDigests(array $eligibleItems, array $config, bool $dryRun): array
    {
        if (empty($eligibleItems)) {
            return [];
        }

        $grouped = collect($eligibleItems)->groupBy(function ($item) {
            $task = $item['task'];
            if ($task->event_id) {
                return 'event_'.$task->event_id;
            }
            if ($task->division_id) {
                return 'division_'.$task->division_id;
            }

            return 'default_general';
        });

        $dispatches = [];

        foreach ($grouped as $groupKey => $items) {
            /** @var Collection $items */
            $firstTask = $items->first()['task'];
            $event = $firstTask->event;
            $division = $firstTask->division;

            $targetResolution = $this->gatewayService->resolveTargetGroup($event, $division);
            $target = $targetResolution['target'];
            $contextLabel = $targetResolution['context_label'];

            $message = $this->buildGroupDigestMessage($items, $contextLabel);

            $dispatchInfo = [
                'group_key' => $groupKey,
                'target' => $target,
                'context_label' => $contextLabel,
                'mode' => $targetResolution['mode'],
                'tasks_count' => $items->count(),
                'message_preview' => $message,
                'status' => 'pending',
                'log_ids' => [],
            ];

            if ($dryRun) {
                $dispatchInfo['status'] = 'dry_run_preview';
            } else {
                try {
                    $sendResult = $this->gatewayService->sendMessage($target, $message, [
                        'type' => 'reminder_digest',
                        'milestone' => 'daily_digest',
                        'event_id' => $event?->id,
                        'division_id' => $division?->id,
                        'context_label' => $contextLabel,
                    ]);

                    $dispatchInfo['status'] = $sendResult['status'];
                    $dispatchInfo['log_id'] = $sendResult['log_id'] ?? null;
                    $dispatchInfo['error'] = $sendResult['error'] ?? null;

                    foreach ($items as $item) {
                        $t = $item['task'];
                        $m = $item['milestone'];

                        WhatsappLog::create([
                            'type' => 'task_milestone_recorded',
                            'milestone' => $m['key'],
                            'environment' => $targetResolution['mode'],
                            'event_id' => $event?->id,
                            'division_id' => $division?->id,
                            'task_id' => $t->id,
                            'recipient' => $target ?: '(Digest Group)',
                            'message' => "Tugas \"{$t->name}\" masuk pengingat {$m['badge']}",
                            'status' => $sendResult['status'],
                            'provider' => $config['provider'],
                            'sent_at' => now(),
                        ]);
                    }
                } catch (\Throwable $e) {
                    $dispatchInfo['status'] = 'failed';
                    $dispatchInfo['error'] = $e->getMessage();
                    Log::warning("Group milestone digest failed ({$groupKey}): ".$e->getMessage());
                }
            }

            $dispatches[] = $dispatchInfo;
        }

        return $dispatches;
    }

    /**
     * Kumpulkan kandidat eskalasi SLA untuk status stuck/butuh_bantuan (>12j),
     * menunggu_materi (>24j), dan menunggu_approval (>24j).
     */
    private function collectSlaEscalationCandidates(
        Carbon $nowWita,
        Carbon $witaStartUtc,
        Carbon $witaEndUtc,
        bool $dryRun,
        int &$skippedAntiSpamCount
    ): array {
        $slaRules = [
            'stuck' => ['key' => 'sla_blocked_12h', 'hours' => 12],
            'butuh_bantuan' => ['key' => 'sla_blocked_12h', 'hours' => 12],
            'menunggu_materi' => ['key' => 'sla_materi_24h', 'hours' => 24],
            'menunggu_approval' => ['key' => 'sla_approval_24h', 'hours' => 24],
        ];

        $tasks = Task::with(['pic', 'pics', 'coordinator', 'event', 'division', 'statusLogs'])
            ->where('is_archived', false)
            ->whereIn('status', array_keys($slaRules))
            ->get();

        $candidates = [];

        foreach ($tasks as $task) {
            $rule = $slaRules[$task->status] ?? null;
            if (! $rule) {
                continue;
            }

            /** @var ?TaskStatusLog $latestStatusLog */
            $latestStatusLog = $task->statusLogs
                ->where('to_status', $task->status)
                ->sortByDesc('id')
                ->first();

            $statusSince = $latestStatusLog?->created_at ?? $task->updated_at ?? $task->created_at;
            if (! $statusSince) {
                continue;
            }

            $statusSinceWita = $statusSince->copy()->timezone('Asia/Makassar');
            $minutesStalled = (int) $statusSinceWita->diffInMinutes($nowWita, false);
            if ($minutesStalled <= ($rule['hours'] * 60)) {
                continue;
            }

            $alreadyEscalatedToday = WhatsappLog::where('task_id', $task->id)
                ->where('type', 'sla_escalation')
                ->where('milestone', $rule['key'])
                ->whereBetween('created_at', [$witaStartUtc, $witaEndUtc])
                ->exists();

            if ($alreadyEscalatedToday && ! $dryRun) {
                $skippedAntiSpamCount++;
                continue;
            }

            $candidates[] = [
                'task' => $task,
                'sla_key' => $rule['key'],
                'threshold_hours' => $rule['hours'],
                'hours_stalled' => (int) floor($minutesStalled / 60),
            ];
        }

        return $candidates;
    }

    /**
     * Kirim pesan eskalasi SLA ke grup WhatsApp acara/divisi terkait.
     */
    private function dispatchSlaEscalations(array $candidates, bool $dryRun): array
    {
        $results = [];

        foreach ($candidates as $item) {
            /** @var Task $task */
            $task = $item['task'];
            $slaKey = $item['sla_key'];
            $hoursStalled = $item['hours_stalled'];

            $targetResolution = $this->gatewayService->resolveTargetGroup($task->event, $task->division);
            $target = $targetResolution['target'];
            $contextLabel = $targetResolution['context_label'];
            $message = WhatsappMessageTemplates::slaEscalation($task, $slaKey, $hoursStalled, $contextLabel);

            $entry = [
                'task_id' => $task->id,
                'task_name' => $task->name,
                'sla_key' => $slaKey,
                'hours_stalled' => $hoursStalled,
                'target' => $target,
                'context_label' => $contextLabel,
                'message_preview' => $message,
                'status' => 'dry_run_preview',
            ];

            if (! $dryRun) {
                try {
                    $sendRes = $this->gatewayService->sendMessage($target, $message, [
                        'type' => 'sla_escalation',
                        'milestone' => $slaKey,
                        'event_id' => $task->event_id,
                        'division_id' => $task->division_id,
                        'task_id' => $task->id,
                        'context_label' => $contextLabel,
                    ]);
                    $entry['status'] = $sendRes['status'];
                    $entry['log_id'] = $sendRes['log_id'] ?? null;
                } catch (\Throwable $e) {
                    $entry['status'] = 'failed';
                    $entry['error'] = $e->getMessage();
                    Log::warning("SLA escalation failed for task #{$task->id}: ".$e->getMessage());
                }
            }

            $results[] = $entry;
        }

        return $results;
    }

    /**
     * Kumpulkan acara aktif (persiapan/berlangsung) yang masih memiliki 0 tugas aktif.
     */
    private function collectEmptyEventCandidates(
        Carbon $witaStartUtc,
        Carbon $witaEndUtc,
        bool $dryRun,
        int &$skippedAntiSpamCount
    ): array {
        $emptyEvents = Event::with(['coordinator', 'secretary', 'division'])
            ->whereIn('status', ['persiapan', 'berlangsung'])
            ->whereDoesntHave('tasks', fn ($q) => $q->where('is_archived', false))
            ->get();

        $candidates = [];

        foreach ($emptyEvents as $event) {
            $alreadySentToday = WhatsappLog::where('event_id', $event->id)
                ->where('type', 'empty_event_digest')
                ->where('milestone', 'empty_event_digest')
                ->whereBetween('created_at', [$witaStartUtc, $witaEndUtc])
                ->exists();

            if ($alreadySentToday && ! $dryRun) {
                $skippedAntiSpamCount++;
                continue;
            }

            $candidates[] = $event;
        }

        return $candidates;
    }

    /**
     * Kirim digest untuk acara aktif yang belum memiliki tugas sama sekali.
     */
    private function dispatchEmptyEventDigests(array $events, array $config, bool $dryRun): array
    {
        $results = [];

        foreach ($events as $event) {
            /** @var Event $event */
            $message = WhatsappMessageTemplates::emptyEventDigest($event);
            $targets = $this->resolveLeaderTargetsOrGroup(
                $event,
                $event->division,
                $event->coordinator,
                $event->secretary,
                $config
            );
            $contextLabel = 'Acara: '.($event->name ?? 'Acara Kepanitiaan');

            foreach ($targets as $targetInfo) {
                $entry = [
                    'event_id' => $event->id,
                    'event_name' => $event->name,
                    'target' => $targetInfo['target'],
                    'recipient_label' => $targetInfo['label'],
                    'message_preview' => $message,
                    'status' => 'dry_run_preview',
                ];

                if (! $dryRun) {
                    try {
                        $sendRes = $this->gatewayService->sendMessage($targetInfo['target'], $message, [
                            'type' => 'empty_event_digest',
                            'milestone' => 'empty_event_digest',
                            'event_id' => $event->id,
                            'division_id' => $event->division_id,
                            'context_label' => "{$contextLabel} ({$targetInfo['label']})",
                        ]);
                        $entry['status'] = $sendRes['status'];
                        $entry['log_id'] = $sendRes['log_id'] ?? null;
                    } catch (\Throwable $e) {
                        $entry['status'] = 'failed';
                        $entry['error'] = $e->getMessage();
                        Log::warning("Empty event digest failed for event #{$event->id}: ".$e->getMessage());
                    }
                }

                $results[] = $entry;
            }
        }

        return $results;
    }

    /**
     * Kumpulkan grup acara/divisi yang memiliki tugas aktif tanpa tenggat waktu (deadline IS NULL).
     */
    private function collectNoDeadlineDigestCandidates(
        Carbon $witaStartUtc,
        Carbon $witaEndUtc,
        bool $dryRun,
        int &$skippedAntiSpamCount
    ): array {
        $tasks = Task::with([
            'pic',
            'pics',
            'coordinator',
            'event.coordinator',
            'event.secretary',
            'division.coordinator',
        ])
            ->where('is_archived', false)
            ->where('status', '!=', 'approved')
            ->whereNull('deadline')
            ->orderBy('created_at', 'asc')
            ->get();

        if ($tasks->isEmpty()) {
            return [];
        }

        $grouped = $tasks->groupBy(function (Task $task) {
            if ($task->event_id) {
                return 'event_'.$task->event_id;
            }
            if ($task->division_id) {
                return 'division_'.$task->division_id;
            }

            return 'general';
        });

        $candidates = [];

        foreach ($grouped as $groupKey => $groupTasks) {
            /** @var Task $firstTask */
            $firstTask = $groupTasks->first();
            $event = $firstTask->event;
            $division = $firstTask->division;

            $logQuery = WhatsappLog::where('type', 'no_deadline_digest')
                ->where('milestone', 'no_deadline_digest')
                ->whereBetween('created_at', [$witaStartUtc, $witaEndUtc]);

            if ($event) {
                $logQuery->where('event_id', $event->id);
            } elseif ($division) {
                $logQuery->whereNull('event_id')->where('division_id', $division->id);
            } else {
                $logQuery->whereNull('event_id')->whereNull('division_id');
            }

            if ($logQuery->exists() && ! $dryRun) {
                $skippedAntiSpamCount++;
                continue;
            }

            $candidates[] = [
                'group_key' => $groupKey,
                'event' => $event,
                'division' => $division,
                'tasks' => $groupTasks,
            ];
        }

        return $candidates;
    }

    /**
     * Kirim digest tugas tanpa tenggat waktu ke Koordinator/Sekretaris (atau grup acara/divisi).
     */
    private function dispatchNoDeadlineDigests(array $candidates, array $config, bool $dryRun): array
    {
        $results = [];

        foreach ($candidates as $item) {
            /** @var ?Event $event */
            $event = $item['event'];
            /** @var ?Division $division */
            $division = $item['division'];
            /** @var Collection $tasks */
            $tasks = $item['tasks'];

            $coordinator = $event?->coordinator ?? $division?->coordinator ?? $tasks->first()?->coordinator;
            $secretary = $event?->secretary;
            $contextLabel = $event?->name ?? ($division ? "Divisi {$division->name}" : 'Umum BantuKoor');

            $message = WhatsappMessageTemplates::noDeadlineDigest($tasks, $contextLabel, $coordinator, $secretary);
            $targets = $this->resolveLeaderTargetsOrGroup($event, $division, $coordinator, $secretary, $config);

            foreach ($targets as $targetInfo) {
                $entry = [
                    'group_key' => $item['group_key'],
                    'context_label' => $contextLabel,
                    'tasks_count' => $tasks->count(),
                    'target' => $targetInfo['target'],
                    'recipient_label' => $targetInfo['label'],
                    'message_preview' => $message,
                    'status' => 'dry_run_preview',
                ];

                if (! $dryRun) {
                    try {
                        $sendRes = $this->gatewayService->sendMessage($targetInfo['target'], $message, [
                            'type' => 'no_deadline_digest',
                            'milestone' => 'no_deadline_digest',
                            'event_id' => $event?->id,
                            'division_id' => $division?->id,
                            'context_label' => "{$contextLabel} ({$targetInfo['label']})",
                        ]);
                        $entry['status'] = $sendRes['status'];
                        $entry['log_id'] = $sendRes['log_id'] ?? null;
                    } catch (\Throwable $e) {
                        $entry['status'] = 'failed';
                        $entry['error'] = $e->getMessage();
                        Log::warning("No-deadline digest failed ({$item['group_key']}): ".$e->getMessage());
                    }
                }

                $results[] = $entry;
            }
        }

        return $results;
    }

    /**
     * Kirim pengingat progres H-3 (belum_dimulai) & H-1 (belum menunggu_approval)
     * ke grup WhatsApp (atau allowlist grup) dengan tag mention @628xxx (tanpa japri @c.us).
     */
    private function dispatchPersonalPicReminders(array $dmCandidates, array $config, bool $dryRun): array
    {
        $results = [];

        foreach ($dmCandidates as $candidate) {
            /** @var Task $task */
            $task = $candidate['task'];
            $milestone = $candidate['milestone'];
            $dmKey = $candidate['dm_key'];
            /** @var Collection $pics */
            $pics = $candidate['pics'];

            $targetResolution = $this->gatewayService->resolveTargetGroup($task->event, $task->division);
            $target = ! empty($config['strict_allowlist_enabled'])
                ? ($config['allowed_targets'][0] ?? WhatsappGatewayService::STRICT_TEST_GROUP_ID)
                : $targetResolution['target'];

            $primaryPicUser = $pics->first()['user'] ?? ($task->pic ?? $task->pics->first());
            $picNamesSummary = $pics->isNotEmpty()
                ? $pics->map(fn ($entry) => $entry['user']->name)->implode(', ')
                : ($primaryPicUser?->name ?? 'PIC');
            $picPhonesSummary = $pics->isNotEmpty()
                ? $pics->map(fn ($entry) => $entry['phone'])->implode(', ')
                : '-';

            // Kirim ke grup menggunakan mention @628xxx (Nama) via formatPicMentions
            $message = WhatsappMessageTemplates::personalPicReminder($task, $milestone);
            $entry = [
                'task_id' => $task->id,
                'task_name' => $task->name,
                'dm_key' => $dmKey,
                'pic_id' => $primaryPicUser?->id,
                'pic_name' => $picNamesSummary,
                'phone' => $picPhonesSummary,
                'target' => $target,
                'delivery_mode' => 'group_mention',
                'message_preview' => $message,
                'status' => 'dry_run_preview',
            ];

            if (! $dryRun) {
                try {
                    $sendRes = $this->gatewayService->sendMessage($target, $message, [
                        'type' => 'personal_dm_reminder',
                        'milestone' => $dmKey,
                        'event_id' => $task->event_id,
                        'division_id' => $task->division_id,
                        'task_id' => $task->id,
                        'context_label' => "Group Mention {$dmKey}: {$picNamesSummary}",
                    ]);
                    $entry['status'] = $sendRes['status'];
                    $entry['log_id'] = $sendRes['log_id'] ?? null;
                } catch (\Throwable $e) {
                    $entry['status'] = 'failed';
                    $entry['error'] = $e->getMessage();
                    Log::warning("Group PIC reminder ({$dmKey}) failed for task #{$task->id}: ".$e->getMessage());
                }
            }

            $results[] = $entry;
        }

        return $results;
    }

    /**
     * Kumpulkan daftar PIC (utama & Co-PIC) yang memiliki nomor WhatsApp valid.
     */
    private function resolveTaskPicsWithValidPhone(Task $task): Collection
    {
        $rawPics = collect();
        if ($task->pics && $task->pics->isNotEmpty()) {
            $rawPics = $rawPics->merge($task->pics);
        }
        if ($task->pic) {
            $rawPics->push($task->pic);
        }

        return $rawPics
            ->filter()
            ->unique('id')
            ->map(function (User $user) {
                $phone = WhatsappMessageTemplates::normalizePhoneNumber($user->whatsapp_number);

                return $phone ? ['user' => $user, 'phone' => $phone] : null;
            })
            ->filter()
            ->values();
    }

    /**
     * Tentukan target Koordinator/Sekretaris untuk digest kelengkapan (atau fallback ke grup WhatsApp / sandbox).
     */
    private function resolveLeaderTargetsOrGroup(
        ?Event $event,
        ?Division $division,
        ?User $coordinator,
        ?User $secretary,
        array $config
    ): array {
        if (! empty($config['strict_allowlist_enabled'])) {
            return [[
                'target' => $config['allowed_targets'][0] ?? WhatsappGatewayService::STRICT_TEST_GROUP_ID,
                'label' => 'Strict Allowlist Group Digest',
            ]];
        }

        if ($config['mode'] === 'sandbox' && ! empty($config['sandbox_group_id'])) {
            return [[
                'target' => $config['sandbox_group_id'],
                'label' => 'Sandbox Digest Target',
            ]];
        }

        $targets = [];
        $seenPhones = [];

        foreach ([
            ['user' => $coordinator, 'role' => 'Koordinator'],
            ['user' => $secretary, 'role' => 'Sekretaris'],
        ] as $leader) {
            $u = $leader['user'];
            if (! $u) {
                continue;
            }
            $phone = WhatsappMessageTemplates::normalizePhoneNumber($u->whatsapp_number);
            if ($phone && ! isset($seenPhones[$phone])) {
                $seenPhones[$phone] = true;
                $targets[] = [
                    'target' => $phone,
                    'label' => "{$leader['role']}: {$u->name}",
                ];
            }
        }

        if (! empty($targets)) {
            return $targets;
        }

        $groupResolution = $this->gatewayService->resolveTargetGroup($event, $division);

        return [[
            'target' => $groupResolution['target'],
            'label' => $groupResolution['context_label'],
        ]];
    }
}
