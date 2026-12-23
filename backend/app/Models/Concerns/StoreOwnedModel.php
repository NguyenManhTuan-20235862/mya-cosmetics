<?php
namespace App\Models\Concerns;

use App\Services\StoreOwnedWrites;

/** Covers individual Eloquent saves (including quiet saves) and bulk Eloquent builders. */
trait StoreOwnedModel
{
    public function storeWebContentFields(): array { return []; }

    public function save(array $options = [])
    {
        if (!$this->exists) {
            StoreOwnedWrites::assertLocal('create');
        } else {
            StoreOwnedWrites::assertFields(array_keys($this->getDirty()), $this->storeWebContentFields());
        }
        return parent::save($options);
    }

    public function delete()
    {
        StoreOwnedWrites::assertLocal('delete');
        return parent::delete();
    }

    public function newEloquentBuilder($query)
    {
        return new StoreOwnedBuilder($query);
    }
}
