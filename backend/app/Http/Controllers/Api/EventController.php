<?php

namespace App\Http\Controllers\Api;

use App\Models\DesignSystem;
use App\Models\DesignSystemColor;
use App\Models\DesignSystemLink;
use App\Models\DivisionMember;
use App\Models\Event;
use App\Models\User;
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
            'coordinator',
            'secretary',
            'division',
            'ormawa',
            'members',
            'designSystem.colors',
            'designSystem.links',
        ])->withCount(['members', 'tasks']);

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

        // Pastikan progress_percentage terhitung dinamis
        foreach ($events as $event) {
            $event->recalculateProgress();
        }

        return $this->success($events, 'Daftar acara berhasil diambil');
    }

    /**
     * Tambah acara kepanitiaan baru beserta konfigurasi Design Kit & Grup WhatsApp.
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! in_array($user->global_role, ['super_admin', 'koordinator_divisi', 'sekretaris_divisi'], true)) {
            return $this->error('Hanya super admin atau pengurus divisi yang dapat membuat acara baru', 403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:200',
            'description' => 'nullable|string',
            'event_date' => 'required|date',
            'coordinator_id' => 'nullable|exists:users,id',
            'secretary_id' => 'nullable|exists:users,id',
            'member_ids' => 'nullable|array',
            'member_ids.*' => 'exists:users,id',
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

        $event = DB::transaction(function () use ($validated, $user, $ormawaId, $divisionId) {
            $createdEvent = Event::create([
                'ormawa_id' => $ormawaId,
                'division_id' => $divisionId,
                'name' => trim($validated['name']),
                'description' => $validated['description'] ?? null,
                'event_date' => $validated['event_date'],
                'coordinator_id' => $validated['coordinator_id'] ?? null,
                'secretary_id' => $validated['secretary_id'] ?? null,
                'status' => $validated['status'] ?? 'persiapan',
                'progress_percentage' => 0,
                'whatsapp_group_id' => ! empty($validated['whatsapp_group_id']) ? trim($validated['whatsapp_group_id']) : null,
                'whatsapp_group_name' => ! empty($validated['whatsapp_group_name']) ? trim($validated['whatsapp_group_name']) : null,
                'created_by' => $user->id,
            ]);

            // Sinkronkan Anggota Panitia
            $memberIds = collect($validated['member_ids'] ?? [])->map(fn ($id) => (int) $id)->filter();
            if (! empty($validated['coordinator_id'])) {
                $memberIds->push((int) $validated['coordinator_id']);
            }
            if (! empty($validated['secretary_id'])) {
                $memberIds->push((int) $validated['secretary_id']);
            }
            if ($memberIds->isNotEmpty()) {
                $createdEvent->members()->sync($memberIds->unique()->values()->all());
            }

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

        $event->recalculateProgress();

        return $this->success($event, 'Detail acara berhasil diambil');
    }

    /**
     * Perbarui acara dan konfigurasi Design Kit.
     */
    public function update(Request $request, string|int $id): JsonResponse
    {
        $user = $request->user();
        if (! in_array($user->global_role, ['super_admin', 'koordinator_divisi', 'sekretaris_divisi'], true)) {
            return $this->error('Hanya super admin atau pengurus divisi yang dapat mengubah data acara', 403);
        }

        $event = Event::find($id);
        if (! $event) {
            return $this->error('Acara tidak ditemukan', 404);
        }

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:200',
            'description' => 'nullable|string',
            'event_date' => 'sometimes|required|date',
            'coordinator_id' => 'nullable|exists:users,id',
            'secretary_id' => 'nullable|exists:users,id',
            'member_ids' => 'nullable|array',
            'member_ids.*' => 'exists:users,id',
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

        DB::transaction(function () use ($event, $validated, $request) {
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

            // Sinkronkan Anggota Panitia jika dikirim
            if (array_key_exists('member_ids', $validated) || $request->has('member_ids')) {
                $rawMemberIds = $validated['member_ids'] ?? $request->input('member_ids', []);
                $memberIds = collect($rawMemberIds)->map(fn ($id) => (int) $id)->filter();
                $coordId = $validated['coordinator_id'] ?? $event->coordinator_id;
                $secId = $validated['secretary_id'] ?? $event->secretary_id;
                if ($coordId) {
                    $memberIds->push((int) $coordId);
                }
                if ($secId) {
                    $memberIds->push((int) $secId);
                }
                $event->members()->sync(array_values(array_unique($memberIds->all())));
            }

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
        if (! in_array($user->global_role, ['super_admin', 'koordinator_divisi'], true)) {
            return $this->error('Hanya super admin atau koordinator divisi yang dapat menghapus acara', 403);
        }

        $event = Event::find($id);
        if (! $event) {
            return $this->error('Acara tidak ditemukan', 404);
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
        if (! in_array($actor->global_role, ['super_admin', 'koordinator_divisi', 'sekretaris_divisi'], true)) {
            return $this->error('Hanya super admin atau pengurus divisi yang dapat mendaftarkan anggota baru.', 403);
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
