<?php

namespace App\Policies;

use App\Models\Event;
use App\Models\EventMember;
use App\Models\User;

class EventPolicy
{
    private const GLOBAL_MANAGERS = [
        'super_admin',
        'koordinator_divisi',
        'sekretaris_divisi',
    ];

    private const EVENT_MANAGER_ROLES = [
        'ketua_panitia',
        'wakil_ketua',
        'sekretaris',
        'koor_sie',
    ];

    /**
     * Cek apakah user berhak membuat acara baru.
     */
    public function create(User $user): bool
    {
        return in_array(
            $user->global_role,
            ['super_admin', 'koordinator_divisi', 'sekretaris_divisi', 'koordinator_acara'],
            true
        );
    }

    /**
     * Cek apakah user berhak mengubah atau mengelola anggota acara tertentu.
     */
    public function update(User $user, Event $event): bool
    {
        if (in_array($user->global_role, self::GLOBAL_MANAGERS, true)) {
            return true;
        }

        if ($this->isEventLeaderOrCommitteeManager($user, $event)) {
            return true;
        }

        return $user->global_role === 'koordinator_acara'
            && empty($event->coordinator_id)
            && ((int) $event->ormawa_id === (int) $user->ormawa_id || empty($user->ormawa_id));
    }

    /**
     * Cek apakah user berhak menghapus acara tertentu.
     */
    public function delete(User $user, Event $event): bool
    {
        if (in_array($user->global_role, ['super_admin', 'koordinator_divisi'], true)) {
            return true;
        }

        if ($user->global_role === 'koordinator_acara') {
            return (int) $event->coordinator_id === (int) $user->id
                || (int) $event->created_by === (int) $user->id;
        }

        return false;
    }

    /**
     * Cek apakah user berhak mendaftarkan anggota cepat dari modal kepanitiaan.
     */
    public function quickMember(User $user): bool
    {
        return $this->create($user);
    }

    /**
     * Cek apakah user adalah koordinator, sekretaris, pembuat acara, atau pengurus inti panitia acara.
     */
    public function isEventLeaderOrCommitteeManager(User $user, Event $event): bool
    {
        if (
            (int) $event->coordinator_id === (int) $user->id
            || (int) $event->secretary_id === (int) $user->id
            || (int) $event->created_by === (int) $user->id
        ) {
            return true;
        }

        $membership = EventMember::where('event_id', $event->id)
            ->where('user_id', $user->id)
            ->first();

        if (! $membership) {
            return false;
        }

        if (in_array($membership->role_in_event, self::EVENT_MANAGER_ROLES, true)) {
            return true;
        }

        $sieName = strtolower((string) ($membership->sie_name ?? ''));

        return str_contains($sieName, 'koor') || str_contains($sieName, 'sekretaris');
    }
}
