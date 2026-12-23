<?php
namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class OrderPolicy extends AdminPolicy
{
    public function viewAny(User $user): bool { return $user->isBackoffice(); }
    public function view(User $user, Model $record): bool { return $user->isBackoffice(); }
    public function create(User $user): bool { return !\App\Services\StoreOwnedWrites::enabled() && $user->isBackoffice(); }
    public function update(User $user, Model $record): bool { return false; }
}
