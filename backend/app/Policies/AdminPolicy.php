<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class AdminPolicy
{
    public function viewAny(User $user): bool { return $user->isAdmin(); }
    public function view(User $user, Model $record): bool { return $user->isAdmin(); }
    public function create(User $user): bool { return $user->isAdmin(); }
    public function update(User $user, Model $record): bool { return $user->isAdmin(); }
    public function delete(User $user, Model $record): bool { return false; }
    public function deleteAny(User $user): bool { return false; }
    public function restore(User $user, Model $record): bool { return false; }
    public function forceDelete(User $user, Model $record): bool { return false; }
    public function forceDeleteAny(User $user): bool { return false; }
    public function restoreAny(User $user): bool { return false; }
    public function reorder(User $user): bool { return false; }
    public function replicate(User $user, Model $record): bool { return false; }
}
