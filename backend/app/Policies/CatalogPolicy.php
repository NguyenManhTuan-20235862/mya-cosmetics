<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class CatalogPolicy extends AdminPolicy
{
    public function create(User $user): bool { return !\App\Services\StoreOwnedWrites::enabled() && parent::create($user); }
    public function viewAny(User $user): bool { return $user->isBackoffice(); }
    public function view(User $user, Model $record): bool { return $user->isBackoffice(); }
}
