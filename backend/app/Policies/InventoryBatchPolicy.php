<?php
namespace App\Policies;
use App\Models\User;

class InventoryBatchPolicy extends CatalogPolicy
{
    public function update(User $user, \Illuminate\Database\Eloquent\Model $record): bool { return !\App\Services\StoreOwnedWrites::enabled() && parent::update($user, $record); }
    public function create(User $user): bool { return !\App\Services\StoreOwnedWrites::enabled() && $user->isBackoffice(); }
}
