<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Task;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * ==============================================================================
 * BANTUKOOR - PUSAT TEMPLATE PESAN WHATSAPP (WHATSAPP MESSAGE TEMPLATES)
 * ==============================================================================
 * Seluruh teks notifikasi WhatsApp yang dikirimkan oleh sistem dikumpulkan di sini.
 * Template menggunakan format baru yang ringkas, men-tag PIC langsung (@628xxx (Nama)),
 * menyebut "Pemberi Tugas", dan menyertakan tautan workspace tugas (/jobdesk/...).
 * ==============================================================================
 */
class WhatsappMessageTemplates
{
    /**
     * --------------------------------------------------------------------------
     * 0. HELPER: TAUTAN WORKSPACE TUGAS (TASK WORKSPACE URL)
     * --------------------------------------------------------------------------
     * Format Detail: {baseUrl}/jobdesk/{scopeSlug}/{picSlug}/{picTaskNumber}
     * Format Hasil : {baseUrl}/jobdesk/{scopeSlug}/{picSlug}/{picTaskNumber}/hasil
     */
    public static function buildTaskWorkspaceUrl(Task $task, bool $isResultSection = false): string
    {
        $task->loadMissing(['event', 'division', 'pic', 'pics']);

        // 1. Tentukan Base URL Frontend
        $baseUrl = rtrim((string) (config('app.frontend_url') ?: env('FRONTEND_URL') ?: env('APP_URL') ?: 'https://bantukoor.sumestawsome.xyz'), '/');
        if (empty($baseUrl) || $baseUrl === 'http://localhost') {
            $baseUrl = 'https://bantukoor.sumestawsome.xyz';
        }

        // 2. Tentukan scopeSlug (Event atau Divisi)
        if ($task->type === 'acara' && $task->event) {
            $scopeSlug = Str::slug($task->event->name ?: 'acara');
        } elseif ($task->division) {
            $scopeSlug = Str::slug($task->division->name ?: 'divisi');
        } else {
            $scopeSlug = 'umum';
        }

        // 3. Tentukan picSlug (Nama Panggilan/Depan PIC)
        $primaryPic = $task->pic ?? $task->pics->first();
        if ($primaryPic && ! empty($primaryPic->name)) {
            $parts = preg_split('/\s+/', trim((string) $primaryPic->name));
            $firstName = $parts[0] ?? $primaryPic->name;
            $picSlug = Str::slug($firstName);
            if (empty($picSlug)) {
                $picSlug = Str::slug($primaryPic->name) ?: 'pic';
            }
        } else {
            $picSlug = 'unassigned';
        }

        // 4. Nomor urut tugas PIC dalam lingkup acara/divisi
        $picTaskNumber = $task->pic_task_number ?: $task->getOrGeneratePicTaskNumber();
        if (empty($picTaskNumber)) {
            $picTaskNumber = $task->id;
        }

        $url = "{$baseUrl}/jobdesk/{$scopeSlug}/{$picSlug}/{$picTaskNumber}";

        if ($isResultSection) {
            $url .= '/hasil';
        }

        return $url;
    }

    /**
     * --------------------------------------------------------------------------
     * 1. TEMPLATE: JOBDESC BARU DITUGASKAN (TASK CREATED)
     * --------------------------------------------------------------------------
     */
    public static function taskCreated(Task $task, ?string $customCaption = null): string
    {
        if (! empty($customCaption)) {
            return $customCaption;
        }

        $task->loadMissing(['event', 'division', 'pic', 'pics', 'coordinator']);
        $picMentions = self::formatPicMentions($task);
        $pemberiTugasName = $task->coordinator?->name ?? 'Koordinator';
        $workspaceUrl = self::buildTaskWorkspaceUrl($task, false);

        $deadlineWita = $task->deadline
            ? $task->deadline->timezone('Asia/Makassar')->translatedFormat('d M Y, H:i').' WITA'
            : 'Fleksibel';

        $priorityUpper = strtoupper((string) ($task->priority ?? 'SEDANG'));

        $lines = [
            '📢 *JOBDESC BARU*',
            "Halo {$picMentions}, ada tugas baru untukmu:",
            '',
            "📌 *Tugas:* {$task->name}",
            "👤 *Pemberi Tugas:* {$pemberiTugasName}",
            "⏰ *Tenggat:* {$deadlineWita}",
            "⚡ *Prioritas:* {$priorityUpper}",
            '',
            'Detail brief, palet warna, dan pengumpulan hasil silakan cek di:',
            "🔗 {$workspaceUrl}",
        ];

        return implode("\n", $lines);
    }

    /**
     * --------------------------------------------------------------------------
     * 2. TEMPLATE: PEMBARUAN JOBDESC (TASK UPDATED)
     * --------------------------------------------------------------------------
     * Membedakan:
     * - Kondisi 2A: Hanya brief/deskripsi yang diubah.
     * - Kondisi 2B: Tenggat waktu, prioritas, atau PIC yang diubah.
     */
    public static function taskUpdated(Task $task, array $changes = []): string
    {
        $task->loadMissing(['event', 'division', 'pic', 'pics']);
        $picMentions = self::formatPicMentions($task);
        $workspaceUrl = self::buildTaskWorkspaceUrl($task, false);

        // Periksa apakah ada perubahan kritis pada jadwal, prioritas, atau PIC
        $criticalKeywords = ['tenggat', 'deadline', 'prioritas', 'priority', 'pic', 'penanggung jawab'];
        $isCritical = false;

        foreach ($changes as $key => $val) {
            $lowerKey = strtolower((string) $key);
            foreach ($criticalKeywords as $crit) {
                if (str_contains($lowerKey, $crit)) {
                    $isCritical = true;
                    break 2;
                }
            }
        }

        // KONDISI 2A: Hanya Brief / Deskripsi yang Diubah
        if (! $isCritical && ! empty($changes)) {
            $lines = [
                "📝 {$picMentions}, untuk tugas *{$task->name}*, isi brief/deskripsinya baru saja diperbarui ya.",
                '',
                'Silakan cek detail terbarunya sebelum lanjut mengerjakan di:',
                "🔗 {$workspaceUrl}",
            ];

            return implode("\n", $lines);
        }

        // KONDISI 2B: Tenggat Waktu, Prioritas, atau PIC Diubah
        $deadlineWita = $task->deadline
            ? $task->deadline->timezone('Asia/Makassar')->translatedFormat('d M Y, H:i').' WITA'
            : 'Fleksibel';
        $priorityUpper = strtoupper((string) ($task->priority ?? 'SEDANG'));

        $lines = [
            "🔄 {$picMentions}, tugas *{$task->name}* ada pembaruan ya:",
        ];

        if (! empty($changes)) {
            foreach ($changes as $key => $val) {
                $lowerKey = strtolower((string) $key);
                if (str_contains($lowerKey, 'tenggat') || str_contains($lowerKey, 'deadline')) {
                    $lines[] = "• *Tenggat dipindah ke:* {$val}";
                } elseif (str_contains($lowerKey, 'prioritas') || str_contains($lowerKey, 'priority')) {
                    $lines[] = "• *Prioritas:* {$val}";
                } elseif (str_contains($lowerKey, 'pic')) {
                    $lines[] = "• *PIC Terpilih:* {$val}";
                } else {
                    $lines[] = "• *{$key}:* {$val}";
                }
            }
        } else {
            $lines[] = "• *Tenggat dipindah ke:* {$deadlineWita}";
            $lines[] = "• *Prioritas:* {$priorityUpper}";
        }

        $lines[] = '';
        $lines[] = 'Silakan cek detail lengkapnya di:';
        $lines[] = "🔗 {$workspaceUrl}";

        return implode("\n", $lines);
    }

    /**
     * --------------------------------------------------------------------------
     * 3. TEMPLATE: JOBDESC DIBATALKAN / DIHAPUS (TASK CANCELLED)
     * --------------------------------------------------------------------------
     */
    public static function taskCancelled(Task $task, string $reason = ''): string
    {
        $task->loadMissing(['pic', 'pics']);
        $picMentions = self::formatPicMentions($task);

        if (! empty($reason)) {
            return "❌ {$picMentions}, tugas *{$task->name}* dibatalkan ya (Alasan: {$reason}). Tolong jangan dibuat/dikerjakan lagi. Terima kasih!";
        }

        return "❌ {$picMentions}, tugas *{$task->name}* dibatalkan ya. Tolong jangan dibuat/dikerjakan lagi. Terima kasih!";
    }

    /**
     * --------------------------------------------------------------------------
     * 4. TEMPLATE: PIC SETOR PROGRES / HASIL KERJA (TASK SUBMITTED)
     * --------------------------------------------------------------------------
     */
    public static function taskSubmitted(Task $task, mixed $upload = null): string
    {
        $task->loadMissing(['pic', 'pics', 'coordinator']);
        $picMentions = self::formatPicMentions($task);
        $pemberiTugasMention = self::formatUserMention($task->coordinator);
        $workspaceResultUrl = self::buildTaskWorkspaceUrl($task, true);

        $version = $upload?->version_number ?? 1;
        $notes = $upload?->notes ?? 'Hasil pengerjaan siap diperiksa.';

        $lines = [
            '📤 *PROGRES TUGAS SELESAI*',
            "{$picMentions} telah menyelesaikan dan mengunggah hasil pengerjaan (v{$version}) untuk tugas:",
            "📌 *{$task->name}*",
            '',
            "💬 *Catatan PIC:* \"{$notes}\"",
            '',
            "Halo {$pemberiTugasMention}, silakan cek hasil pengerjaan & berikan review di:",
            "🔗 {$workspaceResultUrl}",
        ];

        return implode("\n", $lines);
    }

    /**
     * --------------------------------------------------------------------------
     * 5. TEMPLATE: PEMBERI TUGAS MEMINTA REVISI (TASK REVISION REQUESTED)
     * --------------------------------------------------------------------------
     */
    public static function taskRevisionRequested(Task $task, string $revisionNotes): string
    {
        $task->loadMissing(['pic', 'pics', 'coordinator']);
        $picMentions = self::formatPicMentions($task);
        $pemberiTugasName = $task->coordinator?->name ?? 'Pemberi Tugas';
        $workspaceResultUrl = self::buildTaskWorkspaceUrl($task, true);

        $lines = [
            '⚠️ *REVISI TUGAS*',
            "Halo {$picMentions}, ada catatan revisi dari *{$pemberiTugasName}* untuk tugas *{$task->name}*:",
            '',
            '📝 *Catatan Revisi:*',
            "\"{$revisionNotes}\"",
            '',
            'Silakan perbaiki dan unggah ulang hasilnya di:',
            "🔗 {$workspaceResultUrl}",
        ];

        return implode("\n", $lines);
    }

    /**
     * --------------------------------------------------------------------------
     * 6. TEMPLATE: TUGAS DISETUJUI SELESAI (TASK APPROVED)
     * --------------------------------------------------------------------------
     */
    public static function taskApproved(Task $task): string
    {
        $task->loadMissing(['pic', 'pics', 'coordinator']);
        $picMentions = self::formatPicMentions($task);
        $pemberiTugasName = $task->coordinator?->name ?? 'Pemberi Tugas';
        $workspaceResultUrl = self::buildTaskWorkspaceUrl($task, true);

        $lines = [
            '✅ *TUGAS DISETUJUI (SELESAI)*',
            "Mantap {$picMentions}! Hasil pengerjaan *{$task->name}* sudah disetujui oleh *{$pemberiTugasName}* dan masuk ke bank arsip.",
            '',
            'Lihat hasil akhir di:',
            "🔗 {$workspaceResultUrl}",
        ];

        return implode("\n", $lines);
    }

    /**
     * --------------------------------------------------------------------------
     * 7. TEMPLATE: RINGKASAN PENGINGAT HARIAN 12.00 WITA (SCHEDULED REMINDER DIGEST)
     * --------------------------------------------------------------------------
     */
    public static function scheduledReminderDigest(Collection $items, string $contextLabel): string
    {
        $nowWita = Carbon::now('Asia/Makassar');
        $hariTanggalWita = $nowWita->translatedFormat('l, d F Y');

        $lines = [
            '🔔 *PENGINGAT TENGGAT JOBDESK - BANTUKOOR*',
            "📅 {$hariTanggalWita} (12:00 WITA)",
            '',
            'Halo rekan-rekan, berikut daftar tugas yang mendekati atau melewati tenggat waktu:',
            '',
        ];

        foreach ($items as $index => $item) {
            $task = $item['task'];
            $milestone = $item['milestone'];
            $num = $index + 1;

            $picMentions = self::formatPicMentions($task);
            $workspaceUrl = self::buildTaskWorkspaceUrl($task, false);

            $deadlineWita = $task->deadline
                ? $task->deadline->copy()->timezone('Asia/Makassar')->translatedFormat('d M Y, H:i').' WITA'
                : 'Tanpa tenggat';

            $priorityUpper = strtoupper((string) ($task->priority ?? 'SEDANG'));
            $statusLabel = ucwords(str_replace('_', ' ', (string) ($task->status ?? 'belum dimulai')));
            $badge = $milestone['badge'] ?? '[PENGINGAT]';
            $labelSisaWaktu = $milestone['label'] ?? 'Mendekati tenggat';

            $lines[] = "{$num}. *{$task->name}* {$badge}";
            $lines[] = "   👤 PIC: {$picMentions}";
            $lines[] = "   ⏰ Tenggat: {$deadlineWita} ({$labelSisaWaktu})";
            $lines[] = "   ⚡ Prioritas: {$priorityUpper} | Status: {$statusLabel}";
            $lines[] = "   🔗 {$workspaceUrl}";
            $lines[] = '';
        }

        $lines[] = '----------------------------------------';
        $lines[] = 'Mohon rekan PIC segera memperbarui progres atau menyetor hasil di tautan masing-masing. Jika ada kendala, langsung kabari pemberi tugas ya!';

        return implode("\n", $lines);
    }

    /**
     * --------------------------------------------------------------------------
     * 8. TEMPLATE: PENGINGAT INSTAN TUGAS MENDESAK (INSTANT URGENT REMINDER)
     * --------------------------------------------------------------------------
     */
    public static function instantUrgentReminder(Task $task, array $milestone, string $contextLabel): string
    {
        $task->loadMissing(['pic', 'pics']);
        $picMentions = self::formatPicMentions($task);
        $workspaceUrl = self::buildTaskWorkspaceUrl($task, false);

        $deadlineWita = $task->deadline
            ? $task->deadline->copy()->timezone('Asia/Makassar')->translatedFormat('d M Y, H:i').' WITA'
            : 'Tanpa tenggat';

        $priorityUpper = strtoupper((string) ($task->priority ?? 'SEDANG'));
        $badge = $milestone['badge'] ?? '[MENDESAK]';

        $lines = [
            "⚡ *TUGAS MENDESAK {$badge}*",
            "Halo {$picMentions}, tugas berikut tenggatnya sudah sangat dekat:",
            '',
            "📌 *{$task->name}*",
            "⏰ *Tenggat:* {$deadlineWita}",
            "⚡ *Prioritas:* {$priorityUpper}",
            '',
            'Cek detail & setor hasil di:',
            "🔗 {$workspaceUrl}",
        ];

        return implode("\n", $lines);
    }

    /**
     * --------------------------------------------------------------------------
     * 9. TEMPLATE: REKAP PROGRES KEPANITIAAN ACARA (EVENT PROGRESS RECAP)
     * --------------------------------------------------------------------------
     */
    public static function eventProgressRecap(
        Event $event,
        int $totalTasks,
        int $approvedTasks,
        int $inReviewTasks,
        int $inProgressTasks,
        int $pct
    ): string {
        $eventDate = $event->event_date
            ? $event->event_date->translatedFormat('d F Y')
            : 'Belum ditentukan';

        $lines = [
            '📊 *REKAP PROGRES ACARA - BANTUKOOR*',
            "Acara: *{$event->name}*",
            "Hari-H: {$eventDate}",
            '',
            "📈 *Capaian Keseluruhan:* {$pct}% ({$approvedTasks} dari {$totalTasks} tugas selesai)",
            "• Selesai (Approved): {$approvedTasks} tugas",
            "• Menunggu Review / Revisi: {$inReviewTasks} tugas",
            "• Sedang Dikerjakan: {$inProgressTasks} tugas",
            '',
            'Terima kasih atas kerja samanya, mari tuntaskan sisa tugas sebelum hari-H!',
        ];

        return implode("\n", $lines);
    }

    /**
     * --------------------------------------------------------------------------
     * 10. TEMPLATE: PRATINJAU BRIEF SIAP KERJAKAN (TASK PREVIEW)
     * --------------------------------------------------------------------------
     */
    public static function taskPreview(Task $task): string
    {
        return self::taskCreated($task);
    }

    /**
     * --------------------------------------------------------------------------
     * HELPER FORMATTING & MENTIONS
     * --------------------------------------------------------------------------
     */

    /**
     * Normalisasi nomor telepon ke format internasional standar (628xxx).
     */
    public static function normalizePhoneNumber(?string $number): ?string
    {
        if (empty($number)) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $number);
        if (empty($digits)) {
            return null;
        }

        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        }

        return strlen($digits) >= 10 ? $digits : null;
    }

    /**
     * Format sebutan / mention satu user ke grup WhatsApp.
     * Jika memiliki nomor WhatsApp terdaftar, akan di-tag sebagai @628xxx (Nama).
     */
    public static function formatUserMention(?User $user, bool $includeName = true): string
    {
        if (! $user) {
            return 'Belum ditentukan';
        }

        $phone = self::normalizePhoneNumber($user->whatsapp_number);
        if ($phone) {
            return $includeName ? "@{$phone} ({$user->name})" : "@{$phone}";
        }

        return "*{$user->name}*";
    }

    /**
     * Kumpulkan dan format seluruh PIC yang ditugaskan pada tugas ini.
     */
    public static function formatPicMentions(Task $task, bool $includeName = true): string
    {
        $task->loadMissing(['pic', 'pics']);

        $pics = collect();
        if ($task->pics && $task->pics->isNotEmpty()) {
            $pics = $task->pics;
        } elseif ($task->pic) {
            $pics = collect([$task->pic]);
        }

        if ($pics->isEmpty()) {
            return 'Belum ditentukan';
        }

        return $pics->map(fn (User $user) => self::formatUserMention($user, $includeName))->implode(', ');
    }

    /**
     * Format label lingkup acara atau divisi tugas.
     */
    public static function formatContextLabel(Task $task): string
    {
        $task->loadMissing(['event', 'division']);

        if ($task->type === 'acara' && $task->event) {
            return "ACARA - *{$task->event->name}*";
        }

        $divisionName = $task->division?->name ?? 'Divisi Humas & Media Kreatif';

        return "DIVISI - *{$divisionName}*";
    }
}
