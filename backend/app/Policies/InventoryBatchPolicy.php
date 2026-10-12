<?php
namespace App\Policies;
use App\Models\User;

class InventoryBatchPolicy extends CatalogPolicy
{
    public function create(User $user): bool { return $user->isBackoffice(); }
}
