<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ProductImagePolicy extends AdminPolicy
{
    public function delete(User $user, Model $record): bool { return $user->isAdmin(); }
}
