<?php

namespace App\Policies;

use App\Models\Division;
use App\Models\DivisionMember;
use App\Models\User;

class DivisionPolicy
{
    public function create(User $user): bool
    {
        return in_array(
            $user->global_role,
            ['super_admin', 'koordinator_divisi', 'sekretaris_divisi'],
            true
        );
    }

    public function update(User $user, Division $division): bool
    {
        if ($this->create($user)) {
            return true;
        }

        if ((int) $division->coordinator_id === (int) $user->id) {
            return true;
        }

        return DivisionMember::where('division_id', $division->id)
            ->where('user_id', $user->id)
            ->whereIn('role_in_division', ['koordinator', 'sekretaris', 'koordinator_divisi', 'sekretaris_divisi'])
            ->exists();
    }
}
