<?php

namespace App\Policies;

use App\Models\User;

class ContactMessagePolicy extends AdminPolicy
{
    public function viewAny(User $user): bool { return $user->isBackoffice(); }
    public function view(User $user, \Illuminate\Database\Eloquent\Model $record): bool { return $user->isAdmin() || ($user->isStaff() && $record->assigned_to === $user->id); }
    public function update(User $user, \Illuminate\Database\Eloquent\Model $record): bool { return $this->view($user, $record); }
    public function create(User $user): bool { return false; }
}
