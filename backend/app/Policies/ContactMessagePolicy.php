<?php

namespace App\Policies;

use App\Models\User;

class ContactMessagePolicy extends AdminPolicy
{
    public function create(User $user): bool { return false; }
}
