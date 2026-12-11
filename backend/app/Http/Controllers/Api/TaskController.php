<?php

namespace App\Http\Controllers\Api;

use App\Models\DesignReference;
use App\Models\DesignSystem;
use App\Models\Division;
use App\Models\Event;
use App\Models\Task;
use App\Models\TaskChecklist;
use App\Models\TaskLink;
use App\Models\TaskPic;
use App\Models\TaskStatusLog;
use App\Models\TaskUpload;
use App\Models\User;
use App\Policies\TaskPolicy;
use App\Services\AiTaskExtractorService;
use App\Services\ReferenceMatcherService;
use App\Services\TaskReminderService;
use App\Services\WhatsappGatewayService;
use App\Services\WhatsappMessageTemplates;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class TaskController extends BaseController
{
    private const STATUS_RULE = 'belum_dimulai,sedang_dikerjakan,butuh_bantuan,stuck,menunggu_materi,draft_selesai,perlu_revisi,revisi_dikerjakan,menunggu_approval,approved,ditunda';

    private const PIC_ALLOWED_STATUSES = [
        'belum_dimulai',
        'sedang_dikerjakan',
        'menunggu_materi',
        'butuh_bantuan',
        'stuck',
        'menunggu_approval',
    ];

    private const DEFAULT_CHECKLIST_ITEMS = [
        'Pahami brief tugas, target output, dan standar design kit acara',
        'Kumpulkan materi, teks/copywriting, dan aset pendukung',
        'Kerjakan draf utama sesuai spesifikasi ukuran dan palet warna',
        'Periksa ulang kerapian tipografi, kontras warna, dan detail informasi',
        'Unggah file/tautan hasil pengerjaan ke halaman workspace tugas',
        'Ajukan status ke Menunggu Approval untuk ditinjau koordinator',
    ];

    private const STATUS_LABELS = [
        'belum_dimulai' => 'Belum Dimulai',
        'sedang_dikerjakan' => 'Sedang Dikerjakan',
        'butuh_bantuan' => 'Butuh Bantuan',
        'stuck' => 'Kendala / Stuck',
        'menunggu_materi' => 'Menunggu Materi',
        'draft_selesai' => 'Draft Selesai',
        'perlu_revisi' => 'Perlu Revisi',
        'revisi_dikerjakan' => 'Revisi Dikerjakan',
        'menunggu_approval' => 'Menunggu Approval',
        'approved' => 'Approved',
        'ditunda' => 'Ditunda',
    ];

    /**
     * Normalisasi array/multiline/comma-separated input menjadi list string unik yang bersih.
     */
    private function normalizeStringArray(mixed $value, bool $splitComma = false): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        if (is_array($value)) {
            $items = $value;
        } else {
            $pattern = $splitComma ? '/[\r\n,]+/' : '/[\r\n]+/';
            $items = preg_split($pattern, (string) $value) ?: [];
        }

        return collect($items)
            ->map(fn ($item) => trim((string) $item))
            ->filter(fn ($item) => $item !== '')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Ambil DesignSystem terkait berdasarkan type/event_id/division_id.
     */
    private function resolveDesignSystem(string $type, mixed $eventId, mixed $divisionId): ?DesignSystem
    {
        $ds = null;

        if ($eventId && ($type === 'acara' || ! $divisionId)) {
            $ds = DesignSystem::with(['colors', 'links'])
                ->where('designable_type', Event::class)
                ->where('designable_id', $eventId)
                ->first();
        }

        if (! $ds && $divisionId) {
            $ds = DesignSystem::with(['colors', 'links'])
                ->where('designable_type', Division::class)
                ->where('designable_id', $divisionId)
                ->first();
        }

        if (! $ds && $eventId) {
            $ds = DesignSystem::with(['colors', 'links'])
                ->where('designable_type', Event::class)
                ->where('designable_id', $eventId)
                ->first();
        }

        return $ds;
    }

    /**
     * Wariskan color_palette, visual_direction, dan drive_ref_links jika masih kosong.
     */
    private function inheritDesignKitFields(
        array $colorPalette,
        ?string $visualDirection,
        array $driveRefLinks,
        string $type,
        mixed $eventId,
        mixed $divisionId
    ): array {
        if (! empty($colorPalette) && ! empty($visualDirection) && ! empty($driveRefLinks)) {
            return [$colorPalette, $visualDirection, $driveRefLinks];
        }

        $ds = $this->resolveDesignSystem($type, $eventId, $divisionId);
        if (! $ds) {
            return [$colorPalette, $visualDirection, $driveRefLinks];
        }

        if (empty($colorPalette)) {
            $colorPalette = $ds->colors
                ->pluck('hex_code')
                ->map(fn ($hex) => trim((string) $hex))
                ->filter()
                ->values()
                ->all();
        }

        if (empty($visualDirection)) {
            $parts = array_filter([
                trim((string) ($ds->visual_direction ?? '')),
                $ds->supergraphic_notes ? 'Supergrafis: '.trim((string) $ds->supergraphic_notes) : null,
            ]);
            $visualDirection = ! empty($parts) ? implode("\n", $parts) : null;
        }

        if (empty($driveRefLinks)) {
            $driveRefLinks = $ds->links
                ->whereIn('category', ['drive_asset', 'archive_drive'])
                ->pluck('url')
                ->map(fn ($url) => trim((string) $url))
                ->filter()
                ->values()
                ->all();
        }

        return [$colorPalette, $visualDirection, $driveRefLinks];
    }

    /**
     * Deteksi service_type sederhana dari URL agar relasi task_links tetap sinkron.
     */
    private function detectServiceType(string $url): string
    {
        $lower = strtolower($url);
        if (str_contains($lower, 'docs.google.com')) {
            return 'google_docs';
        }
        if (str_contains($lower, 'drive.google.com')) {
            return 'google_drive';
        }
        if (str_contains($lower, 'canva.com')) {
            return 'canva';
        }
        if (str_contains($lower, 'figma.com')) {
            return 'figma';
        }
        if (str_contains($lower, 'pinterest.')) {
            return 'pinterest';
        }
        if (str_contains($lower, 'youtube.') || str_contains($lower, 'youtu.be')) {
            return 'youtube';
        }

        return 'other';
    }

    /**
     * Sinkronisasi multi-PIC dan primary pic_id di task_pics + kolom pic_id.
     */
    private function syncTaskPics(Task $task, mixed $picId, array $picIds, mixed $primaryPicId): void
    {
        $resolvedIds = collect($picIds)
            ->when($picId, fn ($col) => $col->prepend($picId))
            ->when($primaryPicId, fn ($col) => $col->prepend($primaryPicId))
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        $primaryId = $picId
            ? (int) $picId
            : ($primaryPicId ? (int) $primaryPicId : ($resolvedIds[0] ?? null));

        if ($task->pic_id !== $primaryId) {
            $task->update(['pic_id' => $primaryId]);
        }

        $task->taskPics()->delete();

        foreach ($resolvedIds as $uid) {
            TaskPic::create([
                'task_id' => $task->id,
                'user_id' => $uid,
                'is_primary' => ($uid === $primaryId),
            ]);
        }
    }

    /**
     * Sinkronisasi tautan ke tabel relasional task_links.
     */
    private function syncTaskLinks(
        Task $task,
        array $redactionLinks,
        array $designRefLinks,
        array $driveRefLinks
    ): void {
        $task->links()->delete();

        $groups = [
            'redaction' => $redactionLinks,
            'design_reference' => $designRefLinks,
            'drive_asset' => $driveRefLinks,
        ];

        foreach ($groups as $category => $urls) {
            foreach ($urls as $index => $url) {
                TaskLink::create([
                    'task_id' => $task->id,
                    'category' => $category,
                    'label' => ucfirst(str_replace('_', ' ', $category)).' #'.($index + 1),
                    'url' => $url,
                    'service_type' => $this->detectServiceType($url),
                ]);
            }
        }
    }

    /**
     * Bangun pratinjau pesan siaran WhatsApp (Brief Siap Kerjakan).
     */
    private function buildWhatsappPreview(Task $task): string
    {
        return WhatsappMessageTemplates::taskPreview($task);
    }

    /**
     * Hitung ulang persentase progres seluruh event terdampak secara konsisten.
     */
    private function recalculateEventProgressSafely(mixed ...$eventIds): void
    {
        collect($eventIds)
            ->filter(fn ($id) => ! empty($id))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->each(function (int $eventId) {
                Event::find($eventId)?->recalculateProgress();
            });
    }

    /**
     * Buat checklist dari input klien atau 6 item checklist operasional standar bila kosong.
     */
    private function syncTaskChecklists(Task $task, ?array $providedChecklists = null): void
    {
        $items = [];

        if (! empty($providedChecklists)) {
            foreach ($providedChecklists as $entry) {
                if (is_string($entry) && trim($entry) !== '') {
                    $items[] = trim($entry);
                } elseif (is_array($entry)) {
                    $label = trim((string) ($entry['label'] ?? $entry['title'] ?? ''));
                    if ($label !== '') {
                        $items[] = $label;
                    }
                }
            }
        }

        if (empty($items)) {
            $items = self::DEFAULT_CHECKLIST_ITEMS;
        }

        foreach (array_values($items) as $index => $label) {
            TaskChecklist::create([
                'task_id' => $task->id,
                'label' => substr($label, 0, 255),
                'is_done' => false,
                'order_index' => $index + 1,
            ]);
        }
    }

    /**
     * Sembunyikan informasi PII/internal saat workspace jobdesk diakses secara publik tanpa login.
     */
    private function sanitizePublicTaskPayload(Task $task): void
    {
        $hiddenUserFields = [
            'email',
            'whatsapp_number',
            'remember_token',
            'whatsapp_command_pin',
            'created_at',
            'updated_at',
        ];

        foreach (['pic', 'coordinator', 'approver', 'creator'] as $relation) {
            if ($task->relationLoaded($relation) && $task->{$relation}) {
                $task->{$relation}->makeHidden($hiddenUserFields);
            }
        }

        if ($task->relationLoaded('pics')) {
            $task->pics->each(fn ($picUser) => $picUser->makeHidden($hiddenUserFields));
        }

        if ($task->relationLoaded('checklists')) {
            $task->checklists->each(function ($item) use ($hiddenUserFields) {
                if ($item->relationLoaded('doneBy') && $item->doneBy) {
                    $item->doneBy->makeHidden($hiddenUserFields);
                }
            });
        }

        if ($task->relationLoaded('uploads')) {
            $task->uploads->each(function ($upload) use ($hiddenUserFields) {
                if ($upload->relationLoaded('uploadedBy') && $upload->uploadedBy) {
                    $upload->uploadedBy->makeHidden($hiddenUserFields);
                }
            });
        }

        if ($task->relationLoaded('statusLogs')) {
            $task->statusLogs->each(function ($log) use ($hiddenUserFields) {
                if ($log->relationLoaded('changedBy') && $log->changedBy) {
                    $log->changedBy->makeHidden($hiddenUserFields);
                }
            });
        }

        if ($task->relationLoaded('event') && $task->event) {
            $task->event->makeHidden(['whatsapp_group_id', 'whatsapp_group_name']);
        }

        if ($task->relationLoaded('division') && $task->division) {
            $task->division->makeHidden(['whatsapp_group_id']);
        }

        if ($task->relationLoaded('ormawa') && $task->ormawa) {
            $task->ormawa->makeHidden(['whatsapp_group_id']);
        }
    }

    /**
     * Tampilkan daftar tugas dengan filter lengkap & kalkulasi risk_status.
     */
    public function index(Request $request): JsonResponse
    {
        $withRelations = [
            'ormawa:id,name,short_name,campus_id',
            'ormawa.campus:id,name,code,slug,city',
            'pic:id,name,whatsapp_number,global_role,avatar_url',
            'pics:id,name,whatsapp_number,global_role,avatar_url',
            'checklists:id,task_id,label,is_done,order_index',
            'event:id,name,event_date,status,division_id',
            'division:id,name,slug',
            'coordinator:id,name,whatsapp_number,global_role,avatar_url',
        ];

        if ($request->boolean('include_recent_logs')) {
            $withRelations['statusLogs'] = fn ($q) => $q
                ->select(['id', 'task_id', 'from_status', 'to_status', 'changed_by', 'source', 'note', 'created_at'])
                ->with('changedBy:id,name')
                ->latest('id')
                ->limit(5);
        }

        $query = Task::with($withRelations);

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('copywriting', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%")
                    ->orWhere('subcategory', 'like', "%{$search}%")
                    ->orWhereHas('pic', function ($sub) use ($search) {
                        $sub->where('name', 'like', "%{$search}%");
                    })
                    ->orWhereHas('pics', function ($sub) use ($search) {
                        $sub->where('users.name', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        if ($request->filled('event_id')) {
            $query->where('event_id', $request->event_id);
        }

        if ($request->filled('division_id')) {
            $query->where('division_id', $request->division_id);
        }

        if ($request->filled('ormawa_id')) {
            $query->where('ormawa_id', $request->ormawa_id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('priority')) {
            $query->where('priority', $request->priority);
        }

        if ($request->filled('stage')) {
            $query->where('stage', $request->stage);
        }

        if ($request->filled('pic_id')) {
            $picId = (int) $request->pic_id;
            $query->where(function ($q) use ($picId) {
                $q->where('pic_id', $picId)
                    ->orWhereHas('pics', function ($sub) use ($picId) {
                        $sub->where('users.id', $picId);
                    });
            });
        }

        if ($request->filled('deadline_filter')) {
            $now = now();
            $h3Limit = $now->copy()->addDays(3);
            $deadlineFilter = strtolower(trim((string) $request->deadline_filter));

            if ($deadlineFilter === 'overdue') {
                $query->whereNotNull('deadline')
                    ->where('deadline', '<', $now)
                    ->where('status', '!=', 'approved');
            } elseif ($deadlineFilter === 'h3') {
                $query->whereNotNull('deadline')
                    ->where('deadline', '>=', $now)
                    ->where('deadline', '<=', $h3Limit)
                    ->where('status', '!=', 'approved');
            } elseif ($deadlineFilter === 'no_deadline') {
                $query->whereNull('deadline');
            } elseif ($deadlineFilter === 'aman') {
                $query->whereNotNull('deadline')
                    ->where(function ($q) use ($h3Limit) {
                        $q->where('status', 'approved')
                            ->orWhere('deadline', '>', $h3Limit);
                    });
            }
        }

        $includeArchived = $request->has('include_archived')
            ? filter_var($request->include_archived, FILTER_VALIDATE_BOOLEAN)
            : false;

        if ($request->has('is_archived') && $request->is_archived !== '') {
            $query->where('is_archived', filter_var($request->is_archived, FILTER_VALIDATE_BOOLEAN));
        } elseif (! $includeArchived) {
            $query->where('is_archived', false);
        }

        $tasks = $query
            ->orderByRaw('deadline IS NULL ASC')
            ->orderBy('deadline', 'asc')
            ->orderByDesc('created_at')
            ->get();

        return $this->success($tasks, 'Daftar tugas berhasil diambil');
    }

    /**
     * Tambah tugas baru dengan pewarisan Design Kit otomatis & opsi pratinjau WA.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'ormawa_id' => 'nullable|exists:ormawas,id',
            'type' => 'nullable|in:acara,divisi',
            'event_id' => 'nullable|exists:events,id',
            'division_id' => 'nullable|exists:divisions,id',
            'pic_id' => 'nullable|exists:users,id',
            'pic_ids' => 'nullable|array',
            'pic_ids.*' => 'exists:users,id',
            'primary_pic_id' => 'nullable|exists:users,id',
            'coordinator_id' => 'nullable|exists:users,id',
            'deadline' => 'nullable|date',
            'priority' => 'nullable|in:rendah,sedang,tinggi,kritis',
            'stage' => 'nullable|in:pra_acara,pasca_acara',
            'status' => 'nullable|in:'.self::STATUS_RULE,
            'description' => 'nullable|string',
            'copywriting' => 'nullable|string',
            'redaction_links' => 'nullable',
            'design_ref_links' => 'nullable',
            'drive_ref_links' => 'nullable',
            'color_palette' => 'nullable',
            'visual_direction' => 'nullable|string',
            'category' => 'nullable|string|max:100',
            'subcategory' => 'nullable|string|max:100',
            'category_key' => 'nullable|string|max:50',
            'subcategory_key' => 'nullable|string|max:50',
            'reference_id' => 'nullable|integer',
            'result_design_url' => 'nullable|string|max:255',
            'source_link' => 'nullable|string|max:255',
            'archive_enabled' => 'nullable|boolean',
            'reference_candidate_enabled' => 'nullable|boolean',
            'requires_file' => 'nullable|boolean',
            'requires_source_link' => 'nullable|boolean',
            'data_sensitivity' => 'nullable|in:normal,internal,sensitive',
            'design_kit_source' => 'nullable|in:event,division,manual',
            'visual_direction_override' => 'nullable|string',
            'checklists' => 'nullable|array',
            'broadcast_wa' => 'nullable|boolean',
        ]);

        $user = $request->user();
        $ormawaId = $validated['ormawa_id'] ?? $user->ormawa_id;

        if (! $ormawaId) {
            return $this->error('ormawa_id wajib diisi atau user harus terhubung dengan ormawa.', 422);
        }

        $type = $validated['type'] ?? (! empty($validated['event_id']) ? 'acara' : 'divisi');
        $eventId = $type === 'acara' ? ($validated['event_id'] ?? null) : null;
        $divisionId = $validated['division_id'] ?? $user->division_id;

        if ($type === 'acara' && $eventId && empty($validated['division_id'])) {
            $eventRecord = Event::find($eventId);
            if ($eventRecord?->division_id) {
                $divisionId = $eventRecord->division_id;
            }
        }

        if (! app(TaskPolicy::class)->manageTask(
            $user,
            null,
            $eventId ? (int) $eventId : null,
            $divisionId ? (int) $divisionId : null,
            $type
        )) {
            return $this->error('Anda tidak memiliki hak akses untuk membuat job desk pada lingkup ini.', 403);
        }

        $redactionLinks = $this->normalizeStringArray($request->input('redaction_links'));
        $designRefLinks = $this->normalizeStringArray($request->input('design_ref_links'));
        $driveRefLinks = $this->normalizeStringArray($request->input('drive_ref_links'));
        $colorPalette = $this->normalizeStringArray($request->input('color_palette'), true);
        $visualDirection = isset($validated['visual_direction'])
            ? trim((string) $validated['visual_direction'])
            : ($validated['visual_direction_override'] ?? null);

        $wasInherited = empty($colorPalette) || empty($visualDirection) || empty($driveRefLinks);

        [$colorPalette, $visualDirection, $driveRefLinks] = $this->inheritDesignKitFields(
            $colorPalette,
            $visualDirection ?: null,
            $driveRefLinks,
            $type,
            $eventId,
            $divisionId
        );

        $designKitSource = $validated['design_kit_source'] ?? null;
        if (empty($designKitSource)) {
            if ($eventId) {
                $designKitSource = 'event';
            } elseif ($divisionId) {
                $designKitSource = 'division';
            } else {
                $designKitSource = 'manual';
            }
        }

        $category = $validated['category'] ?? $validated['category_key'] ?? null;
        $subcategory = $validated['subcategory'] ?? $validated['subcategory_key'] ?? null;

        $task = DB::transaction(function () use (
            $validated,
            $user,
            $ormawaId,
            $type,
            $eventId,
            $divisionId,
            $redactionLinks,
            $designRefLinks,
            $driveRefLinks,
            $colorPalette,
            $visualDirection,
            $category,
            $subcategory,
            $designKitSource,
            $wasInherited
        ) {
            $status = $validated['status'] ?? 'belum_dimulai';
            $targetPicId = $validated['pic_id'] ?? $validated['primary_pic_id'] ?? ($validated['pic_ids'][0] ?? null);
            $picTaskNumber = null;
            if ($targetPicId) {
                $numQuery = Task::where('pic_id', $targetPicId);
                if ($type === 'acara' && $eventId) {
                    $numQuery->where('event_id', $eventId);
                } elseif ($divisionId) {
                    $numQuery->where('division_id', $divisionId);
                }
                $picTaskNumber = ((int) $numQuery->max('pic_task_number')) + 1;
            }

            $resolvedCoordinatorId = $validated['coordinator_id'] ?? null;
            if (empty($resolvedCoordinatorId)) {
                if ($type === 'acara' && $eventId) {
                    $ev = Event::find($eventId);
                    $resolvedCoordinatorId = $ev?->coordinator_id;
                } elseif ($divisionId) {
                    $div = Division::find($divisionId);
                    $resolvedCoordinatorId = $div?->coordinator_id;
                }
                if (empty($resolvedCoordinatorId)) {
                    $resolvedCoordinatorId = $user->id;
                }
            }

            $createdTask = Task::create([
                'ormawa_id' => $ormawaId,
                'type' => $type,
                'event_id' => $eventId,
                'division_id' => $divisionId,
                'pic_id' => $targetPicId,
                'pic_task_number' => $picTaskNumber,
                'name' => trim($validated['name']),
                'description' => $validated['description'] ?? null,
                'coordinator_id' => $resolvedCoordinatorId,
                'deadline' => $validated['deadline'] ?: null,
                'priority' => $validated['priority'] ?? 'sedang',
                'stage' => $validated['stage'] ?? 'pra_acara',
                'status' => $status,
                'approval_status' => $status === 'approved' ? 'approved' : ($status === 'perlu_revisi' ? 'need_revision' : 'pending'),
                'approved_by' => $status === 'approved' ? $user->id : null,
                'approved_at' => $status === 'approved' ? now() : null,
                'copywriting' => $validated['copywriting'] ?? null,
                'redaction_links' => $redactionLinks,
                'design_ref_links' => $designRefLinks,
                'drive_ref_links' => $driveRefLinks,
                'color_palette' => $colorPalette,
                'visual_direction' => $visualDirection,
                'category' => $category,
                'subcategory' => $subcategory,
                'category_key' => $category ? substr($category, 0, 50) : null,
                'subcategory_key' => $subcategory ? substr($subcategory, 0, 50) : null,
                'reference_id' => $validated['reference_id'] ?? null,
                'result_design_url' => $validated['result_design_url'] ?? null,
                'source_link' => $validated['source_link'] ?? null,
                'archive_enabled' => $validated['archive_enabled'] ?? true,
                'reference_candidate_enabled' => $validated['reference_candidate_enabled'] ?? false,
                'requires_file' => $validated['requires_file'] ?? false,
                'requires_source_link' => $validated['requires_source_link'] ?? false,
                'data_sensitivity' => $validated['data_sensitivity'] ?? 'normal',
                'design_kit_source' => $designKitSource,
                'visual_direction_override' => $visualDirection,
                'created_by' => $user->id,
            ]);

            $this->syncTaskPics(
                $createdTask,
                $validated['pic_id'] ?? null,
                $validated['pic_ids'] ?? [],
                $validated['primary_pic_id'] ?? null
            );

            $this->syncTaskLinks($createdTask, $redactionLinks, $designRefLinks, $driveRefLinks);

            $this->syncTaskChecklists($createdTask, $validated['checklists'] ?? null);

            TaskStatusLog::create([
                'task_id' => $createdTask->id,
                'from_status' => null,
                'to_status' => $createdTask->status,
                'changed_by' => $user->id,
                'source' => 'web',
                'note' => $wasInherited
                    ? 'Tugas baru dibuat dengan pewarisan Design Kit otomatis.'
                    : 'Tugas baru dibuat.',
            ]);

            return $createdTask;
        });

        $loadedTask = $task->fresh([
            'ormawa.campus',
            'pic',
            'pics',
            'checklists',
            'event',
            'division',
            'coordinator',
            'creator',
            'links',
            'statusLogs.changedBy',
        ]);

        $this->recalculateEventProgressSafely($loadedTask->event_id);

        $response = [
            'success' => true,
            'message' => 'Job desk berhasil ditambahkan',
            'data' => $loadedTask,
        ];

        // Pemicu Instan Reminder & Broadcast WA non-blocking setelah response (shared-hosting safe)
        $taskId = $loadedTask->id;
        if ($loadedTask->deadline && $loadedTask->status !== 'approved') {
            $response['instant_reminder_sent'] = true;
            dispatch(function () use ($taskId) {
                try {
                    $freshTask = Task::with(['event', 'division', 'pic', 'pics', 'coordinator'])->find($taskId);
                    if ($freshTask) {
                        app(TaskReminderService::class)->sendInstantReminderForTask($freshTask);
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Instant reminder on store failed: '.$e->getMessage());
                }
            })->afterResponse();
        }

        if ($request->boolean('broadcast_wa')) {
            $createdMedia = $request->file('file') ?? $request->file('attachment');
            if ($createdMedia) {
                try {
                    app(WhatsappGatewayService::class)->notifyTaskCreated($loadedTask, $createdMedia);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('WA notifyTaskCreated failed: '.$e->getMessage());
                }
            } else {
                dispatch(function () use ($taskId) {
                    try {
                        $freshTask = Task::with(['event', 'division', 'pic', 'pics', 'coordinator'])->find($taskId);
                        if ($freshTask) {
                            app(WhatsappGatewayService::class)->notifyTaskCreated($freshTask, null);
                        }
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::warning('WA notifyTaskCreated failed: '.$e->getMessage());
                    }
                })->afterResponse();
            }

            $response['whatsapp_preview'] = $this->buildWhatsappPreview($loadedTask);
        }

        return response()->json($response, 201);
    }

    /**
     * Detail tugas lengkap beserta checklist, riwayat uploads, logs status, dan link kerja.
     */
    public function show(string|int $id): JsonResponse
    {
        $task = Task::with([
            'ormawa.campus',
            'event.designSystem.colors',
            'event.designSystem.links',
            'division.designSystem.colors',
            'division.designSystem.links',
            'pic',
            'coordinator',
            'approver',
            'creator',
            'pics',
            'checklists.doneBy',
            'uploads.uploadedBy',
            'statusLogs.changedBy',
            'links',
            'reference',
        ])->find($id);

        if (! $task) {
            return $this->error('Tugas tidak ditemukan', 404);
        }

        return $this->success($task, 'Detail tugas berhasil diambil');
    }

    /**
     * Perbarui data job desk secara penuh atau parsial, catat ke task_status_logs, & opsional siaran WA.
     */
    public function update(Request $request, string|int $id): JsonResponse
    {
        $task = Task::with(['pic', 'pics', 'event', 'division'])->find($id);

        if (! $task) {
            return $this->error('Tugas tidak ditemukan', 404);
        }

        $user = $request->user();
        if (! app(TaskPolicy::class)->manageTask($user, $task)) {
            return $this->error('Anda tidak memiliki hak akses untuk memperbarui job desk ini.', 403);
        }

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'type' => 'nullable|in:acara,divisi',
            'event_id' => 'nullable|exists:events,id',
            'division_id' => 'nullable|exists:divisions,id',
            'pic_id' => 'nullable|exists:users,id',
            'pic_ids' => 'nullable|array',
            'pic_ids.*' => 'exists:users,id',
            'primary_pic_id' => 'nullable|exists:users,id',
            'coordinator_id' => 'nullable|exists:users,id',
            'deadline' => 'nullable|date',
            'priority' => 'nullable|in:rendah,sedang,tinggi,kritis',
            'stage' => 'nullable|in:pra_acara,pasca_acara',
            'status' => 'nullable|in:'.self::STATUS_RULE,
            'description' => 'nullable|string',
            'copywriting' => 'nullable|string',
            'redaction_links' => 'nullable',
            'design_ref_links' => 'nullable',
            'drive_ref_links' => 'nullable',
            'color_palette' => 'nullable',
            'visual_direction' => 'nullable|string',
            'category' => 'nullable|string|max:100',
            'subcategory' => 'nullable|string|max:100',
            'category_key' => 'nullable|string|max:50',
            'subcategory_key' => 'nullable|string|max:50',
            'reference_id' => 'nullable|integer',
            'design_kit_source' => 'nullable|in:event,division,manual',
            'broadcast_wa' => 'nullable|boolean',
        ]);

        $oldStatus = $task->status;
        $oldEventId = $task->event_id;
        $oldPicId = $task->pic_id;
        $oldPicName = $task->pic?->name ?? 'Belum ditugaskan';

        $nextType = $validated['type'] ?? $task->type;
        $nextEventId = array_key_exists('event_id', $validated)
            ? ($nextType === 'acara' ? $validated['event_id'] : null)
            : ($nextType === 'acara' ? $task->event_id : null);
        $nextDivisionId = array_key_exists('division_id', $validated)
            ? $validated['division_id']
            : $task->division_id;

        if ($nextType === 'acara' && $nextEventId && empty($nextDivisionId)) {
            $eventRecord = Event::find($nextEventId);
            if ($eventRecord?->division_id) {
                $nextDivisionId = $eventRecord->division_id;
            }
        }

        $redactionLinks = $request->has('redaction_links')
            ? $this->normalizeStringArray($request->input('redaction_links'))
            : ($task->redaction_links ?? []);

        $designRefLinks = $request->has('design_ref_links')
            ? $this->normalizeStringArray($request->input('design_ref_links'))
            : ($task->design_ref_links ?? []);

        $driveRefLinks = $request->has('drive_ref_links')
            ? $this->normalizeStringArray($request->input('drive_ref_links'))
            : ($task->drive_ref_links ?? []);

        $colorPalette = $request->has('color_palette')
            ? $this->normalizeStringArray($request->input('color_palette'), true)
            : ($task->color_palette ?? []);

        $visualDirection = array_key_exists('visual_direction', $validated)
            ? (trim((string) ($validated['visual_direction'] ?? '')) ?: null)
            : $task->visual_direction;

        $contextChanged = ($nextEventId !== $task->event_id) || ($nextDivisionId !== $task->division_id) || ($nextType !== $task->type);
        if ($contextChanged || (empty($colorPalette) && empty($visualDirection) && empty($driveRefLinks))) {
            [$colorPalette, $visualDirection, $driveRefLinks] = $this->inheritDesignKitFields(
                $colorPalette,
                $visualDirection,
                $driveRefLinks,
                $nextType,
                $nextEventId,
                $nextDivisionId
            );
        }

        DB::transaction(function () use (
            $request,
            $validated,
            $task,
            $user,
            $oldStatus,
            $nextType,
            $nextEventId,
            $nextDivisionId,
            $redactionLinks,
            $designRefLinks,
            $driveRefLinks,
            $colorPalette,
            $visualDirection
        ) {
            $newStatus = $validated['status'] ?? $task->status;

            $updates = [
                'type' => $nextType,
                'event_id' => $nextEventId,
                'division_id' => $nextDivisionId,
                'redaction_links' => $redactionLinks,
                'design_ref_links' => $designRefLinks,
                'drive_ref_links' => $driveRefLinks,
                'color_palette' => $colorPalette,
                'visual_direction' => $visualDirection,
                'visual_direction_override' => $visualDirection,
                'status' => $newStatus,
            ];

            if (array_key_exists('name', $validated)) {
                $updates['name'] = trim($validated['name']);
            }
            if (array_key_exists('description', $validated)) {
                $updates['description'] = $validated['description'];
            }
            if (array_key_exists('copywriting', $validated)) {
                $updates['copywriting'] = $validated['copywriting'];
            }
            if (array_key_exists('coordinator_id', $validated)) {
                $updates['coordinator_id'] = $validated['coordinator_id'];
            }
            if (array_key_exists('deadline', $validated)) {
                $updates['deadline'] = $validated['deadline'] ?: null;
            }
            if (array_key_exists('priority', $validated)) {
                $updates['priority'] = $validated['priority'] ?? $task->priority;
            }
            if (array_key_exists('stage', $validated)) {
                $updates['stage'] = $validated['stage'] ?? $task->stage;
            }
            if (array_key_exists('category', $validated) || array_key_exists('category_key', $validated)) {
                $cat = $validated['category'] ?? $validated['category_key'] ?? null;
                $updates['category'] = $cat;
                $updates['category_key'] = $cat ? substr($cat, 0, 50) : null;
            }
            if (array_key_exists('subcategory', $validated) || array_key_exists('subcategory_key', $validated)) {
                $sub = $validated['subcategory'] ?? $validated['subcategory_key'] ?? null;
                $updates['subcategory'] = $sub;
                $updates['subcategory_key'] = $sub ? substr($sub, 0, 50) : null;
            }
            if (array_key_exists('reference_id', $validated)) {
                $updates['reference_id'] = $validated['reference_id'];
            }
            if (array_key_exists('design_kit_source', $validated)) {
                $updates['design_kit_source'] = $validated['design_kit_source'];
            }

            if ($newStatus !== $oldStatus) {
                if ($newStatus === 'approved') {
                    $updates['approval_status'] = 'approved';
                    $updates['approved_by'] = $user->id;
                    $updates['approved_at'] = now();
                } elseif ($newStatus === 'perlu_revisi') {
                    $updates['approval_status'] = 'need_revision';
                } elseif ($newStatus === 'menunggu_approval') {
                    $updates['approval_status'] = 'pending';
                }
            }

            $task->update($updates);

            if ($request->has('pic_id') || $request->has('pic_ids') || $request->has('primary_pic_id')) {
                $this->syncTaskPics(
                    $task,
                    $validated['pic_id'] ?? null,
                    $validated['pic_ids'] ?? [],
                    $validated['primary_pic_id'] ?? null
                );

                $updatedPicId = $task->fresh()->pic_id;
                if ((int) ($oldPicId ?? 0) !== (int) ($updatedPicId ?? 0) && $updatedPicId) {
                    $numQuery = Task::where('pic_id', $updatedPicId)->where('id', '!=', $task->id);
                    if ($nextType === 'acara' && $nextEventId) {
                        $numQuery->where('event_id', $nextEventId);
                    } elseif ($nextDivisionId) {
                        $numQuery->where('division_id', $nextDivisionId);
                    }
                    $task->update(['pic_task_number' => ((int) $numQuery->max('pic_task_number')) + 1]);
                }
            }

            if ($request->has('redaction_links') || $request->has('design_ref_links') || $request->has('drive_ref_links')) {
                $this->syncTaskLinks($task, $redactionLinks, $designRefLinks, $driveRefLinks);
            }

            $note = $newStatus !== $oldStatus
                ? "Job desk diperbarui & status berubah ke {$newStatus}."
                : 'Detail, brief, atau tenggat job desk diperbarui.';

            TaskStatusLog::create([
                'task_id' => $task->id,
                'from_status' => $oldStatus,
                'to_status' => $newStatus,
                'changed_by' => $user->id,
                'source' => 'web',
                'note' => $note,
            ]);
        });

        $loadedTask = $task->fresh([
            'ormawa.campus',
            'pic',
            'pics',
            'checklists',
            'event',
            'division',
            'coordinator',
            'creator',
            'links',
            'statusLogs.changedBy',
        ]);

        $picChanged = (int) ($oldPicId ?? 0) !== (int) ($loadedTask->pic_id ?? 0);
        if ($picChanged) {
            $newPicName = $loadedTask->pic?->name ?? 'Belum ditugaskan';
            TaskStatusLog::create([
                'task_id' => $loadedTask->id,
                'from_status' => $loadedTask->status,
                'to_status' => $loadedTask->status,
                'changed_by' => $user->id,
                'source' => 'web',
                'note' => "Pergantian PIC: {$oldPicName} -> {$newPicName}.",
            ]);
            $loadedTask->load('statusLogs.changedBy');
        }

        $this->recalculateEventProgressSafely($oldEventId, $loadedTask->event_id);

        $response = [
            'success' => true,
            'message' => 'Job desk berhasil diperbarui',
            'data' => $loadedTask,
        ];

        $updatedTaskId = $loadedTask->id;

        // Pemicu Instan Reminder & notifikasi WA non-blocking setelah response
        if ($loadedTask->deadline && $loadedTask->status !== 'approved') {
            $response['instant_reminder_sent'] = true;
            dispatch(function () use ($updatedTaskId) {
                try {
                    $freshTask = Task::with(['event', 'division', 'pic', 'pics', 'coordinator'])->find($updatedTaskId);
                    if ($freshTask) {
                        app(TaskReminderService::class)->sendInstantReminderForTask($freshTask);
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Instant reminder on update failed: '.$e->getMessage());
                }
            })->afterResponse();
        }

        // Kirim notifikasi WA tugas baru kepada PIC pengganti apabila terjadi pergantian PIC
        if ($picChanged && ! empty($loadedTask->pic_id)) {
            $response['pic_reassigned'] = true;
            $response['reassignment_wa_status'] = 'queued';
            dispatch(function () use ($updatedTaskId) {
                try {
                    $freshTask = Task::with(['event', 'division', 'pic', 'pics', 'coordinator'])->find($updatedTaskId);
                    if ($freshTask) {
                        app(WhatsappGatewayService::class)->notifyTaskCreated($freshTask);
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('WA reassignment notifyTaskCreated failed: '.$e->getMessage());
                }
            })->afterResponse();
        }

        if ($request->boolean('broadcast_wa')) {
            $changes = [];
            if (array_key_exists('deadline', $validated)) {
                $changes['Tenggat Waktu'] = $loadedTask->deadline ? $loadedTask->deadline->timezone('Asia/Makassar')->format('d M Y, H:i').' WITA' : 'Dihapus';
            }
            if (array_key_exists('priority', $validated)) {
                $changes['Prioritas'] = strtoupper((string) $loadedTask->priority);
            }
            if ($request->has('pic_id') || $request->has('pic_ids') || $request->has('primary_pic_id')) {
                $picNames = $loadedTask->pics->pluck('name')->filter()->values();
                if ($picNames->isEmpty() && $loadedTask->pic) {
                    $picNames = collect([$loadedTask->pic->name]);
                }
                $changes['PIC Terpilih'] = $picNames->isNotEmpty() ? $picNames->implode(', ') : '-';
            }
            if (empty($changes)) {
                $changes['Informasi'] = 'Pembaruan detail / brief job desk';
            }

            if (! ($picChanged && ! empty($loadedTask->pic_id))) {
                dispatch(function () use ($updatedTaskId, $changes) {
                    try {
                        $freshTask = Task::with(['event', 'division', 'pic', 'pics'])->find($updatedTaskId);
                        if ($freshTask) {
                            app(WhatsappGatewayService::class)->notifyTaskUpdated($freshTask, $changes);
                        }
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::warning('WA notifyTaskUpdated failed: '.$e->getMessage());
                    }
                })->afterResponse();
            }

            $response['whatsapp_preview'] = $this->buildWhatsappPreview($loadedTask);
        }

        return response()->json($response, 200);
    }

    /**
     * Arsipkan atau pulihkan tugas (flip is_archived true <-> false).
     */
    public function toggleArchive(Request $request, string|int $id): JsonResponse
    {
        $task = Task::with(['event', 'division'])->find($id);

        if (! $task) {
            return $this->error('Tugas tidak ditemukan', 404);
        }

        $user = $request->user();
        if (! app(TaskPolicy::class)->manageTask($user, $task)) {
            return $this->error('Anda tidak memiliki hak akses untuk mengarsipkan atau memulihkan job desk ini.', 403);
        }

        $nextArchived = ! (bool) $task->is_archived;

        DB::transaction(function () use ($task, $nextArchived, $user) {
            $task->is_archived = $nextArchived;
            $task->save();

            TaskStatusLog::create([
                'task_id' => $task->id,
                'from_status' => $task->status,
                'to_status' => $task->status,
                'changed_by' => $user->id,
                'source' => 'web',
                'note' => $nextArchived ? 'Job desk diarsipkan.' : 'Job desk dipulihkan dari arsip.',
            ]);
        });

        $this->recalculateEventProgressSafely($task->event_id);

        $label = $nextArchived ? 'diarsipkan' : 'dipulihkan dari arsip';

        return $this->success(
            $task->fresh(['ormawa.campus', 'pic', 'pics', 'checklists', 'event', 'division', 'coordinator']),
            "Job desk \"{$task->name}\" berhasil {$label}"
        );
    }

    /**
     * Update status progres pengerjaan tugas (mencatat riwayat ke task_status_logs).
     */
    public function updateStatus(Request $request, string|int $id): JsonResponse
    {
        $task = Task::with(['event', 'division', 'pics'])->find($id);

        if (! $task) {
            return $this->error('Tugas tidak ditemukan', 404);
        }

        $user = $request->user();
        $taskPolicy = app(TaskPolicy::class);

        if (! $taskPolicy->executeTask($user, $task)) {
            return $this->error('Anda tidak memiliki hak akses untuk memperbarui status job desk ini.', 403);
        }

        $request->validate([
            'status' => 'required|string',
        ]);

        $requestedStatus = (string) $request->input('status');
        $isManager = $taskPolicy->manageTask($user, $task);

        if (! $isManager && ! in_array($requestedStatus, self::PIC_ALLOWED_STATUSES, true)) {
            return $this->error(
                'Status tersebut hanya dapat diatur melalui alur review atau keputusan koordinator.',
                403
            );
        }

        $validated = $request->validate([
            'status' => 'required|in:'.self::STATUS_RULE,
            'note' => 'nullable|string',
            'revision_notes' => 'nullable|string',
            'stuck_notes' => 'nullable|string',
            'source' => 'nullable|in:web,whatsapp,system',
        ]);

        $oldStatus = $task->status;
        $newStatus = $validated['status'];

        DB::transaction(function () use ($task, $oldStatus, $newStatus, $validated, $user) {
            $updates = [
                'status' => $newStatus,
            ];

            if ($newStatus === 'approved') {
                $updates['approval_status'] = 'approved';
                $updates['approved_by'] = $user->id;
                $updates['approved_at'] = now();
            } elseif ($newStatus === 'perlu_revisi') {
                $updates['approval_status'] = 'need_revision';
                if (! empty($validated['revision_notes'])) {
                    $updates['revision_notes'] = $validated['revision_notes'];
                }
            } elseif ($newStatus === 'menunggu_approval') {
                $updates['approval_status'] = 'pending';
            }

            if ($newStatus === 'stuck' && ! empty($validated['stuck_notes'])) {
                $updates['stuck_notes'] = $validated['stuck_notes'];
            }

            $task->update($updates);

            TaskStatusLog::create([
                'task_id' => $task->id,
                'from_status' => $oldStatus,
                'to_status' => $newStatus,
                'changed_by' => $user->id,
                'source' => $validated['source'] ?? 'web',
                'note' => $validated['note'] ?? null,
            ]);
        });

        $this->recalculateEventProgressSafely($task->event_id);

        return $this->success(
            $task->fresh(['statusLogs.changedBy', 'pic', 'pics', 'checklists', 'approver']),
            "Status tugas berhasil diperbarui ke {$newStatus}"
        );
    }

    /**
     * Serahkan hasil desain/pekerjaan oleh PIC jobdesk.
     */
    public function submitResult(Request $request, string|int $id): JsonResponse
    {
        $task = Task::with(['event', 'division', 'pics'])->find($id);

        if (! $task) {
            return $this->error('Tugas tidak ditemukan', 404);
        }

        $user = $request->user() ?? auth('sanctum')->user();
        if (! $user) {
            return $this->error('Autentikasi diperlukan untuk menyetorkan hasil pengerjaan.', 401);
        }

        if (! app(TaskPolicy::class)->executeTask($user, $task)) {
            return $this->error('Hanya PIC, Co-PIC, atau koordinator berwenang yang dapat menyetor hasil pada tugas ini.', 403);
        }

        $validated = $request->validate([
            'result_design_url' => 'nullable|string|max:1000',
            'source_link' => 'nullable|string|max:1000',
            'notes' => 'nullable|string',
            'output_type' => 'nullable|string|in:link,image,pdf,document,spreadsheet,other',
            'notify_group' => 'nullable|boolean',
            'file' => 'nullable|file|max:25600',
        ]);

        $nextVersion = (TaskUpload::where('task_id', $task->id)->max('version_number') ?? 0) + 1;

        $fileUrl = $validated['result_design_url'] ?? null;
        $outputType = $validated['output_type'] ?? 'link';
        $fileName = null;
        $fileSize = null;
        $fileType = null;

        if ($request->hasFile('file')) {
            $uploadedFile = $request->file('file');
            $storedPath = $uploadedFile->store('task_uploads', 'public');
            $fileUrl = asset('storage/'.$storedPath);
            $fileName = $uploadedFile->getClientOriginalName();
            $fileSize = $uploadedFile->getSize();
            $fileType = $uploadedFile->getClientMimeType();

            if (empty($validated['output_type'])) {
                if (str_starts_with($fileType, 'image/')) {
                    $outputType = 'image';
                } elseif ($fileType === 'application/pdf') {
                    $outputType = 'pdf';
                } else {
                    $outputType = 'other';
                }
            }
        }

        if (empty($fileUrl) && ! empty($validated['source_link'])) {
            $fileUrl = $validated['source_link'];
        }

        if (empty($fileUrl)) {
            return $this->error('Harap sertakan tautan hasil karya, tautan file (Drive/Canva/Figma), atau unggah berkas langsung.', 422);
        }

        TaskUpload::where('task_id', $task->id)->update(['is_final_candidate' => false]);

        $upload = TaskUpload::create([
            'task_id' => $task->id,
            'version_number' => $nextVersion,
            'file_url' => $fileUrl,
            'file_name' => $fileName,
            'file_size' => $fileSize,
            'file_type' => $fileType,
            'source_link' => $validated['source_link'] ?? null,
            'output_type' => $outputType,
            'notes' => $validated['notes'] ?? null,
            'is_final_candidate' => true,
            'uploaded_by' => $user->id,
        ]);

        $oldStatus = $task->status;
        $task->update([
            'result_design_url' => $fileUrl,
            'source_link' => $validated['source_link'] ?? $task->source_link,
            'status' => 'menunggu_approval',
            'approval_status' => 'pending',
        ]);

        TaskStatusLog::create([
            'task_id' => $task->id,
            'from_status' => $oldStatus,
            'to_status' => 'menunggu_approval',
            'changed_by' => $user->id,
            'source' => 'web',
            'note' => "Hasil karya (v{$nextVersion}) diserahkan: ".($validated['notes'] ?? 'Menunggu review koordinator.'),
        ]);

        $this->recalculateEventProgressSafely($task->event_id);

        // Kirim notifikasi WA progres disetor non-blocking setelah response
        if ($request->boolean('notify_group', true)) {
            $submittedTaskId = $task->id;
            $uploadId = $upload->id;
            dispatch(function () use ($submittedTaskId, $uploadId) {
                try {
                    $freshTask = Task::with(['event', 'division', 'pic', 'pics', 'coordinator'])->find($submittedTaskId);
                    $freshUpload = TaskUpload::find($uploadId);
                    if ($freshTask) {
                        app(WhatsappGatewayService::class)->notifyTaskSubmitted($freshTask, $freshUpload);
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('WA notifyTaskSubmitted failed: '.$e->getMessage());
                }
            })->afterResponse();
        }

        return $this->success(
            $task->fresh([
                'pic', 'coordinator', 'event', 'division', 'checklists.doneBy',
                'uploads.uploadedBy', 'statusLogs.changedBy', 'links', 'reference',
            ]),
            'Hasil pekerjaan berhasil diserahkan dan menunggu approval koordinator'
        );
    }

    /**
     * Review pekerjaan oleh koordinator/admin: approve atau minta revisi.
     */
    public function review(Request $request, string|int $id): JsonResponse
    {
        $task = Task::with(['event', 'division', 'pic', 'pics'])->find($id);

        if (! $task) {
            return $this->error('Tugas tidak ditemukan', 404);
        }

        $user = $request->user() ?? auth('sanctum')->user();

        if (! $user) {
            return $this->error('Autentikasi diperlukan untuk menyetujui atau meminta revisi tugas.', 401);
        }

        if (! app(TaskPolicy::class)->manageTask($user, $task)) {
            return $this->error('Hanya koordinator atau admin yang dapat menyetujui atau meminta revisi tugas.', 403);
        }

        $validated = $request->validate([
            'action' => 'required_without:status|in:approve,need_revision',
            'status' => 'required_without:action|in:approved,perlu_revisi,approve,need_revision',
            'revision_notes' => 'nullable|string',
            'save_to_references' => 'nullable|boolean',
        ]);

        $rawAction = $validated['action'] ?? $validated['status'];
        $action = in_array($rawAction, ['approve', 'approved'], true) ? 'approve' : 'need_revision';

        if ($action === 'need_revision' && empty(trim((string) ($validated['revision_notes'] ?? '')))) {
            return $this->error('Catatan revisi wajib diisi jika meminta revisi.', 422);
        }

        $oldStatus = $task->status;

        if ($action === 'need_revision') {
            $task->update([
                'status' => 'perlu_revisi',
                'approval_status' => 'need_revision',
                'revision_notes' => $validated['revision_notes'],
            ]);

            TaskStatusLog::create([
                'task_id' => $task->id,
                'from_status' => $oldStatus,
                'to_status' => 'perlu_revisi',
                'changed_by' => $user->id,
                'source' => 'web',
                'note' => 'Catatan revisi: '.$validated['revision_notes'],
            ]);

            $this->recalculateEventProgressSafely($task->event_id);

            // Kirim notifikasi revisi ke grup WA non-blocking
            $revTaskId = $task->id;
            $revNotes = $validated['revision_notes'];
            dispatch(function () use ($revTaskId, $revNotes) {
                try {
                    $freshTask = Task::with(['event', 'division', 'pic', 'pics', 'coordinator'])->find($revTaskId);
                    if ($freshTask) {
                        app(WhatsappGatewayService::class)->notifyTaskRevisionRequested($freshTask, $revNotes);
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('WA notifyTaskRevisionRequested failed: '.$e->getMessage());
                }
            })->afterResponse();

            $message = 'Tugas dikembalikan dengan catatan revisi.';
        } else {
            $task->update([
                'status' => 'approved',
                'approval_status' => 'approved',
                'approved_by' => $user->id,
                'approved_at' => Carbon::now('Asia/Makassar'),
                'revision_notes' => null,
            ]);

            TaskStatusLog::create([
                'task_id' => $task->id,
                'from_status' => $oldStatus,
                'to_status' => 'approved',
                'changed_by' => $user->id,
                'source' => 'web',
                'note' => 'Tugas disetujui (Approved) oleh koordinator.',
            ]);

            // Hitung ulang progress event jika terkait event
            $this->recalculateEventProgressSafely($task->event_id);

            // Simpan ke Bank Referensi jika diizinkan dan memiliki tautan hasil desain
            $saveToRef = $request->boolean('save_to_references', true);
            if ($saveToRef && ! empty($task->result_design_url)) {
                DesignReference::create([
                    'ormawa_id' => $task->ormawa_id,
                    'division_id' => $task->division_id,
                    'title' => $task->name,
                    'year' => Carbon::now('Asia/Makassar')->year,
                    'event_name' => $task->event?->name,
                    'division_name' => $task->division?->name,
                    'design_type' => $task->subcategory ?: ($task->category ?: 'desain'),
                    'category' => $task->category ?: 'Desain Grafis & Publikasi',
                    'subcategory' => $task->subcategory,
                    'drive_url' => $task->result_design_url,
                    'color_palette' => $task->color_palette ?? [],
                    'style_notes' => $task->visual_direction ?: $task->description,
                    'source' => 'Dari Jobdesk Approved',
                    'pic_name' => $task->pic?->name,
                    'keywords' => array_values(array_filter([
                        $task->name,
                        $task->event?->name,
                        $task->category,
                        $task->subcategory,
                    ])),
                ]);
                \Illuminate\Support\Facades\Cache::forget('bantukoor:references_filters');
            }

            // Kirim notifikasi WA approved dan rekap progres event non-blocking
            $approvedTaskId = $task->id;
            dispatch(function () use ($approvedTaskId) {
                try {
                    $freshTask = Task::with(['event', 'division', 'pic', 'pics', 'coordinator'])->find($approvedTaskId);
                    if ($freshTask) {
                        $gw = app(WhatsappGatewayService::class);
                        $gw->notifyTaskApproved($freshTask);
                        if ($freshTask->event) {
                            $gw->notifyEventProgress($freshTask->event);
                        }
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('WA notifyTaskApproved failed: '.$e->getMessage());
                }
            })->afterResponse();

            $message = 'Tugas berhasil disetujui (Approved) dan diarsipkan ke Bank Referensi.';
        }

        return $this->success(
            $task->fresh([
                'pic', 'coordinator', 'event', 'division', 'checklists.doneBy',
                'uploads.uploadedBy', 'statusLogs.changedBy', 'links', 'reference',
            ]),
            $message
        );
    }

    /**
     * Hapus / batalkan job desk dan kirim notifikasi pembatalan ke grup WhatsApp.
     */
    public function destroy(Request $request, string|int $id): JsonResponse
    {
        $task = Task::with(['event', 'division', 'pic', 'pics'])->find($id);

        if (! $task) {
            return $this->error('Tugas tidak ditemukan', 404);
        }

        $user = $request->user();
        if (! app(TaskPolicy::class)->manageTask($user, $task)) {
            return $this->error('Hanya koordinator atau admin berwenang yang dapat menghapus tugas.', 403);
        }

        // Kirim notifikasi pembatalan ke grup WA
        try {
            app(WhatsappGatewayService::class)->notifyTaskCancelled($task, $request->input('reason', 'Dibatalkan oleh koordinator via portal BantuKoor'));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('WA notifyTaskCancelled failed: '.$e->getMessage());
        }

        $eventId = $task->event_id;

        $task->taskPics()->delete();
        $task->links()->delete();
        $task->checklists()->delete();
        $task->uploads()->delete();
        $task->statusLogs()->delete();
        $task->delete();

        $this->recalculateEventProgressSafely($eventId);

        return $this->success(null, 'Tugas berhasil dibatalkan/dihapus');
    }

    /**
     * Bangun daftar alias panggilan anggota aktif untuk pencocokan AI & fallback parser.
     */
    private function buildMemberDirectory(Collection $members): array
    {
        $ignoredFirstWords = ['putu', 'made', 'gede', 'kadek', 'komang', 'ketut', 'ni', 'ayu', 'boss', 'nih', 'bro'];
        $explicitAliases = [
            'cici@humediktif.jaya' => ['cici', 'cheentya'],
            'irfan.dwi@student.undiksha.ac.id' => ['ipang', 'irfan'],
            'sila@gmail.com' => ['sila', 'srisila'],
            'wardana@humediktif.jaya' => ['wardana', 'suma'],
            'nizam@humediktif.jaya' => ['nizam', 'haerul'],
            'anin@humediktif.jaya' => ['anin', 'dianary'],
            'cdnzidarma@gmail.com' => ['darma', 'dharma', 'tanaya', 'dharma tanaya', 'darma tanaya'],
            'agus.sumerta@student.undiksha.ac.id' => ['agus', 'sumerta'],
            'yoga.sugiantara@studen.undiksha.ac.id' => ['yoga', 'sugiantara'],
        ];

        return $members->map(function (User $member) use ($ignoredFirstWords, $explicitAliases) {
            $aliases = [];
            $aliases[] = strtolower(trim($member->name));

            $tokens = preg_split('/\s+/', strtolower(trim($member->name))) ?: [];
            foreach ($tokens as $idx => $token) {
                $clean = preg_replace('/[^a-z0-9]/', '', $token);
                if ($clean && strlen($clean) >= 3 && (! in_array($clean, $ignoredFirstWords, true) || $idx === count($tokens) - 1)) {
                    $aliases[] = $clean;
                }
            }

            $emailLocal = strtolower(explode('@', (string) $member->email)[0] ?? '');
            foreach (explode('.', $emailLocal) as $part) {
                $cleanPart = preg_replace('/[^a-z0-9]/', '', $part);
                if ($cleanPart && strlen($cleanPart) >= 3) {
                    $aliases[] = $cleanPart;
                }
            }

            $lowerEmail = strtolower((string) $member->email);
            if (isset($explicitAliases[$lowerEmail])) {
                $aliases = array_merge($aliases, $explicitAliases[$lowerEmail]);
            }

            return [
                'id' => $member->id,
                'name' => $member->name,
                'global_role' => $member->global_role,
                'aliases' => array_values(array_unique(array_filter($aliases))),
            ];
        })->values()->all();
    }

    /**
     * Cocokkan PIC terbaik dari teks klausa berdasarkan alias anggota.
     */
    private function matchMemberInClause(string $clause, array $directory): ?array
    {
        $lower = strtolower($clause);
        $bestMatch = null;
        $bestLength = 0;

        foreach ($directory as $entry) {
            foreach ($entry['aliases'] as $alias) {
                if (preg_match('/\b'.preg_quote($alias, '/').'\b/i', $lower)) {
                    if (strlen($alias) > $bestLength) {
                        $bestMatch = $entry;
                        $bestLength = strlen($alias);
                    }
                }
            }
        }

        return $bestMatch;
    }

    /**
     * Saring tugas operasional hari-H non-kreatif apabila konteksnya divisi kreatif/publikasi.
     */
    private function isIrrelevantOperationalClause(string $clause, bool $isCreativeContext): bool
    {
        if (! $isCreativeContext) {
            return false;
        }

        $lower = strtolower($clause);
        $creativeSignals = [
            'pamflet', 'poster', 'flyer', 'desain', 'design', 'video', 'reels',
            'aftermovie', 'teaser', 'spanduk', 'banner', 'backdrop', 'baliho',
            'sertifikat', 'piagam', 'twibbon', 'feed', 'story', 'caption',
            'redaksi', 'publikasi', 'dokumentasi', 'foto', 'kamus', 'logo', 'id card',
            'cue card', 'rundown', 'surat', 'arsip', 'konten',
        ];

        foreach ($creativeSignals as $sig) {
            if (str_contains($lower, $sig)) {
                return false;
            }
        }

        $operationalSignals = [
            'konsumsi', 'nasi kotak', 'snack panitia', 'makan siang', 'air mineral',
            'angkat kursi', 'susun kursi', 'pasang tenda', 'jaga parkir', 'parkiran',
            'kebersihan ruangan', 'nyapu', 'mengepel', 'sound system', 'pasang kabel',
            'genset', 'listrik panggung', 'beli galon', 'cuci piring',
        ];

        foreach ($operationalSignals as $op) {
            if (str_contains($lower, $op)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Ekstrak tenggat waktu Bahasa Indonesia menjadi YYYY-MM-DD HH:mm atau null.
     */
    private function parseIndonesianDeadline(string $clause): ?string
    {
        $lower = strtolower($clause);
        $tz = 'Asia/Makassar';
        $now = Carbon::now($tz);
        $targetDate = null;
        $hasTime = false;
        $hour = 23;
        $minute = 59;

        // Pola tanggal eksplisit: YYYY-MM-DD
        if (preg_match('/\b(20\d{2})-(\d{1,2})-(\d{1,2})\b/', $lower, $m)) {
            $targetDate = Carbon::create((int) $m[1], (int) $m[2], (int) $m[3], 0, 0, 0, $tz);
        } elseif (preg_match('/\b(\d{1,2})[\/\-](\d{1,2})(?:[\/\-](20\d{2}))?\b/', $lower, $m)) {
            $year = ! empty($m[3]) ? (int) $m[3] : $now->year;
            $targetDate = Carbon::create($year, (int) $m[2], (int) $m[1], 0, 0, 0, $tz);
        } else {
            $months = [
                'januari' => 1, 'jan' => 1, 'februari' => 2, 'feb' => 2, 'maret' => 3, 'mar' => 3,
                'april' => 4, 'apr' => 4, 'mei' => 5, 'juni' => 6, 'jun' => 6,
                'juli' => 7, 'jul' => 7, 'agustus' => 8, 'agu' => 8, 'agt' => 8,
                'september' => 9, 'sep' => 9, 'oktober' => 10, 'okt' => 10,
                'november' => 11, 'nov' => 11, 'desember' => 12, 'des' => 12,
            ];
            $monthPattern = implode('|', array_keys($months));
            if (preg_match('/\b(?:tanggal\s+)?(\d{1,2})\s+('.$monthPattern.')(?:\s+(20\d{2}))?\b/i', $lower, $m)) {
                $monthNum = $months[strtolower($m[2])];
                $year = ! empty($m[3]) ? (int) $m[3] : $now->year;
                $targetDate = Carbon::create($year, $monthNum, (int) $m[1], 0, 0, 0, $tz);
            } elseif (preg_match('/\b(?:dua|2)\s+minggu\s+lagi\b/i', $lower)) {
                $targetDate = $now->copy()->addWeeks(2);
            } elseif (preg_match('/\b(?:tiga|3)\s+minggu\s+lagi\b/i', $lower)) {
                $targetDate = $now->copy()->addWeeks(3);
            } elseif (preg_match('/\b(?:satu|1|se)\s*minggu\s+lagi\b/i', $lower)) {
                $targetDate = $now->copy()->addWeek();
            } elseif (str_contains($lower, 'lusa')) {
                $targetDate = $now->copy()->addDays(2);
            } elseif (str_contains($lower, 'besok')) {
                $targetDate = $now->copy()->addDay();
            } elseif (str_contains($lower, 'hari ini') || str_contains($lower, 'malam ini') || str_contains($lower, 'sore ini')) {
                $targetDate = $now->copy();
            } elseif (str_contains($lower, 'minggu depan') || str_contains($lower, 'pekan depan')) {
                $targetDate = $now->copy()->addDays(7);
            } else {
                $weekdays = [
                    'senin' => Carbon::MONDAY,
                    'selasa' => Carbon::TUESDAY,
                    'rabu' => Carbon::WEDNESDAY,
                    'kamis' => Carbon::THURSDAY,
                    'jumat' => Carbon::FRIDAY,
                    'sabtu' => Carbon::SATURDAY,
                    'minggu' => Carbon::SUNDAY,
                ];
                foreach ($weekdays as $dayName => $dayConst) {
                    if (preg_match('/\b'.$dayName.'\b/i', $lower)) {
                        $targetDate = $now->copy()->next($dayConst);
                        break;
                    }
                }
            }
        }

        // Pola jam: jam 5 sore, pukul 14:30, jam 19.00, jam 8 malam
        if (preg_match('/\b(?:jam|pukul)\s*(\d{1,2})(?:[:.](\d{2}))?\s*(pagi|siang|sore|malam|wita|wib)?\b/i', $lower, $m)) {
            $hasTime = true;
            $h = (int) $m[1];
            $min = ! empty($m[2]) ? (int) $m[2] : 0;
            $period = strtolower($m[3] ?? '');

            if (($period === 'sore' || $period === 'malam') && $h < 12) {
                $h += 12;
            } elseif ($period === 'siang' && $h >= 1 && $h <= 4) {
                $h += 12;
            } elseif ($period === 'pagi' && $h === 12) {
                $h = 0;
            }

            $hour = max(0, min(23, $h));
            $minute = max(0, min(59, $min));
        } elseif (preg_match('/\b(\d{1,2})[:](\d{2})\s*(?:wita|wib)?\b/i', $lower, $m)) {
            $hasTime = true;
            $hour = max(0, min(23, (int) $m[1]));
            $minute = max(0, min(59, (int) $m[2]));
        }

        if (! $targetDate && ! $hasTime) {
            return null;
        }

        $final = ($targetDate ?? $now->copy())->setTime($hour, $minute, 0);

        return $final->format('Y-m-d H:i');
    }

    /**
     * Deteksi kategori, subkategori, dan prioritas dari teks tugas.
     */
    private function classifyTaskText(string $text): array
    {
        $lower = strtolower($text);

        $priority = 'sedang';
        if (str_contains($lower, 'kritis') || str_contains($lower, 'darurat') || str_contains($lower, 'secepatnya') || str_contains($lower, 'urgent banget')) {
            $priority = 'kritis';
        } elseif (str_contains($lower, 'penting') || str_contains($lower, 'prioritas') || str_contains($lower, 'mendesak') || str_contains($lower, 'segera') || str_contains($lower, 'besok') || str_contains($lower, 'hari ini')) {
            $priority = 'tinggi';
        } elseif (str_contains($lower, 'santai') || str_contains($lower, 'rendah') || str_contains($lower, 'opsional')) {
            $priority = 'rendah';
        }

        $rules = [
            [['twibbon', 'bingkai'], 'Desain Grafis & Publikasi', 'Twibbon'],
            [['spanduk', 'banner', 'baliho', 'x-banner', 'umbul'], 'Desain Grafis & Publikasi', 'Spanduk / Banner'],
            [['backdrop', 'photobooth', 'panggung'], 'Desain Grafis & Publikasi', 'Backdrop / Photobooth'],
            [['story', 'instastory'], 'Desain Grafis & Publikasi', 'Story Instagram'],
            [['feed', 'carousel', 'instagram', 'microblog', 'postingan'], 'Desain Grafis & Publikasi', 'Feed Instagram'],
            [['pamflet', 'poster', 'flyer', 'brosur', 'infografis'], 'Desain Grafis & Publikasi', 'Pamflet / Poster'],
            [['sertifikat', 'piagam', 'e-sertifikat', 'penghargaan'], 'Sertifikat & Administrasi Visual', 'Sertifikat / Piagam'],
            [['id card', 'idcard', 'name tag', 'lanyard', 'kokarde'], 'Sertifikat & Administrasi Visual', 'ID Card Panitia'],
            [['cue card', 'cuecard'], 'Sertifikat & Administrasi Visual', 'Cue Card / Rundown Visual'],
            [['reels', 'aftermovie', 'video', 'teaser', 'bumper'], 'Video & Dokumentasi', 'Aftermovie / Reels'],
            [['dokumentasi', 'foto', 'kamera', 'liputan'], 'Video & Dokumentasi', 'Dokumentasi Foto'],
            [['surat', 'peminjaman', 'rundown', 'proposal', 'notulen'], 'Copywriting & Kesekretariatan', 'Surat / Berkas Acara'],
            [['caption', 'copywriting', 'redaksi', 'narasi', 'rilis'], 'Copywriting & Kesekretariatan', 'Caption Media Sosial'],
        ];

        $category = 'Desain Grafis & Publikasi';
        $subcategory = 'Pamflet / Poster';

        foreach ($rules as [$keywords, $cat, $sub]) {
            foreach ($keywords as $kw) {
                if (str_contains($lower, $kw)) {
                    $category = $cat;
                    $subcategory = $sub;
                    break 2;
                }
            }
        }

        return [$priority, $category, $subcategory];
    }

    /**
     * Cari rekomendasi referensi terbaik dari tabel design_references atau tasks approved tahun lalu.
     */
    private function matchArchiveReference(string $title, ?string $category, ?string $subcategory): ?array
    {
        $titleTokens = collect(preg_split('/[^a-z0-9]+/', strtolower($title)) ?: [])
            ->filter(fn ($tok) => strlen($tok) >= 3)
            ->values()
            ->all();

        $bestCandidate = null;
        $bestScore = 0;
        $bestMatchedFile = null;

        if (Schema::hasTable('design_references')) {
            $references = DesignReference::all();
            foreach ($references as $ref) {
                $score = 0;
                if ($category && strcasecmp((string) $ref->category, $category) === 0) {
                    $score += 3;
                }
                if ($subcategory && strcasecmp((string) $ref->subcategory, $subcategory) === 0) {
                    $score += 5;
                }

                $haystackWords = array_merge(
                    $ref->keywords ?? [],
                    preg_split('/[^a-z0-9]+/', strtolower((string) $ref->title)) ?: []
                );

                foreach ($titleTokens as $tok) {
                    if (in_array($tok, $haystackWords, true)) {
                        $score += 2;
                    }
                }

                // Cek file spesifik di dalam array files (two-tier archive matching)
                $docMatchedFile = null;
                if (is_array($ref->files)) {
                    foreach ($ref->files as $file) {
                        $fileName = strtolower($file['name'] ?? '');
                        foreach ($titleTokens as $tok) {
                            if (str_contains($fileName, $tok)) {
                                $score += 4;
                                $docMatchedFile = $file;
                                break;
                            }
                        }
                    }
                }

                if ($score > $bestScore) {
                    $bestScore = $score;
                    $bestMatchedFile = $docMatchedFile;
                    $bestCandidate = [
                        'id' => $ref->id,
                        'source_type' => 'design_reference',
                        'title' => $ref->title,
                        'year' => $ref->year,
                        'event_name' => $ref->event_name,
                        'category' => $ref->category,
                        'subcategory' => $ref->subcategory,
                        'drive_url' => $ref->drive_url,
                        'specific_file_url' => $docMatchedFile['url'] ?? null,
                        'matched_file_name' => $docMatchedFile['name'] ?? null,
                        'matched_file' => $docMatchedFile,
                        'color_palette' => $ref->color_palette ?? [],
                        'style_notes' => $ref->style_notes,
                    ];
                }
            }
        }

        $approvedTasks = Task::with(['event', 'ormawa'])
            ->where('status', 'approved')
            ->latest()
            ->take(30)
            ->get();

        foreach ($approvedTasks as $pastTask) {
            $score = 0;
            $pastCat = $pastTask->category ?? $pastTask->category_key;
            $pastSub = $pastTask->subcategory ?? $pastTask->subcategory_key;

            if ($category && $pastCat && strcasecmp($pastCat, $category) === 0) {
                $score += 3;
            }
            if ($subcategory && $pastSub && strcasecmp($pastSub, $subcategory) === 0) {
                $score += 5;
            }

            $pastWords = preg_split('/[^a-z0-9]+/', strtolower((string) $pastTask->name)) ?: [];
            foreach ($titleTokens as $tok) {
                if (in_array($tok, $pastWords, true)) {
                    $score += 2;
                }
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestCandidate = [
                    'id' => $pastTask->id,
                    'source_type' => 'approved_task',
                    'title' => $pastTask->name,
                    'year' => $pastTask->created_at?->year ?? 2025,
                    'event_name' => $pastTask->event?->name ?? ($pastTask->ormawa?->short_name ?? 'Arsip Divisi'),
                    'category' => $pastCat,
                    'subcategory' => $pastSub,
                    'drive_url' => ($pastTask->drive_ref_links[0] ?? null) ?: $pastTask->source_link ?: $pastTask->result_design_url,
                    'color_palette' => $pastTask->color_palette ?? [],
                    'style_notes' => $pastTask->visual_direction ?: $pastTask->description,
                ];
            }
        }

        return $bestScore >= 2 ? $bestCandidate : null;
    }

    /**
     * Bersihkan awalan kalimat perintah dan nama PIC pada judul task hasil ekstraksi.
     */
    private function cleanExtractedTaskTitle(string $rawTitle, ?array $matchedMember = null): string
    {
        $title = trim($rawTitle);

        // Hapus pola perintah pembuka berulang (tanpa menghapus kata kerja inti seperti "buatkan")
        $commandPrefixPattern = '/^(?:tambahkan\s+job\s*desk|tambah\s+job\s*desk|tambahkan\s+tugas|tambah\s+tugas|buatkan\s+job\s*desk|buatkan\s+tugas|minta\s+tolong|tolongin|tolong|minta|mohon|suruh|agar|supaya|dan|untuk)\s+/i';
        for ($i = 0; $i < 4; $i++) {
            $next = preg_replace($commandPrefixPattern, '', $title);
            if ($next === null || $next === $title) {
                break;
            }
            $title = trim($next);
        }

        // Hapus alias PIC jika muncul di awal klausa atau sebagai target di akhir klausa (mis. "untuk Dharma Tanaya")
        if (! empty($matchedMember['aliases'])) {
            $aliasAlternation = implode('|', array_map(fn ($a) => preg_quote((string) $a, '/'), $matchedMember['aliases']));
            if (! empty($matchedMember['name'])) {
                $aliasAlternation .= '|'.preg_quote((string) $matchedMember['name'], '/');
            }
            if ($aliasAlternation !== '') {
                $title = preg_replace('/^(?:untuk\s+|oleh\s+|ke\s+)?(?:'.$aliasAlternation.')\b[,:\s-]*/i', '', $title) ?? $title;
                $title = preg_replace('/^(?:tolong|minta)\s+(?:untuk\s+)?(?:'.$aliasAlternation.')\b[,:\s-]*/i', '', $title) ?? $title;
                $title = preg_replace('/\s+(?:untuk|oleh|ke|sama)\s+(?:'.$aliasAlternation.')\b[,:\s-]*$/i', '', $title) ?? $title;
            }
        }

        // Hapus frasa sambung instruksi suara: "ya jobdesnya itu adalah", "jobdesnya itu adalah", "tugasnya adalah" beserta teks pengantar sebelumnya
        $title = preg_replace('/^.*?\b(?:ya\s+)?(?:job\s*des(?:k)?(?:nya)?|tugas(?:nya)?)\s*(?:itu\s*)?(?:adalah|yaitu)?\s*/i', '', $title) ?? $title;

        // Potong sisa klausa trailing instruksi suara (deadline, brief, referensi)
        $title = preg_replace('/\s+\b(?:tongkatnya|tenggatnya|deadline|gripnya|brief(?:-?nya)?|redaksi(?:nya)?|untuk\s+referensi|carikan\s+referensi|referensi)\b.*$/i', '', $title) ?? $title;

        // Hapus nama acara umum jika tersambung di tengah/akhir judul tugas kreatif
        $title = preg_replace('/\b(?:forkom\s+goes\s+to\s+school|fgs|pdk(?:\s+202\d)?)\b/i', '', $title) ?? $title;

        // Hapus sisa deadline relatif atau jam di judul
        $title = preg_replace('/\b(?:besok|lusa|hari ini|malam ini|sore ini|minggu depan|pekan depan|(?:dua|2|tiga|3|satu|1|se)\s+minggu\s+lagi)(?:\s+(?:jam|pukul)\s+\d{1,2}(?:[:.]\d{2})?(?:\s*(?:pagi|siang|sore|malam|wita|wib))?)?/i', '', $title) ?? $title;
        $title = trim(preg_replace('/\s+/', ' ', $title) ?? '', " \t\n\r\0\x0B,.");

        // Rapikan kata kerja kolokial di awal judul
        $title = preg_replace('/^(?:buatkan|buatin|bikinin|bikin|buat|membuat)\s+/i', 'Membuat ', $title) ?? $title;
        $title = preg_replace('/^(?:desainkan|desainin|desain)\s+/i', 'Mendesain ', $title) ?? $title;
        $title = preg_replace('/^(?:editkan|editin|edit)\s+/i', 'Mengedit ', $title) ?? $title;
        $title = preg_replace('/^(?:siapkan|siapin)\s+/i', 'Menyiapkan ', $title) ?? $title;

        $title = trim($title);
        if ($title === '') {
            $title = trim($rawTitle);
        }

        $formatted = mb_strtoupper(mb_substr($title, 0, 1)).mb_substr($title, 1);
        if (mb_strlen($formatted) > 140) {
            $formatted = mb_substr($formatted, 0, 137).'...';
        }

        return $formatted;
    }

    /**
     * Ekstrak URL dari teks instruksi bila ada tautan yang disebut langsung.
     */
    private function extractUrlsByCategory(string $text): array
    {
        preg_match_all('/https?:\/\/[^\s,;"\')>]+/i', $text, $matches);
        $urls = $matches[0] ?? [];

        $redaction = [];
        $designRef = [];
        $driveRef = [];

        foreach ($urls as $url) {
            $lower = strtolower($url);
            if (str_contains($lower, 'docs.google.com') || str_contains($lower, 'notion.')) {
                $redaction[] = $url;
            } elseif (str_contains($lower, 'drive.google.com')) {
                $driveRef[] = $url;
            } else {
                $designRef[] = $url;
            }
        }

        return [$redaction, $designRef, $driveRef];
    }

    /**
     * Panggil Google Gemini API dengan model fallback cascading untuk mengekstrak daftar tugas.
     */
    private function parseWithGemini(
        string $transcript,
        array $directory,
        string $targetLabel,
        bool $isCreativeContext
    ): array {
        $apiKey = trim((string) (config('services.gemini.key') ?: env('GEMINI_API_KEY', '')));
        if ($apiKey === '') {
            return [
                'success' => false,
                'data' => null,
                'model' => null,
                'error' => 'GEMINI_API_KEY belum dikonfigurasi di backend/.env',
            ];
        }

        $preferredModel = config('services.gemini.model', 'gemini-3.5-flash');
        $candidateModels = array_values(array_unique([
            $preferredModel,
            'gemini-3.5-flash',
            'gemini-3.8-flash',
            'gemini-flash-latest',
        ]));

        $todayIso = Carbon::now('Asia/Makassar')->format('Y-m-d H:i');
        $memberContext = json_encode($directory, JSON_UNESCAPED_UNICODE);

        $creativeInstruction = $isCreativeContext
            ? 'Konteks divisi adalah Kreatif/Humas/Publikasi: ABAIKAN tugas operasional hari-H yang tidak relevan (seperti konsumsi, angkat kursi, pasang tenda, parkir, kebersihan, sound system) dan catat ringkasannya di ignored_items.'
            : 'Ekstrak seluruh tugas yang relevan dengan konteks acara/divisi.';

        $prompt = <<<PROMPT
Anda adalah asisten koordinator organisasi mahasiswa BantuKoor (UNDIKSHA / FORKOM KIP).
Waktu sekarang (WITA): {$todayIso}.
Target lingkup: {$targetLabel}.
{$creativeInstruction}

Daftar anggota aktif beserta ID dan nama panggilan:
{$memberContext}

Aturan Penamaan Judul (SANGAT PENTING):
- Judul HANYA berisi aksi inti tugas (contoh: "Membuat piagam narasumber", "Membuat pamflet pendaftaran FGS").
- JANGAN memasukkan nama PIC (misal: "Dharma Tanaya"), nama acara ("forkom goes to school", "fgs", "pdk"), atau frasa perintah ("tambahkan tugas", "jobdesnya itu adalah", "tolong buatkan").

Aturan Pemecahan Klausa & Salah Dengar Suara:
- JANGAN pecah klausa hanya karena ada kata sambung "atau" (misalnya "atau redaksinya nanti menyusul"). Klausa tersebut tetap bagian dari tugas yang sama.
- Toleransi salah dengar suara (fonetik): "tongkatnya" berarti "tenggatnya" (deadline), "gripnya" berarti "brief-nya", "sertipikat" berarti "sertifikat".
- Perhitungan waktu relatif: "dua minggu lagi" dihitung +14 hari dari waktu sekarang pukul 23:59 WITA. "satu minggu lagi" / "seminggu lagi" dihitung +7 hari dari sekarang pukul 23:59 WITA.
- Jika transkrip menyebutkan brief atau redaksi "menyusul" atau "nanti menyusul", isi `description` dan `copywriting` dengan string kosong "" atau null (JANGAN diisi teks dummy atau placeholder).

Tugas Anda:
Ubah transkrip rapat/suara berikut menjadi JSON valid TANPA markdown tambahan dengan struktur persis:
{
  "tasks": [
    {
      "name": "Judul job desk bersih tanpa kata perintah pembuka dan nama PIC",
      "pic_id": 123 atau null,
      "pic_name": "Nama lengkap dari daftar anggota atau null",
      "deadline": "YYYY-MM-DD HH:mm atau null jika tidak disebut",
      "priority": "rendah | sedang | tinggi | kritis",
      "category": "Desain Grafis & Publikasi | Sertifikat & Administrasi Visual | Video & Dokumentasi | Copywriting & Kesekretariatan",
      "subcategory": "Pamflet / Poster | Feed Instagram | Story Instagram | Twibbon | Spanduk / Banner | Backdrop / Photobooth | Sertifikat / Piagam | ID Card Panitia | Cue Card / Rundown Visual | Aftermovie / Reels | Dokumentasi Foto | Surat / Berkas Acara | Caption Media Sosial",
      "description": "Ringkasan brief singkat dari transkrip atau kosong jika menyusul",
      "copywriting": "Draft teks/copywriting jika disebut di transkrip atau null"
    }
  ],
  "ignored_items": ["Teks tugas operasional yang diabaikan jika ada"]
}

Transkrip input:
"{$transcript}"
PROMPT;

        $lastError = null;

        foreach ($candidateModels as $model) {
            try {
                $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";
                $response = Http::timeout(12)->post($endpoint, [
                    'contents' => [
                        [
                            'parts' => [
                                ['text' => $prompt],
                            ],
                        ],
                    ],
                    'generationConfig' => [
                        'temperature' => 0.1,
                        'responseMimeType' => 'application/json',
                    ],
                ]);

                if ($response->successful()) {
                    $rawText = data_get($response->json(), 'candidates.0.content.parts.0.text');
                    if (is_string($rawText) && trim($rawText) !== '') {
                        $cleaned = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($rawText));
                        $decoded = json_decode((string) $cleaned, true);

                        if (is_array($decoded) && isset($decoded['tasks']) && is_array($decoded['tasks'])) {
                            return [
                                'success' => true,
                                'data' => $decoded,
                                'model' => $model,
                                'error' => null,
                            ];
                        }
                    }
                }

                $status = $response->status();
                $body = $response->body();
                $lastError = "Model [{$model}] HTTP {$status}: ".substr($body, 0, 160);
                \Illuminate\Support\Facades\Log::warning("Gemini API fallback cascading: {$lastError}");
            } catch (\Throwable $e) {
                $lastError = "Model [{$model}] exception: ".$e->getMessage();
                \Illuminate\Support\Facades\Log::warning("Gemini API connection error: {$lastError}");
            }
        }

        return [
            'success' => false,
            'data' => null,
            'model' => null,
            'error' => $lastError ?: 'Semua kandidat model Gemini gagal merespons.',
        ];
    }

    /**
     * Smart Fallback Parser berbasis aturan PHP ketika Gemini API gagal atau belum diisi.
     */
    private function parseWithFallback(
        string $transcript,
        array $directory,
        bool $isCreativeContext
    ): array {
        $normalizedText = str_replace(["\r\n", "\r"], "\n", trim($transcript));
        // Normalisasi salah dengar suara (phonetic typos) sebelum splitting
        $normalizedText = preg_replace('/\btongkatnya\b/i', 'tenggatnya', $normalizedText);
        $normalizedText = preg_replace('/\bgripnya\b/i', 'brief-nya', $normalizedText);
        $normalizedText = preg_replace('/\bsertipikat\b/i', 'sertifikat', $normalizedText);

        // Amankan frase waktu lampau seperti "tahun lalu", "minggu lalu" agar tidak terbelah oleh kata sambung "lalu"
        $normalizedText = preg_replace('/\b(tahun|minggu|bulan|hari|waktu|masa)\s+lalu\b/i', '$1__PAST_ARCHIVE__', $normalizedText);

        $normalizedText = preg_replace('/^\s*(?:[-*]|\d+[.)])\s+/m', "\n", $normalizedText);
        // Anti-split: JANGAN pecah klausa pada kata "atau"! Hanya pecah pada baris baru, titik-koma, atau kata sambung tugas berikutnya
        $rawSegments = preg_split('/\n+|;\s*|\b(?:lalu|kemudian|selanjutnya|terus|sama\s+(?:buat|bikin|desain|siapkan))\b/i', (string) $normalizedText) ?: [];

        $clauses = [];
        foreach ($rawSegments as $segment) {
            $subParts = preg_split('/,\s+(?=(?:dan\s+)?(?:untuk|tolong|tambahkan|tambah|minta|suruh|[a-z]+\s+(?:buat|bikin|kerjakan|siapkan|edit|desain)))/i', trim($segment)) ?: [];
            foreach ($subParts as $part) {
                $clean = trim(str_replace('__PAST_ARCHIVE__', ' lalu', $part), " \t\n\r\0\x0B,.");
                if (mb_strlen($clean) >= 5) {
                    $clauses[] = $clean;
                }
            }
        }

        if (empty($clauses) && trim($transcript) !== '') {
            $clauses[] = trim($transcript);
        }

        $tasks = [];
        $ignoredItems = [];

        foreach ($clauses as $clause) {
            if ($this->isIrrelevantOperationalClause($clause, $isCreativeContext)) {
                $ignoredItems[] = $clause;
                continue;
            }

            $matchedMember = $this->matchMemberInClause($clause, $directory);
            $deadline = $this->parseIndonesianDeadline($clause);
            [$priority, $category, $subcategory] = $this->classifyTaskText($clause);
            $formattedTitle = $this->cleanExtractedTaskTitle($clause, $matchedMember);

            // Jika brief atau redaksi disebut "menyusul", jangan isi teks dummy
            $lowerClause = strtolower($clause);
            $isMenyusul = str_contains($lowerClause, 'menyusul') && (str_contains($lowerClause, 'brief') || str_contains($lowerClause, 'redaksi') || str_contains($lowerClause, 'grip'));
            $desc = $isMenyusul ? '' : "Ekstraksi otomatis dari instruksi rapat: \"{$clause}\".";

            $tasks[] = [
                'name' => $formattedTitle,
                'pic_id' => $matchedMember['id'] ?? null,
                'pic_name' => $matchedMember['name'] ?? null,
                'deadline' => $deadline,
                'priority' => $priority,
                'category' => $category,
                'subcategory' => $subcategory,
                'description' => $desc,
                'copywriting' => null,
            ];
        }

        return [
            'tasks' => $tasks,
            'ignored_items' => $ignoredItems,
        ];
    }

    /**
     * Transkripsikan audio rekaman suara ke teks menggunakan Groq Whisper STT (dengan cadangan Gemini).
     */
    public function aiTranscribe(Request $request, AiTaskExtractorService $aiService): JsonResponse
    {
        $request->validate([
            'audio' => 'required|file|max:25600',
        ]);

        $result = $aiService->transcribeAudio($request->file('audio'));

        if (! $result['success']) {
            return $this->error($result['error'] ?? 'Gagal mentranskripsikan audio.', 422, $result);
        }

        return $this->success([
            'text' => $result['text'],
            'provider' => $result['provider'],
            'model' => $result['model'],
        ], 'Audio berhasil ditranskripsikan.');
    }

    /**
     * Ekstrak transkrip suara / teks rapat menjadi daftar job desk terstruktur & rekomendasikan arsip tahun lalu.
     */
    public function aiParse(Request $request, AiTaskExtractorService $aiService, ReferenceMatcherService $matcherService): JsonResponse
    {
        $validated = $request->validate([
            'transcript' => 'required|string|min:3',
            'target_type' => 'nullable|in:acara,divisi',
            'event_id' => 'nullable|exists:events,id',
            'division_id' => 'nullable|exists:divisions,id',
        ]);

        $user = $request->user();
        $targetType = $validated['target_type'] ?? (! empty($validated['event_id']) ? 'acara' : 'divisi');
        $event = ! empty($validated['event_id']) ? Event::with('division')->find($validated['event_id']) : null;
        $divisionId = $validated['division_id'] ?? $event?->division_id ?? $user->division_id;
        $division = $divisionId ? Division::find($divisionId) : null;

        $targetLabel = $targetType === 'acara' && $event
            ? "Acara: {$event->name}"
            : ('Divisi: '.($division?->name ?? 'Humas & Media Kreatif'));

        $isCreativeContext = true;
        if ($division && ! str_contains(strtolower((string) $division->slug.' '.$division->name), 'humas') && ! str_contains(strtolower((string) $division->name), 'kreatif') && ! str_contains(strtolower((string) $division->name), 'publikasi')) {
            $isCreativeContext = false;
        }

        $activeMembers = User::where('is_active', true)->orderBy('name')->get();
        $directory = $this->buildMemberDirectory($activeMembers);
        $membersById = $activeMembers->keyBy('id');

        [$inheritedPalette, $inheritedVisualDirection, $inheritedDriveLinks] = $this->inheritDesignKitFields(
            [],
            null,
            [],
            $targetType,
            $event?->id,
            $division?->id
        );

        [$transcriptRedactionUrls, $transcriptDesignUrls, $transcriptDriveUrls] = $this->extractUrlsByCategory(
            $validated['transcript']
        );

        $extractorResult = $aiService->parseTranscriptToTasks(
            $validated['transcript'],
            $directory,
            $targetLabel,
            $isCreativeContext
        );

        if (! empty($extractorResult['tasks'])) {
            $engine = $extractorResult['ai_provider_used'] ?? 'groq';
            $aiModel = $extractorResult['ai_model_used'] ?? null;
            $aiErrorReason = null;
            $parsed = [
                'tasks' => $extractorResult['tasks'],
                'ignored_items' => $extractorResult['ignored_items'] ?? [],
            ];
        } else {
            $engine = 'fallback';
            $aiModel = 'smart_parser_lokal';
            $aiErrorReason = 'Layanan AI dialihkan ke Smart Parser Lokal PHP.';
            $parsed = $this->parseWithFallback(
                $validated['transcript'],
                $directory,
                $isCreativeContext
            );
        }

        $normalizedTasks = [];
        $transcriptLower = strtolower($validated['transcript']);
        $isTranscriptMenyusul = str_contains($transcriptLower, 'menyusul');

        foreach ($parsed['tasks'] ?? [] as $item) {
            $rawName = trim((string) ($item['name'] ?? ''));
            if ($rawName === '') {
                continue;
            }

            $picId = isset($item['pic_id']) && is_numeric($item['pic_id']) ? (int) $item['pic_id'] : null;
            $picUser = $picId ? $membersById->get($picId) : null;
            $matchedMemberInfo = null;

            if ($picUser) {
                $matchedMemberInfo = collect($directory)->firstWhere('id', $picUser->id);
            } elseif (! empty($item['pic_name'])) {
                $matched = $this->matchMemberInClause((string) $item['pic_name'], $directory);
                if ($matched) {
                    $matchedMemberInfo = $matched;
                    $picUser = $membersById->get($matched['id']);
                }
            }

            $cleanName = $this->cleanExtractedTaskTitle($rawName, $matchedMemberInfo);

            $deadline = ! empty($item['deadline']) ? trim((string) $item['deadline']) : null;
            if ($deadline !== null) {
                try {
                    $deadline = Carbon::parse($deadline, 'Asia/Makassar')->format('Y-m-d H:i');
                } catch (\Throwable) {
                    $deadline = null;
                }
            }

            [$fallbackPriority, $fallbackCat, $fallbackSub] = $this->classifyTaskText($cleanName.' '.($item['description'] ?? ''));
            $priority = in_array($item['priority'] ?? '', ['rendah', 'sedang', 'tinggi', 'kritis'], true)
                ? $item['priority']
                : $fallbackPriority;
            $category = ! empty($item['category']) ? (string) $item['category'] : $fallbackCat;
            $subcategory = ! empty($item['subcategory']) ? (string) $item['subcategory'] : $fallbackSub;

            $recommendedRef = null;
            if (! empty($item['recommended_reference_id'])) {
                $refModel = DesignReference::find($item['recommended_reference_id']);
                if ($refModel) {
                    $matchedFile = null;
                    $targetFileName = strtolower(trim((string) ($item['matched_file_name'] ?? '')));
                    if ($targetFileName !== '' && is_array($refModel->files)) {
                        foreach ($refModel->files as $file) {
                            $fname = strtolower($file['name'] ?? '');
                            if (str_contains($fname, $targetFileName) || str_contains($targetFileName, $fname)) {
                                $matchedFile = $file;
                                break;
                            }
                        }
                    }
                    if (! $matchedFile && is_array($refModel->files) && count($refModel->files) === 1) {
                        $matchedFile = $refModel->files[0];
                    }

                    $recommendedRef = [
                        'id' => $refModel->id,
                        'source_type' => 'design_reference',
                        'title' => $refModel->title,
                        'year' => $refModel->year,
                        'event_name' => $refModel->event_name,
                        'design_type' => $refModel->design_type,
                        'category' => $refModel->category,
                        'subcategory' => $refModel->subcategory,
                        'drive_url' => $refModel->drive_url,
                        'specific_file_url' => $matchedFile['url'] ?? null,
                        'matched_file_name' => $matchedFile['name'] ?? ($item['matched_file_name'] ?? null),
                        'matched_file' => $matchedFile,
                        'color_palette' => $refModel->color_palette ?? [],
                        'style_notes' => $refModel->style_notes,
                        'score' => 99,
                        'match_reason' => $item['match_reason'] ?? "Dipilih oleh AI ({$refModel->title})",
                        'decided_by' => $engine ?: 'deepseek',
                    ];
                }
            }

            if (! $recommendedRef) {
                $recommendedRef = $matcherService->matchForTask($cleanName, $category, $subcategory, $item['description'] ?? null);
            }

            $itemRedaction = $this->normalizeStringArray($item['redaction_links'] ?? $transcriptRedactionUrls);
            $itemDesignRef = $this->normalizeStringArray($item['design_ref_links'] ?? $transcriptDesignUrls);
            $itemDriveRef = $this->normalizeStringArray(
                $item['drive_ref_links'] ?? (! empty($transcriptDriveUrls) ? $transcriptDriveUrls : $inheritedDriveLinks)
            );
            $itemPalette = $this->normalizeStringArray($item['color_palette'] ?? $inheritedPalette, true);
            $itemVisualDir = ! empty($item['visual_direction'])
                ? trim((string) $item['visual_direction'])
                : $inheritedVisualDirection;

            $rawDesc = isset($item['description']) ? trim((string) $item['description']) : '';
            if ($isTranscriptMenyusul && ($rawDesc === '' || str_contains(strtolower($rawDesc), 'menyusul'))) {
                $finalDescription = '';
            } elseif ($rawDesc !== '') {
                $finalDescription = $rawDesc;
            } else {
                $finalDescription = "Brief hasil ekstraksi AI untuk job desk {$cleanName}.";
            }

            $rawCopywriting = isset($item['copywriting']) ? trim((string) $item['copywriting']) : null;
            if ($isTranscriptMenyusul && ($rawCopywriting === null || $rawCopywriting === '' || str_contains(strtolower((string) $rawCopywriting), 'menyusul'))) {
                $finalCopywriting = null;
            } else {
                $finalCopywriting = $rawCopywriting ?: null;
            }

            $normalizedTasks[] = [
                'name' => $cleanName,
                'pic_id' => $picUser?->id,
                'pic_name' => $picUser?->name,
                'coordinator_id' => $user->id,
                'deadline' => $deadline,
                'priority' => $priority,
                'description' => $finalDescription,
                'copywriting' => $finalCopywriting,
                'redaction_links' => $itemRedaction,
                'design_ref_links' => $itemDesignRef,
                'drive_ref_links' => $itemDriveRef,
                'color_palette' => $itemPalette,
                'visual_direction' => $itemVisualDir,
                'category' => $category,
                'subcategory' => $subcategory,
                'recommended_reference' => $recommendedRef,
            ];
        }

        return $this->success([
            'engine' => $engine,
            'ai_model' => $aiModel,
            'ai_error_reason' => $aiErrorReason,
            'target_type' => $targetType,
            'event_id' => $targetType === 'acara' ? $event?->id : null,
            'division_id' => $division?->id,
            'target_label' => $targetLabel,
            'default_coordinator_id' => $user->id,
            'inherited_design_kit' => [
                'color_palette' => $inheritedPalette,
                'visual_direction' => $inheritedVisualDirection,
                'drive_ref_links' => $inheritedDriveLinks,
            ],
            'tasks' => $normalizedTasks,
            'ignored_items' => array_values($parsed['ignored_items'] ?? []),
        ], count($normalizedTasks).' job desk berhasil diekstrak dari transkrip');
    }

    /**
     * Simpan massal daftar tugas hasil review koordinator lengkap dalam satu transaksi database.
     */
    public function bulkStore(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'target_type' => 'nullable|in:acara,divisi',
            'event_id' => 'nullable|exists:events,id',
            'division_id' => 'nullable|exists:divisions,id',
            'broadcast_wa' => 'nullable|boolean',
            'tasks' => 'required|array|min:1',
            'tasks.*.name' => 'required|string|max:255',
            'tasks.*.type' => 'nullable|in:acara,divisi',
            'tasks.*.event_id' => 'nullable|exists:events,id',
            'tasks.*.division_id' => 'nullable|exists:divisions,id',
            'tasks.*.pic_id' => 'nullable|exists:users,id',
            'tasks.*.coordinator_id' => 'nullable|exists:users,id',
            'tasks.*.deadline' => 'nullable|date',
            'tasks.*.priority' => 'nullable|in:rendah,sedang,tinggi,kritis',
            'tasks.*.status' => 'nullable|in:'.self::STATUS_RULE,
            'tasks.*.description' => 'nullable|string',
            'tasks.*.copywriting' => 'nullable|string',
            'tasks.*.redaction_links' => 'nullable',
            'tasks.*.design_ref_links' => 'nullable',
            'tasks.*.drive_ref_links' => 'nullable',
            'tasks.*.color_palette' => 'nullable',
            'tasks.*.visual_direction' => 'nullable|string',
            'tasks.*.category' => 'nullable|string|max:100',
            'tasks.*.subcategory' => 'nullable|string|max:100',
            'tasks.*.reference_id' => 'nullable|integer',
            'tasks.*.checklists' => 'nullable|array',
        ]);

        $user = $request->user();
        $ormawaId = $user->ormawa_id;
        if (! $ormawaId) {
            return $this->error('User harus terhubung dengan ormawa sebelum menyimpan bulk job desk.', 422);
        }

        $defaultType = $validated['target_type'] ?? (! empty($validated['event_id']) ? 'acara' : 'divisi');
        $defaultEventId = $defaultType === 'acara' ? ($validated['event_id'] ?? null) : null;
        $defaultDivisionId = $validated['division_id'] ?? $user->division_id;

        if ($defaultType === 'acara' && $defaultEventId && empty($validated['division_id'])) {
            $eventRec = Event::find($defaultEventId);
            if ($eventRec?->division_id) {
                $defaultDivisionId = $eventRec->division_id;
            }
        }

        $taskPolicy = app(TaskPolicy::class);
        if (($defaultEventId || $defaultDivisionId) && ! $taskPolicy->manageTask(
            $user,
            null,
            $defaultEventId ? (int) $defaultEventId : null,
            $defaultDivisionId ? (int) $defaultDivisionId : null,
            $defaultType
        )) {
            return $this->error('Anda tidak memiliki hak akses untuk membuat bulk job desk pada lingkup tersebut.', 403);
        }

        foreach ($validated['tasks'] as $item) {
            $itemType = $item['type'] ?? $defaultType;
            $itemEventId = $itemType === 'acara' ? ($item['event_id'] ?? $defaultEventId) : null;
            $itemDivisionId = $item['division_id'] ?? $defaultDivisionId;

            if ($itemType === 'acara' && $itemEventId && empty($item['division_id']) && empty($validated['division_id'])) {
                $itemEventRec = Event::find($itemEventId);
                if ($itemEventRec?->division_id) {
                    $itemDivisionId = $itemEventRec->division_id;
                }
            }

            if (! $taskPolicy->manageTask(
                $user,
                null,
                $itemEventId ? (int) $itemEventId : null,
                $itemDivisionId ? (int) $itemDivisionId : null,
                $itemType
            )) {
                return $this->error('Anda tidak memiliki hak akses untuk membuat salah satu job desk pada lingkup tersebut.', 403);
            }
        }

        $createdIds = DB::transaction(function () use (
            $validated,
            $user,
            $ormawaId,
            $defaultType,
            $defaultEventId,
            $defaultDivisionId
        ) {
            $ids = [];

            foreach ($validated['tasks'] as $item) {
                $type = $item['type'] ?? $defaultType;
                $eventId = $type === 'acara' ? ($item['event_id'] ?? $defaultEventId) : null;
                $divisionId = $item['division_id'] ?? $defaultDivisionId;

                $redactionLinks = $this->normalizeStringArray($item['redaction_links'] ?? null);
                $designRefLinks = $this->normalizeStringArray($item['design_ref_links'] ?? null);
                $driveRefLinks = $this->normalizeStringArray($item['drive_ref_links'] ?? null);
                $colorPalette = $this->normalizeStringArray($item['color_palette'] ?? null, true);
                $visualDirection = isset($item['visual_direction'])
                    ? (trim((string) $item['visual_direction']) ?: null)
                    : null;

                [$colorPalette, $visualDirection, $driveRefLinks] = $this->inheritDesignKitFields(
                    $colorPalette,
                    $visualDirection,
                    $driveRefLinks,
                    $type,
                    $eventId,
                    $divisionId
                );

                $designKitSource = $eventId ? 'event' : ($divisionId ? 'division' : 'manual');
                $category = $item['category'] ?? null;
                $subcategory = $item['subcategory'] ?? null;
                $status = $item['status'] ?? 'belum_dimulai';
                $itemPicId = $item['pic_id'] ?? null;
                $picTaskNumber = null;
                if ($itemPicId) {
                    $numQuery = Task::where('pic_id', $itemPicId);
                    if ($type === 'acara' && $eventId) {
                        $numQuery->where('event_id', $eventId);
                    } elseif ($divisionId) {
                        $numQuery->where('division_id', $divisionId);
                    }
                    $picTaskNumber = ((int) $numQuery->max('pic_task_number')) + 1;
                }

                $createdTask = Task::create([
                    'ormawa_id' => $ormawaId,
                    'type' => $type,
                    'event_id' => $eventId,
                    'division_id' => $divisionId,
                    'pic_id' => $itemPicId,
                    'pic_task_number' => $picTaskNumber,
                    'name' => trim($item['name']),
                    'description' => $item['description'] ?? null,
                    'coordinator_id' => $item['coordinator_id'] ?? $user->id,
                    'deadline' => ! empty($item['deadline']) ? $item['deadline'] : null,
                    'priority' => $item['priority'] ?? 'sedang',
                    'stage' => 'pra_acara',
                    'status' => $status,
                    'approval_status' => 'pending',
                    'copywriting' => $item['copywriting'] ?? null,
                    'redaction_links' => $redactionLinks,
                    'design_ref_links' => $designRefLinks,
                    'drive_ref_links' => $driveRefLinks,
                    'color_palette' => $colorPalette,
                    'visual_direction' => $visualDirection,
                    'visual_direction_override' => $visualDirection,
                    'category' => $category,
                    'subcategory' => $subcategory,
                    'category_key' => $category ? substr($category, 0, 50) : null,
                    'subcategory_key' => $subcategory ? substr($subcategory, 0, 50) : null,
                    'reference_id' => $item['reference_id'] ?? null,
                    'design_kit_source' => $designKitSource,
                    'created_by' => $user->id,
                ]);

                if (! empty($item['pic_id'])) {
                    $this->syncTaskPics($createdTask, $item['pic_id'], [$item['pic_id']], $item['pic_id']);
                }

                if (! empty($redactionLinks) || ! empty($designRefLinks) || ! empty($driveRefLinks)) {
                    $this->syncTaskLinks($createdTask, $redactionLinks, $designRefLinks, $driveRefLinks);
                }

                $this->syncTaskChecklists($createdTask, $item['checklists'] ?? null);

                TaskStatusLog::create([
                    'task_id' => $createdTask->id,
                    'from_status' => null,
                    'to_status' => $createdTask->status,
                    'changed_by' => $user->id,
                    'source' => 'web',
                    'note' => ! empty($item['reference_id'])
                        ? 'Tugas dibuat melalui Input Suara AI dengan referensi arsip tahun lalu.'
                        : 'Tugas dibuat melalui Input Suara AI & Review Bulk.',
                ]);

                $ids[] = $createdTask->id;
            }

            return $ids;
        });

        $createdTasks = Task::with([
            'ormawa.campus',
            'pic',
            'pics',
            'checklists',
            'event',
            'division',
            'coordinator',
            'links',
        ])->whereIn('id', $createdIds)->get();

        $this->recalculateEventProgressSafely(...$createdTasks->pluck('event_id')->all());

        $response = [
            'success' => true,
            'message' => count($createdTasks).' job desk berhasil disimpan sekaligus',
            'data' => $createdTasks,
        ];

        // Pemicu Instan Reminder untuk setiap tugas bulk yang mendesak
        $sentCount = 0;
        foreach ($createdTasks as $ct) {
            if ($ct->deadline && $ct->status !== 'approved') {
                try {
                    $res = app(TaskReminderService::class)->sendInstantReminderForTask($ct);
                    if ($res) {
                        $sentCount++;
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Instant reminder on bulkStore failed: '.$e->getMessage());
                }
            }
        }
        if ($sentCount > 0) {
            $response['instant_reminder_sent'] = true;
            $response['instant_reminders_count'] = $sentCount;
        }

        if ($request->boolean('broadcast_wa') && $createdTasks->isNotEmpty()) {
            $waDispatch = [
                'total' => $createdTasks->count(),
                'sent' => 0,
                'failed' => 0,
                'statuses' => [],
            ];
            $waService = app(WhatsappGatewayService::class);
            foreach ($createdTasks as $ct) {
                try {
                    $waRes = $waService->notifyTaskCreated($ct);
                    $waStatus = $waRes['status'] ?? (! empty($waRes['success']) ? 'sent' : 'failed');
                    $waDispatch['statuses'][] = [
                        'task_id' => $ct->id,
                        'status' => $waStatus,
                    ];
                    if ($waStatus === 'failed') {
                        $waDispatch['failed']++;
                    } else {
                        $waDispatch['sent']++;
                    }
                } catch (\Throwable $e) {
                    $waDispatch['failed']++;
                    $waDispatch['statuses'][] = [
                        'task_id' => $ct->id,
                        'status' => 'failed',
                    ];
                    \Illuminate\Support\Facades\Log::warning('WA bulk notifyTaskCreated failed for task #'.$ct->id.': '.$e->getMessage());
                }
            }
            $response['whatsapp_dispatch'] = $waDispatch;
            $response['whatsapp_preview'] = $createdTasks
                ->map(fn (Task $t) => $this->buildWhatsappPreview($t))
                ->implode("\n\n----------------------------------------\n\n");
        }

        return response()->json($response, 201);
    }

    /**
     * Ambil detail tugas berdasarkan scope slug, pic slug, dan task number untuk workspace PIC.
     */
    public function showBySlug(Request $request, string $scopeSlug, string $picSlug, string|int $taskNumber): JsonResponse
    {
        $relations = [
            'ormawa.campus',
            'event.designSystem.colors',
            'event.designSystem.links',
            'division.designSystem.colors',
            'division.designSystem.links',
            'pic',
            'coordinator',
            'approver',
            'creator',
            'pics',
            'checklists.doneBy',
            'uploads.uploadedBy',
            'statusLogs.changedBy',
            'links',
            'reference',
        ];

        // 1. Cari kandidat task yang memiliki pic_task_number atau ID sesuai $taskNumber
        $candidates = Task::with($relations)
            ->where(function ($q) use ($taskNumber) {
                $q->where('pic_task_number', $taskNumber)
                    ->orWhere('id', $taskNumber);
            })
            ->get();

        if ($candidates->isEmpty()) {
            $candidates = Task::with($relations)->get();
        }

        $cleanScopeSlug = Str::slug($scopeSlug);
        $cleanPicSlug = Str::slug($picSlug);
        $intTaskNum = is_numeric($taskNumber) ? (int) $taskNumber : null;

        $matchedTask = null;

        // Cari task yang paling presisi
        foreach ($candidates as $candidate) {
            $scopeName = $candidate->event?->name ?? $candidate->division?->name ?? 'umum';
            $cScopeSlug = Str::slug($scopeName);

            $picNames = collect([$candidate->pic?->nickname, $candidate->pic?->name]);
            foreach ($candidate->pics as $p) {
                $picNames->push($p->nickname);
                $picNames->push($p->name);
            }
            $picSlugs = $picNames->filter()->map(function ($n) {
                return Str::slug(explode(' ', trim($n))[0] ?? '');
            });

            $scopeMatches = ($cScopeSlug === $cleanScopeSlug)
                || str_contains($cScopeSlug, $cleanScopeSlug)
                || str_contains($cleanScopeSlug, $cScopeSlug)
                || $cleanScopeSlug === 'umum';

            $picMatches = $picSlugs->contains($cleanPicSlug)
                || $picSlugs->some(fn ($s) => str_contains($s, $cleanPicSlug) || str_contains($cleanPicSlug, $s))
                || $cleanPicSlug === 'tim';

            $numMatches = ($candidate->pic_task_number === $intTaskNum)
                || ((int) $candidate->id === $intTaskNum);

            if ($scopeMatches && $picMatches && $numMatches) {
                $matchedTask = $candidate;
                break;
            }
        }

        // Fallback 1: Jika belum ketemu, cari yang cocok pic dan task number
        if (! $matchedTask) {
            foreach ($candidates as $candidate) {
                $picNames = collect([$candidate->pic?->nickname, $candidate->pic?->name]);
                foreach ($candidate->pics as $p) {
                    $picNames->push($p->nickname);
                    $picNames->push($p->name);
                }
                $picSlugs = $picNames->filter()->map(fn ($n) => Str::slug(explode(' ', trim($n))[0] ?? ''));
                $picMatches = $picSlugs->contains($cleanPicSlug) || $cleanPicSlug === 'tim';
                $numMatches = ($candidate->pic_task_number === $intTaskNum) || ((int) $candidate->id === $intTaskNum);

                if ($picMatches && $numMatches) {
                    $matchedTask = $candidate;
                    break;
                }
            }
        }

        // Fallback 2: task by id or pic_task_number
        if (! $matchedTask && $candidates->isNotEmpty()) {
            $matchedTask = $candidates->firstWhere('pic_task_number', $intTaskNum)
                ?? $candidates->firstWhere('id', $intTaskNum)
                ?? $candidates->first();
        }

        if (! $matchedTask) {
            return $this->error('Tugas untuk jobdesk tersebut tidak ditemukan', 404);
        }

        // Cek autentikasi & hak akses pengguna (opsional)
        $user = auth('sanctum')->user() ?? $request->user();
        $isCoordinator = false;
        $isPic = false;
        $canExecute = false;
        $canReview = false;

        if ($user) {
            $taskPolicy = app(TaskPolicy::class);
            $isCoordinator = $taskPolicy->manageTask($user, $matchedTask);
            $isPic = ((int) $user->id === (int) $matchedTask->pic_id)
                || $matchedTask->pics->contains('id', $user->id);
            $canExecute = $taskPolicy->executeTask($user, $matchedTask);
            $canReview = $isCoordinator;
        } else {
            $this->sanitizePublicTaskPayload($matchedTask);
        }

        return response()->json([
            'success' => true,
            'message' => 'Detail workspace job desk berhasil diambil',
            'data' => $matchedTask,
            'auth_user' => $user ? [
                'id' => $user->id,
                'name' => $user->name,
                'role' => $user->global_role,
                'global_role' => $user->global_role,
                'is_coordinator' => $isCoordinator,
                'is_pic' => $isPic,
                'can_execute' => $canExecute,
                'can_review' => $canReview,
            ] : null,
        ]);
    }
}
