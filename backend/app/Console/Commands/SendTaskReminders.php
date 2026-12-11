<?php

namespace App\Console\Commands;

use App\Services\TaskReminderService;
use Illuminate\Console\Command;

class SendTaskReminders extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'bantukoor:send-reminders {--dry-run : Pratinjau pesan tanpa mengirim langsung ke WhatsApp Gateway}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Kirim pesan pengingat tenggat job desk (H-7, H-5, H-3, H-1, Hari-H, Overdue) per grup WhatsApp';

    /**
     * Execute the console command.
     */
    public function handle(TaskReminderService $reminderService): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $this->info('================================================================');
        $this->info('  BantuKoor - Reminder Engine Otomatis WhatsApp (Fonnte)         ');
        $this->info('================================================================');
        $this->line('Mode Eksekusi : '.($dryRun ? '<fg=yellow>DRY-RUN (Simulasi Pratinjau)</>' : '<fg=green>LIVE DISPATCH</>'));
        $this->newLine();

        $result = $reminderService->sendScheduledReminders($dryRun);

        $this->line("Total Tugas Masuk Milestone : <fg=cyan>{$result['tasks_count']}</>");
        $this->line("Total Grup Tujuan           : <fg=cyan>{$result['groups_count']}</>");
        $this->line('Eskalasi SLA Grup           : <fg=cyan>'.($result['sla_escalations_count'] ?? 0).'</>');
        $this->line('Digest Acara Kosong         : <fg=cyan>'.($result['empty_events_count'] ?? 0).'</>');
        $this->line('Digest Tugas Tanpa Tenggat  : <fg=cyan>'.($result['no_deadline_groups_count'] ?? 0).'</>');
        $this->line('Personal DM PIC (H-3/H-1)   : <fg=cyan>'.($result['personal_dms_count'] ?? 0).'</>');
        $this->line("Dilewati Anti-Spam Hari Ini : <fg=yellow>{$result['skipped_anti_spam']}</>");
        $this->newLine();

        if (! empty($result['skipped'])) {
            $this->info('Silent Skip: Tidak ada pesan reminder, eskalasi SLA, digest acara, atau DM PIC yang perlu dikirim hari ini.');

            return Command::SUCCESS;
        }

        if (empty($result['dispatches'])) {
            $this->warn('Tidak ada digest grup milestone reguler, namun eskalasi SLA / digest kelengkapan / DM telah diproses.');

            return Command::SUCCESS;
        }

        foreach ($result['dispatches'] as $idx => $dispatch) {
            $num = $idx + 1;
            $this->info("--- Grup {$num}: {$dispatch['context_label']} (Target: {$dispatch['target']}) ---");
            $this->line("Jumlah tugas: {$dispatch['tasks_count']} | Status: {$dispatch['status']}");
            $this->line('----------------------------------------------------------------');
            $this->line($dispatch['message_preview']);
            $this->line('----------------------------------------------------------------');
            $this->newLine();
        }

        $this->info('Pengingat selesai diproses!');

        return Command::SUCCESS;
    }
}

