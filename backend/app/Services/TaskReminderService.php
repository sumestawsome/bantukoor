<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Task;
use App\Models\WhatsappLog;
use Carbon\Carbon;
use Illuminate\Support\Collection;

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
     * Jalankan reminder harian terjadwal (pukul 12.00 WITA) dengan pengelompokan per grup WhatsApp.
     */
    public function sendScheduledReminders(bool $dryRun = false): array
    {
        $todayWitaDate = Carbon::now('Asia/Makassar')->toDateString();

        // 1. Ambil seluruh tugas aktif dengan tenggat terisi
        $tasks = Task::with(['pic', 'pics', 'event', 'division', 'ormawa'])
            ->where('is_archived', false)
            ->where('status', '!=', 'approved')
            ->whereNotNull('deadline')
            ->orderBy('deadline', 'asc')
            ->get();

        $eligibleItems = [];
        $skippedAntiSpamCount = 0;

        foreach ($tasks as $task) {
            $milestone = $this->calculateMilestone($task);
            if (! $milestone) {
                continue;
            }

            // Anti-Spam: Cek apakah sudah pernah dikirimkan log untuk tugas & milestone ini pada tanggal hari ini WITA
            $alreadySentToday = WhatsappLog::where('task_id', $task->id)
                ->where('milestone', $milestone['key'])
                ->whereDate('created_at', $todayWitaDate)
                ->exists();

            if ($alreadySentToday && ! $dryRun) {
                $skippedAntiSpamCount++;
                continue;
            }

            $eligibleItems[] = [
                'task' => $task,
                'milestone' => $milestone,
            ];
        }

        if (empty($eligibleItems)) {
            return [
                'success' => true,
                'dry_run' => $dryRun,
                'message' => 'Tidak ada tugas yang masuk milestone reminder hari ini.',
                'groups_count' => 0,
                'tasks_count' => 0,
                'skipped_anti_spam' => $skippedAntiSpamCount,
                'dispatches' => [],
            ];
        }

        // 2. Kelompokkan per grup tujuan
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

                // Catat log per tugas agar anti-spam bekerja di tingkat tugas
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
                        'provider' => $this->gatewayService->getConfig()['provider'],
                        'sent_at' => now(),
                    ]);
                }
            }

            $dispatches[] = $dispatchInfo;
        }

        return [
            'success' => true,
            'dry_run' => $dryRun,
            'message' => 'Proses reminder berhasil dieksekusi.',
            'groups_count' => count($dispatches),
            'tasks_count' => count($eligibleItems),
            'skipped_anti_spam' => $skippedAntiSpamCount,
            'dispatches' => $dispatches,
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
}

