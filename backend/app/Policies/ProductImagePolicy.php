<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ProductImagePolicy extends AdminPolicy
{
    public function viewAny(User $user): bool { return $user->isBackoffice(); }
    public function view(User $user, Model $record): bool { return $user->isBackoffice(); }
    public function delete(User $user, Model $record): bool { return $user->isAdmin(); }
}
