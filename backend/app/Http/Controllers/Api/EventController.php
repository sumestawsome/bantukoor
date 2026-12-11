<?php

namespace App\Http\Controllers\Api;

use App\Models\DesignSystem;
use App\Models\DesignSystemColor;
use App\Models\DesignSystemLink;
use App\Models\DivisionMember;
use App\Models\Event;
use App\Models\User;
use App\Policies\EventPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class EventController extends BaseController
{
    /**
     * Tampilkan seluruh daftar acara ormawa beserta progres kerja dan status grup WA.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Event::with([
            'coordinator:id,name,email,whatsapp_number,global_role,avatar_url',
            'secretary:id,name,email,whatsapp_number,global_role,avatar_url',
            'division:id,name,slug',
            'ormawa:id,name,short_name',
            'members:id,name,whatsapp_number,global_role,avatar_url',
            'designSystem.colors:id,design_system_id,hex_code,order_index',
            'designSystem.links:id,design_system_id,category,label,url,service_type',
        ])->withCount([
            'members',
            'tasks',
            'tasks as active_tasks_count' => fn ($q) => $q->where('is_archived', false),
            'tasks as approved_tasks_count' => fn ($q) => $q->where('is_archived', false)->where('status', 'approved'),
        ]);

        if ($request->filled('ormawa_id')) {
            $query->where('ormawa_id', $request->ormawa_id);
        }

        if ($request->filled('division_id')) {
            $query->where('division_id', $request->division_id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $s = trim((string) $request->search);
            $query->where(function ($q) use ($s) {
                $q->where('name', 'like', "%{$s}%")
                    ->orWhere('description', 'like', "%{$s}%")
                    ->orWhere('whatsapp_group_id', 'like', "%{$s}%");
            });
        }

        $events = $query->orderBy('event_date', 'asc')->get();

        // Hitung progress_percentage dari aggregate withCount (tanpa N+1 query per acara)
        foreach ($events as $event) {
            $total = (int) ($event->active_tasks_count ?? 0);
            $approved = (int) ($event->approved_tasks_count ?? 0);
            $pct = $total > 0 ? (int) round(($approved / $total) * 100) : 0;

            if ((int) $event->progress_percentage !== $pct) {
                Event::whereKey($event->id)->update(['progress_percentage' => $pct]);
                $event->progress_percentage = $pct;
            }
        }

        return $this->success($events, 'Daftar acara berhasil diambil');
    }

    /**
     * Tambah acara kepanitiaan baru beserta konfigurasi Design Kit & Grup WhatsApp.
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! app(EventPolicy::class)->create($user)) {
            return $this->error('Hanya super admin atau koordinator/sekretaris yang dapat membuat acara baru', 403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:200',
            'description' => 'nullable|string',
            'event_date' => 'required|date',
            'coordinator_id' => 'nullable|exists:users,id',
            'secretary_id' => 'nullable|exists:users,id',
            'member_ids' => 'nullable|array',
            'member_ids.*' => 'exists:users,id',
            'members' => 'nullable|array',
            'members.*.user_id' => 'required_with:members|exists:users,id',
            'members.*.role_in_event' => 'nullable|in:ketua_panitia,wakil_ketua,sekretaris,bendahara,koor_sie,anggota_sie',
            'members.*.sie_name' => 'nullable|string|max:100',
            'division_id' => 'nullable|exists:divisions,id',
            'ormawa_id' => 'nullable|exists:ormawas,id',
            'status' => 'nullable|in:persiapan,berlangsung,selesai,dibatalkan',
            'whatsapp_group_id' => 'nullable|string|max:100',
            'whatsapp_group_name' => 'nullable|string|max:150',
            'color_palette' => 'nullable|array',
            'color_palette.*' => 'nullable|string|max:20',
            'visual_direction' => 'nullable|string',
            'supergraphic_notes' => 'nullable|string',
            'drive_folder_url' => 'nullable|string|max:500',
            'canva_template_url' => 'nullable|string|max:500',
        ]);

        $ormawaId = $validated['ormawa_id'] ?? $user->ormawa_id;
        $divisionId = $validated['division_id'] ?? $user->division_id;
        $resolvedCoordinatorId = $validated['coordinator_id']
            ?? ($user->global_role === 'koordinator_acara' ? $user->id : null);

        $event = DB::transaction(function () use ($validated, $request, $user, $ormawaId, $divisionId, $resolvedCoordinatorId) {
            $createdEvent = Event::create([
                'ormawa_id' => $ormawaId,
                'division_id' => $divisionId,
                'name' => trim($validated['name']),
                'description' => $validated['description'] ?? null,
                'event_date' => $validated['event_date'],
                'coordinator_id' => $resolvedCoordinatorId,
                'secretary_id' => $validated['secretary_id'] ?? null,
                'status' => $validated['status'] ?? 'persiapan',
                'progress_percentage' => 0,
                'whatsapp_group_id' => ! empty($validated['whatsapp_group_id']) ? trim($validated['whatsapp_group_id']) : null,
                'whatsapp_group_name' => ! empty($validated['whatsapp_group_name']) ? trim($validated['whatsapp_group_name']) : null,
                'created_by' => $user->id,
            ]);

            // Sinkronkan Anggota Panitia beserta role_in_event & sie_name
            $this->syncEventCommitteeMembers(
                $createdEvent,
                $validated,
                $request,
                $resolvedCoordinatorId ? (int) $resolvedCoordinatorId : null,
                ! empty($validated['secretary_id']) ? (int) $validated['secretary_id'] : null,
                $user->id
            );

            // Sinkronkan Design Kit
            $this->syncEventDesignKit($createdEvent, $validated);

            return $createdEvent;
        });

        $loaded = $event->fresh([
            'coordinator',
            'secretary',
            'division',
            'ormawa',
            'members',
            'designSystem.colors',
            'designSystem.links',
        ]);

        return $this->success($loaded, 'Acara dan Design Kit berhasil ditambahkan', 201);
    }

    /**
     * Detail acara lengkap dengan design kit, daftar panitia, dan daftar tugas.
     */
    public function show(string|int $id): JsonResponse
    {
        $event = Event::with([
            'ormawa',
            'division',
            'coordinator',
            'secretary',
            'creator',
            'members',
            'designSystem.colors',
            'designSystem.links',
            'tasks.pics',
            'tasks.checklists',
        ])->find($id);

        if (! $event) {
            return $this->error('Acara tidak ditemukan', 404);
        }

        // Hitung progres langsung dari relasi tasks yang sudah di-load (hindari extra COUNT/UPDATE query saat GET)
        $activeTasks = $event->tasks->where('is_archived', false);
        $totalActive = $activeTasks->count();
        $approvedActive = $activeTasks->where('status', 'approved')->count();
        $event->progress_percentage = $totalActive > 0 ? (int) round(($approvedActive / $totalActive) * 100) : 0;

        return $this->success($event, 'Detail acara berhasil diambil');
    }

    /**
     * Perbarui acara dan konfigurasi Design Kit.
     */
    public function update(Request $request, string|int $id): JsonResponse
    {
        $user = $request->user();
        $event = Event::find($id);
        if (! $event) {
            return $this->error('Acara tidak ditemukan', 404);
        }

        if (! app(EventPolicy::class)->update($user, $event)) {
            return $this->error('Anda tidak memiliki hak akses untuk mengubah acara ini', 403);
        }

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:200',
            'description' => 'nullable|string',
            'event_date' => 'sometimes|required|date',
            'coordinator_id' => 'nullable|exists:users,id',
            'secretary_id' => 'nullable|exists:users,id',
            'member_ids' => 'nullable|array',
            'member_ids.*' => 'exists:users,id',
            'members' => 'nullable|array',
            'members.*.user_id' => 'required_with:members|exists:users,id',
            'members.*.role_in_event' => 'nullable|in:ketua_panitia,wakil_ketua,sekretaris,bendahara,koor_sie,anggota_sie',
            'members.*.sie_name' => 'nullable|string|max:100',
            'division_id' => 'nullable|exists:divisions,id',
            'status' => 'nullable|in:persiapan,berlangsung,selesai,dibatalkan',
            'whatsapp_group_id' => 'nullable|string|max:100',
            'whatsapp_group_name' => 'nullable|string|max:150',
            'color_palette' => 'nullable|array',
            'color_palette.*' => 'nullable|string|max:20',
            'visual_direction' => 'nullable|string',
            'supergraphic_notes' => 'nullable|string',
            'drive_folder_url' => 'nullable|string|max:500',
            'canva_template_url' => 'nullable|string|max:500',
        ]);

        DB::transaction(function () use ($event, $validated, $request, $user) {
            $updates = [];
            foreach (['name', 'description', 'event_date', 'coordinator_id', 'secretary_id', 'division_id', 'status', 'whatsapp_group_name'] as $field) {
                if (array_key_exists($field, $validated)) {
                    $updates[$field] = $validated[$field];
                }
            }

            if (array_key_exists('whatsapp_group_id', $validated)) {
                $updates['whatsapp_group_id'] = ! empty($validated['whatsapp_group_id'])
                    ? trim($validated['whatsapp_group_id'])
                    : null;
            }

            $event->update($updates);

            $coordId = $event->coordinator_id ? (int) $event->coordinator_id : null;
            $secId = $event->secretary_id ? (int) $event->secretary_id : null;
            $this->syncEventCommitteeMembers($event, $validated, $request, $coordId, $secId, $user->id);

            // Sinkronkan Design Kit jika ada field design kit yang dikirim
            $this->syncEventDesignKit($event, $validated);

            $event->recalculateProgress();
        });

        $loaded = $event->fresh([
            'coordinator',
            'secretary',
            'division',
            'ormawa',
            'members',
            'designSystem.colors',
            'designSystem.links',
        ]);

        return $this->success($loaded, 'Data acara dan Design Kit berhasil diperbarui');
    }

    /**
     * Hapus acara kepanitiaan.
     */
    public function destroy(Request $request, string|int $id): JsonResponse
    {
        $user = $request->user();
        $event = Event::find($id);
        if (! $event) {
            return $this->error('Acara tidak ditemukan', 404);
        }

        if (! app(EventPolicy::class)->delete($user, $event)) {
            return $this->error('Hanya super admin atau koordinator berwenang yang dapat menghapus acara ini', 403);
        }

        $activeTasks = $event->tasks()->where('is_archived', false)->count();
        if ($activeTasks > 0) {
            return $this->error("Tidak dapat menghapus acara yang masih memiliki {$activeTasks} tugas aktif. Silakan arsipkan atau pindahkan tugas terlebih dahulu.", 422);
        }

        DB::transaction(function () use ($event) {
            if ($event->designSystem) {
                $event->designSystem->colors()->delete();
                $event->designSystem->links()->delete();
                $event->designSystem->delete();
            }
            $event->delete();
        });

        return $this->success(null, 'Acara berhasil dihapus');
    }

    /**
     * Helper untuk sinkronisasi pivot anggota kepanitiaan beserta role_in_event dan sie_name.
     */
    private function syncEventCommitteeMembers(
        Event $event,
        array $validated,
        Request $request,
        ?int $coordId,
        ?int $secId,
        int $actorId
    ): void {
        $hasStructuredMembers = array_key_exists('members', $validated) || $request->has('members');
        $hasMemberIds = array_key_exists('member_ids', $validated) || $request->has('member_ids');
        $hasCoreLeaderUpdate = array_key_exists('coordinator_id', $validated) || array_key_exists('secretary_id', $validated);

        if (! $hasStructuredMembers && ! $hasMemberIds && ! $hasCoreLeaderUpdate) {
            return;
        }

        $existingPivotMap = $event->members()
            ->get()
            ->keyBy('id')
            ->map(fn ($member) => [
                'role_in_event' => $member->pivot?->role_in_event ?? 'anggota_sie',
                'sie_name' => $member->pivot?->sie_name,
            ])
            ->all();

        $syncData = [];

        if ($hasStructuredMembers) {
            $rawMembers = $validated['members'] ?? $request->input('members', []);
            foreach ($rawMembers as $item) {
                if (! is_array($item) || empty($item['user_id'])) {
                    continue;
                }
                $uid = (int) $item['user_id'];
                $role = $item['role_in_event'] ?? ($existingPivotMap[$uid]['role_in_event'] ?? 'anggota_sie');
                $sie = isset($item['sie_name']) ? (trim((string) $item['sie_name']) ?: null) : null;

                $syncData[$uid] = [
                    'role_in_event' => $role,
                    'sie_name' => in_array($role, ['koor_sie', 'anggota_sie'], true) ? $sie : null,
                    'added_by' => $actorId,
                ];
            }
        } elseif ($hasMemberIds) {
            $rawMemberIds = $validated['member_ids'] ?? $request->input('member_ids', []);
            foreach ($rawMemberIds as $rawId) {
                $uid = (int) $rawId;
                if ($uid <= 0) {
                    continue;
                }
                $syncData[$uid] = [
                    'role_in_event' => $existingPivotMap[$uid]['role_in_event'] ?? 'anggota_sie',
                    'sie_name' => $existingPivotMap[$uid]['sie_name'] ?? null,
                    'added_by' => $actorId,
                ];
            }
        } else {
            foreach ($existingPivotMap as $uid => $pivotData) {
                $syncData[(int) $uid] = [
                    'role_in_event' => $pivotData['role_in_event'],
                    'sie_name' => $pivotData['sie_name'],
                    'added_by' => $actorId,
                ];
            }
        }

        if ($coordId) {
            $syncData[$coordId] = [
                'role_in_event' => 'ketua_panitia',
                'sie_name' => null,
                'added_by' => $actorId,
            ];
        }

        if ($secId) {
            $syncData[$secId] = [
                'role_in_event' => 'sekretaris',
                'sie_name' => null,
                'added_by' => $actorId,
            ];
        }

        if (! empty($syncData) || $hasStructuredMembers || $hasMemberIds) {
            $event->members()->sync($syncData);
        }
    }

    /**
     * Helper untuk sinkronisasi relasi DesignSystem, DesignSystemColors, dan DesignSystemLinks.
     */
    private function syncEventDesignKit(Event $event, array $data): void
    {
        $visualDirection = $data['visual_direction'] ?? null;
        $supergraphic = $data['supergraphic_notes'] ?? null;
        $colors = $data['color_palette'] ?? null;
        $driveUrl = $data['drive_folder_url'] ?? null;
        $canvaUrl = $data['canva_template_url'] ?? null;

        // Ambil atau buat DesignSystem
        $ds = $event->designSystem ?: $event->designSystem()->create([
            'visual_direction' => $visualDirection,
            'supergraphic_notes' => $supergraphic,
        ]);

        if (array_key_exists('visual_direction', $data) || array_key_exists('supergraphic_notes', $data)) {
            $ds->update([
                'visual_direction' => $visualDirection ?? $ds->visual_direction,
                'supergraphic_notes' => $supergraphic ?? $ds->supergraphic_notes,
            ]);
        }

        // Sinkronisasi Warna
        if (is_array($colors)) {
            $ds->colors()->delete();
            $order = 0;
            foreach ($colors as $hex) {
                $cleanHex = trim((string) $hex);
                if ($cleanHex !== '') {
                    if (! str_starts_with($cleanHex, '#')) {
                        $cleanHex = '#'.$cleanHex;
                    }
                    DesignSystemColor::create([
                        'design_system_id' => $ds->id,
                        'hex_code' => $cleanHex,
                        'order_index' => $order++,
                    ]);
                }
            }
        }

        // Sinkronisasi Link Google Drive
        if (array_key_exists('drive_folder_url', $data)) {
            $ds->links()->where('category', 'drive_asset')->delete();
            if (! empty($driveUrl)) {
                DesignSystemLink::create([
                    'design_system_id' => $ds->id,
                    'category' => 'drive_asset',
                    'label' => 'Master Google Drive Acara',
                    'url' => trim($driveUrl),
                    'service_type' => 'google_drive',
                ]);
            }
        }

        // Sinkronisasi Link Canva
        if (array_key_exists('canva_template_url', $data)) {
            $ds->links()->where('service_type', 'canva')->delete();
            if (! empty($canvaUrl)) {
                DesignSystemLink::create([
                    'design_system_id' => $ds->id,
                    'category' => 'design_reference',
                    'label' => 'Template Canva Acara',
                    'url' => trim($canvaUrl),
                    'service_type' => 'canva',
                ]);
            }
        }
    }

    /**
     * Tambah akun anggota baru secara cepat (Oprec / Lintas Divisi) langsung dari modal kepanitiaan.
     */
    public function quickMember(Request $request): JsonResponse
    {
        $actor = $request->user();
        if (! app(EventPolicy::class)->quickMember($actor)) {
            return $this->error('Hanya super admin atau koordinator/sekretaris yang dapat mendaftarkan anggota baru.', 403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'whatsapp_number' => 'required|string|max:30',
            'nickname' => 'nullable|string|max:50',
            'division_label' => 'nullable|string|max:100',
            'origin' => 'nullable|string|max:100',
            'email' => 'nullable|string|email|max:150|unique:users,email',
            'password' => 'nullable|string|min:6',
        ]);

        // Normalisasi nomor WhatsApp
        $rawDigits = preg_replace('/\D+/', '', trim($validated['whatsapp_number']));
        if (str_starts_with($rawDigits, '08')) {
            $normalizedWa = '628'.substr($rawDigits, 2);
        } elseif (str_starts_with($rawDigits, '8')) {
            $normalizedWa = '62'.$rawDigits;
        } else {
            $normalizedWa = $rawDigits;
        }

        // Cek jika nomor WhatsApp sudah pernah didaftarkan
        $existing = User::where('whatsapp_number', $normalizedWa)->first();
        if ($existing) {
            return $this->success(
                $existing->load(['division', 'ormawa']),
                "Anggota dengan nomor {$normalizedWa} sudah terdaftar ({$existing->name}) dan otomatis dimasukkan ke panitia."
            );
        }

        // Generate email unik jika tidak diisi
        $nameSlug = Str::slug($validated['name']) ?: 'panitia';
        $email = $validated['email'] ?? null;
        if (empty($email)) {
            do {
                $email = $nameSlug.'.'.Str::lower(Str::random(5)).'@bantukoor.local';
            } while (User::where('email', $email)->exists());
        }

        $password = ! empty($validated['password']) ? $validated['password'] : 'BantuKoor2026!';
        $ormawaId = $actor->ormawa_id;
        $divisionId = $actor->division_id;

        $newMember = DB::transaction(function () use ($validated, $actor, $ormawaId, $divisionId, $email, $password, $normalizedWa) {
            $user = User::create([
                'ormawa_id' => $ormawaId,
                'division_id' => $divisionId,
                'name' => trim($validated['name']),
                'email' => $email,
                'password' => Hash::make($password),
                'whatsapp_number' => $normalizedWa,
                'global_role' => 'anggota',
                'is_active' => true,
            ]);

            if ($divisionId) {
                DivisionMember::firstOrCreate(
                    ['division_id' => $divisionId, 'user_id' => $user->id],
                    ['role_in_division' => 'anggota']
                );
            }

            return $user;
        });

        return $this->success(
            $newMember->fresh(['division', 'ormawa']),
            "Anggota panitia {$newMember->name} berhasil ditambahkan.",
            201
        );
    }
}
