<?php

namespace App\Policies;

use App\Models\Division;
use App\Models\DivisionMember;
use App\Models\Event;
use App\Models\Task;
use App\Models\User;

class TaskPolicy
{
    private const GLOBAL_MANAGERS = [
        'super_admin',
        'koordinator_divisi',
        'sekretaris_divisi',
    ];

    private const DIVISION_MANAGER_ROLES = [
        'koordinator',
        'sekretaris',
        'koordinator_divisi',
        'sekretaris_divisi',
    ];

    public function __construct(
        protected EventPolicy $eventPolicy
    ) {}

    /**
     * Hak Manajemen Penuh Tugas (create, bulkStore, update, destroy, review, toggleArchive).
     */
    public function manageTask(
        User $user,
        ?Task $task = null,
        ?int $eventId = null,
        ?int $divisionId = null,
        ?string $taskType = null
    ): bool {
        if (in_array($user->global_role, self::GLOBAL_MANAGERS, true)) {
            return true;
        }

        if ($task !== null) {
            if ((int) $task->coordinator_id === (int) $user->id) {
                return true;
            }

            if ($task->event_id) {
                $event = $task->relationLoaded('event') ? $task->event : Event::find($task->event_id);
                if ($event && $this->canManageEventScope($user, $event)) {
                    return true;
                }
            }

            if ($task->division_id && $task->type !== 'acara') {
                return $this->canManageDivisionScope($user, (int) $task->division_id);
            }

            return false;
        }

        // Pembuatan tugas baru (tanpa model Task)
        if ($eventId) {
            $event = Event::find($eventId);
            if ($event) {
                return $this->canManageEventScope($user, $event);
            }
        }

        if ($user->global_role === 'koordinator_acara') {
            return $taskType !== 'divisi';
        }

        if ($divisionId) {
            return $this->canManageDivisionScope($user, $divisionId);
        }

        return false;
    }

    /**
     * Hak Eksekusi / Setor Tugas (updateStatus lapangan, submitResult, upload/hapus karya, checklist).
     */
    public function executeTask(User $user, Task $task): bool
    {
        if ($this->manageTask($user, $task)) {
            return true;
        }

        if ((int) $task->pic_id === (int) $user->id) {
            return true;
        }

        if ($task->relationLoaded('pics')) {
            return $task->pics->contains('id', $user->id);
        }

        return $task->taskPics()->where('user_id', $user->id)->exists();
    }

    public function create(User $user): bool
    {
        return $this->manageTask($user);
    }

    public function update(User $user, Task $task): bool
    {
        return $this->manageTask($user, $task);
    }

    public function delete(User $user, Task $task): bool
    {
        return $this->manageTask($user, $task);
    }

    public function review(User $user, Task $task): bool
    {
        return $this->manageTask($user, $task);
    }

    public function toggleArchive(User $user, Task $task): bool
    {
        return $this->manageTask($user, $task);
    }

    public function execute(User $user, Task $task): bool
    {
        return $this->executeTask($user, $task);
    }

    private function canManageEventScope(User $user, Event $event): bool
    {
        if ($this->eventPolicy->isEventLeaderOrCommitteeManager($user, $event)) {
            return true;
        }

        return $user->global_role === 'koordinator_acara'
            && empty($event->coordinator_id)
            && ((int) $event->ormawa_id === (int) $user->ormawa_id || empty($user->ormawa_id));
    }

    private function canManageDivisionScope(User $user, int $divisionId): bool
    {
        $division = Division::find($divisionId);
        if ($division && (int) $division->coordinator_id === (int) $user->id) {
            return true;
        }

        return DivisionMember::where('division_id', $divisionId)
            ->where('user_id', $user->id)
            ->whereIn('role_in_division', self::DIVISION_MANAGER_ROLES)
            ->exists();
    }
}
