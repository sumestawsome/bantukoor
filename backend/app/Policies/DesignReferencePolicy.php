<?php

namespace App\Policies;

use App\Models\DesignReference;
use App\Models\User;

class DesignReferencePolicy
{
    public function manage(User $user, ?DesignReference $reference = null): bool
    {
        return in_array(
            $user->global_role,
            ['super_admin', 'koordinator_divisi', 'sekretaris_divisi', 'koordinator_acara'],
            true
        );
    }
}
