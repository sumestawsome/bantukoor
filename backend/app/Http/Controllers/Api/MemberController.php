<?php

namespace App\Http\Controllers\Api;

use App\Models\DivisionMember;
use App\Models\EventMember;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class MemberController extends BaseController
{
    /**
     * Cek apakah user yang login berhak mengelola data anggota.
     */
    private function canManageMembers(User $actor): bool
    {
        return in_array($actor->global_role, ['super_admin', 'koordinator_divisi'], true);
    }

    /**
     * Normalisasi nomor WhatsApp: awalan 08 atau +628 menjadi 628...
     */
    private function normalizeWhatsapp(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', trim($raw));
        if ($digits === '' || $digits === null) {
            return null;
        }

        if (str_starts_with($digits, '08')) {
            return '628' . substr($digits, 2);
        }

        if (str_starts_with($digits, '8')) {
            return '62' . $digits;
        }

        return $digits;
    }

    /**
     * Infer role_in_division dari global_role jika tidak ditentukan eksplisit.
     */
    private function resolveDivisionRole(?string $explicitRole, string $globalRole): string
    {
        if (in_array($explicitRole, ['koordinator', 'sekretaris', 'anggota'], true)) {
            return $explicitRole;
        }

        return match ($globalRole) {
            'koordinator_divisi' => 'koordinator',
            'sekretaris_divisi' => 'sekretaris',
            default => 'anggota',
        };
    }

    /**
     * Tampilkan daftar seluruh anggota dengan filter & prioritas event_id.
     */
    public function index(Request $request): JsonResponse
    {
        $query = User::with([
            'ormawa',
            'division',
            'divisionMembers.division',
            'eventMembers.event',
        ]);

        $roleFilter = $request->filled('role')
            ? $request->role
            : ($request->filled('global_role') ? $request->global_role : null);

        if ($roleFilter) {
            $query->where('global_role', $roleFilter);
        }

        if ($request->filled('division_id')) {
            $divisionId = $request->division_id;
            $query->where(function ($q) use ($divisionId) {
                $q->where('division_id', $divisionId)
                    ->orWhereHas('divisionMembers', function ($sub) use ($divisionId) {
                        $sub->where('division_id', $divisionId);
                    });
            });
        }

        if ($request->filled('status')) {
            $statusParam = strtolower(trim((string) $request->status));
            if ($statusParam === 'aktif' || $statusParam === 'active') {
                $query->where('is_active', true);
            } elseif ($statusParam === 'nonaktif' || $statusParam === 'inactive') {
                $query->where('is_active', false);
            }
        } elseif ($request->has('is_active') && $request->is_active !== '') {
            $query->where('is_active', filter_var($request->is_active, FILTER_VALIDATE_BOOLEAN));
        }

        if ($request->has('active_only') && filter_var($request->active_only, FILTER_VALIDATE_BOOLEAN)) {
            $query->where('is_active', true);
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('whatsapp_number', 'like', "%{$search}%");
            });
        }

        $members = $query->orderBy('name', 'asc')->get();

        if ($request->filled('event_id')) {
            $targetEventId = (int) $request->event_id;

            $members = $members
                ->map(function (User $member) use ($targetEventId) {
                    $matchedEvent = $member->eventMembers->firstWhere('event_id', $targetEventId);
                    $member->setAttribute('is_event_member', $matchedEvent !== null);
                    $member->setAttribute('role_in_event', $matchedEvent?->role_in_event);
                    $member->setAttribute('sie_name', $matchedEvent?->sie_name);
                    return $member;
                })
                ->sortBy([
                    ['is_event_member', 'desc'],
                    ['name', 'asc'],
                ])
                ->values();
        }

        return $this->success($members, 'Daftar anggota berhasil diambil');
    }

    /**
     * Tambah anggota baru beserta penugasan divisi dan kepanitiaan acara.
     */
    public function store(Request $request): JsonResponse
    {
        $actor = $request->user();
        if (! $this->canManageMembers($actor)) {
            return $this->error('Anda tidak memiliki hak akses untuk menambah anggota.', 403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'email' => 'required|string|email|max:150|unique:users,email',
            'whatsapp_number' => 'nullable|string|max:30',
            'password' => 'nullable|string|min:6',
            'role' => 'nullable|in:super_admin,koordinator_divisi,sekretaris_divisi,koordinator_acara,anggota',
            'global_role' => 'nullable|in:super_admin,koordinator_divisi,sekretaris_divisi,koordinator_acara,anggota',
            'is_active' => 'nullable|boolean',
            'ormawa_id' => 'nullable|exists:ormawas,id',
            'division_id' => 'nullable|exists:divisions,id',
            'role_in_division' => 'nullable|in:koordinator,sekretaris,anggota',
            'events' => 'nullable|array',
            'events.*.event_id' => 'required|exists:events,id',
            'events.*.role_in_event' => 'required|in:ketua_panitia,wakil_ketua,sekretaris,bendahara,koor_sie,anggota_sie',
            'events.*.sie_name' => 'nullable|string|max:100',
        ]);

        $globalRole = $validated['role'] ?? $validated['global_role'] ?? 'anggota';
        $divisionId = array_key_exists('division_id', $validated)
            ? $validated['division_id']
            : $actor->division_id;
        $ormawaId = $validated['ormawa_id'] ?? $actor->ormawa_id;
        $plainPassword = ! empty($validated['password']) ? $validated['password'] : 'password123';
        $normalizedWa = $this->normalizeWhatsapp($validated['whatsapp_number'] ?? null);

        $member = DB::transaction(function () use (
            $validated,
            $actor,
            $globalRole,
            $divisionId,
            $ormawaId,
            $plainPassword,
            $normalizedWa
        ) {
            $created = User::create([
                'ormawa_id' => $ormawaId,
                'division_id' => $divisionId,
                'name' => trim($validated['name']),
                'email' => trim($validated['email']),
                'password' => Hash::make($plainPassword),
                'whatsapp_number' => $normalizedWa,
                'global_role' => $globalRole,
                'is_active' => array_key_exists('is_active', $validated)
                    ? (bool) $validated['is_active']
                    : true,
            ]);

            if ($divisionId) {
                DivisionMember::updateOrCreate(
                    ['division_id' => $divisionId, 'user_id' => $created->id],
                    [
                        'role_in_division' => $this->resolveDivisionRole(
                            $validated['role_in_division'] ?? null,
                            $globalRole
                        ),
                    ]
                );
            }

            if (! empty($validated['events'])) {
                foreach ($validated['events'] as $eventAssignment) {
                    EventMember::updateOrCreate(
                        [
                            'event_id' => $eventAssignment['event_id'],
                            'user_id' => $created->id,
                        ],
                        [
                            'role_in_event' => $eventAssignment['role_in_event'],
                            'sie_name' => $eventAssignment['sie_name'] ?? null,
                            'added_by' => $actor->id,
                        ]
                    );
                }
            }

            return $created;
        });

        return $this->success(
            $member->load(['ormawa', 'division', 'divisionMembers.division', 'eventMembers.event']),
            'Anggota baru berhasil ditambahkan',
            201
        );
    }

    /**
     * Detail profil lengkap anggota beserta divisi, kepanitiaan acara, dan daftar jobdesk.
     */
    public function show(string|int $id): JsonResponse
    {
        $member = User::with([
            'ormawa',
            'division',
            'divisionMembers.division',
            'eventMembers.event',
            'tasks' => function ($q) {
                $q->with(['event', 'division', 'pics', 'checklists'])
                    ->orderBy('deadline', 'asc');
            },
        ])->find($id);

        if (! $member) {
            return $this->error('Anggota tidak ditemukan.', 404);
        }

        return $this->success($member, 'Detail anggota berhasil diambil');
    }

    /**
     * Perbarui data profil, role global, kata sandi (jika diisi), divisi, & sinkronisasi event_members.
     */
    public function update(Request $request, string|int $id): JsonResponse
    {
        $actor = $request->user();
        if (! $this->canManageMembers($actor)) {
            return $this->error('Anda tidak memiliki hak akses untuk mengubah data anggota.', 403);
        }

        $member = User::find($id);
        if (! $member) {
            return $this->error('Anggota tidak ditemukan.', 404);
        }

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:150',
            'email' => [
                'sometimes',
                'required',
                'email',
                'max:150',
                Rule::unique('users', 'email')->ignore($member->id),
            ],
            'whatsapp_number' => 'nullable|string|max:30',
            'password' => 'nullable|string|min:6',
            'role' => 'nullable|in:super_admin,koordinator_divisi,sekretaris_divisi,koordinator_acara,anggota',
            'global_role' => 'nullable|in:super_admin,koordinator_divisi,sekretaris_divisi,koordinator_acara,anggota',
            'division_id' => 'nullable|exists:divisions,id',
            'is_active' => 'nullable|boolean',
            'role_in_division' => 'nullable|in:koordinator,sekretaris,anggota',
            'events' => 'nullable|array',
            'events.*.event_id' => 'required|exists:events,id',
            'events.*.role_in_event' => 'required|in:ketua_panitia,wakil_ketua,sekretaris,bendahara,koor_sie,anggota_sie',
            'events.*.sie_name' => 'nullable|string|max:100',
            'event_id' => 'nullable|exists:events,id',
            'role_in_event' => 'nullable|in:ketua_panitia,wakil_ketua,sekretaris,bendahara,koor_sie,anggota_sie',
            'sie_name' => 'nullable|string|max:100',
        ]);

        DB::transaction(function () use ($request, $validated, $member, $actor) {
            $updates = [];

            if (array_key_exists('name', $validated)) {
                $updates['name'] = trim($validated['name']);
            }
            if (array_key_exists('email', $validated)) {
                $updates['email'] = trim($validated['email']);
            }
            if (array_key_exists('whatsapp_number', $validated)) {
                $updates['whatsapp_number'] = $this->normalizeWhatsapp($validated['whatsapp_number']);
            }
            if (! empty($validated['password'])) {
                $updates['password'] = Hash::make($validated['password']);
            }

            $incomingRole = $validated['role'] ?? $validated['global_role'] ?? null;
            if ($incomingRole !== null) {
                $updates['global_role'] = $incomingRole;
            }

            if (array_key_exists('division_id', $validated)) {
                $updates['division_id'] = $validated['division_id'];
            }
            if (array_key_exists('is_active', $validated)) {
                $updates['is_active'] = (bool) $validated['is_active'];
            }

            if (! empty($updates)) {
                $member->update($updates);
            }

            $targetDivisionId = array_key_exists('division_id', $validated)
                ? $validated['division_id']
                : $member->division_id;

            if ($targetDivisionId && ($request->has('role_in_division') || $request->has('division_id') || $incomingRole !== null)) {
                DivisionMember::updateOrCreate(
                    ['division_id' => $targetDivisionId, 'user_id' => $member->id],
                    [
                        'role_in_division' => $this->resolveDivisionRole(
                            $validated['role_in_division'] ?? null,
                            $member->global_role
                        ),
                    ]
                );
            }

            if ($request->has('events')) {
                $incomingEvents = $validated['events'] ?? [];
                $keepEventIds = [];

                foreach ($incomingEvents as $eventAssignment) {
                    $evId = (int) $eventAssignment['event_id'];
                    $keepEventIds[] = $evId;

                    EventMember::updateOrCreate(
                        ['event_id' => $evId, 'user_id' => $member->id],
                        [
                            'role_in_event' => $eventAssignment['role_in_event'],
                            'sie_name' => $eventAssignment['sie_name'] ?? null,
                            'added_by' => $actor->id,
                        ]
                    );
                }

                EventMember::where('user_id', $member->id)
                    ->when(! empty($keepEventIds), fn ($q) => $q->whereNotIn('event_id', $keepEventIds))
                    ->delete();
            } elseif (! empty($validated['event_id']) && ! empty($validated['role_in_event'])) {
                EventMember::updateOrCreate(
                    ['event_id' => $validated['event_id'], 'user_id' => $member->id],
                    [
                        'role_in_event' => $validated['role_in_event'],
                        'sie_name' => $validated['sie_name'] ?? null,
                        'added_by' => $actor->id,
                    ]
                );
            }
        });

        return $this->success(
            $member->fresh(['ormawa', 'division', 'divisionMembers.division', 'eventMembers.event']),
            'Data anggota berhasil diperbarui'
        );
    }

    /**
     * Toggle status aktif/nonaktif akun anggota.
     */
    public function toggleActive(Request $request, string|int $id): JsonResponse
    {
        $actor = $request->user();
        if (! $this->canManageMembers($actor)) {
            return $this->error('Anda tidak memiliki hak akses untuk mengubah status aktif anggota.', 403);
        }

        $member = User::find($id);
        if (! $member) {
            return $this->error('Anggota tidak ditemukan.', 404);
        }

        if ($actor->id === $member->id && $member->is_active) {
            return $this->error('Anda tidak dapat menonaktifkan akun Anda sendiri yang sedang digunakan.', 422);
        }

        $member->is_active = ! $member->is_active;
        $member->save();

        $statusText = $member->is_active ? 'Aktif' : 'Nonaktif';

        return $this->success(
            $member->fresh(['ormawa', 'division', 'divisionMembers.division', 'eventMembers.event']),
            "Status akun {$member->name} berhasil diubah menjadi {$statusText}"
        );
    }

    /**
     * Hapus anggota dari sistem (menolak penghapusan akun sendiri).
     */
    public function destroy(Request $request, string|int $id): JsonResponse
    {
        $actor = $request->user();
        if (! $this->canManageMembers($actor)) {
            return $this->error('Anda tidak memiliki hak akses untuk menghapus anggota.', 403);
        }

        $member = User::find($id);
        if (! $member) {
            return $this->error('Anggota tidak ditemukan.', 404);
        }

        if ($actor->id === $member->id) {
            return $this->error('Anda tidak dapat menghapus akun Anda sendiri yang sedang digunakan.', 422);
        }

        $deletedName = $member->name;

        DB::transaction(function () use ($member) {
            $member->tokens()->delete();
            $member->delete();
        });

        return $this->success(null, "Anggota {$deletedName} berhasil dihapus");
    }
}
