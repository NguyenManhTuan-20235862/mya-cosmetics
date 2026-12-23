<?php
namespace App\Models\Concerns;

use App\Services\StoreOwnedWrites;
use Illuminate\Database\Eloquent\Builder;

class StoreOwnedBuilder extends Builder
{
    public function update(array $values)
    {
        StoreOwnedWrites::assertFields(array_keys($values), $this->getModel()->storeWebContentFields());
        return parent::update($values);
    }

    public function delete()
    {
        StoreOwnedWrites::assertLocal('delete');
        return parent::delete();
    }

    public function forceDelete()
    {
        StoreOwnedWrites::assertLocal('delete');
        return parent::forceDelete();
    }

    public function upsert(array $values, $uniqueBy, $update = null)
    {
        StoreOwnedWrites::assertLocal('upsert');
        return parent::upsert($values, $uniqueBy, $update);
    }

    public function increment($column, $amount = 1, array $extra = [])
    {
        StoreOwnedWrites::assertLocal('increment');
        return parent::increment($column, $amount, $extra);
    }

    public function decrement($column, $amount = 1, array $extra = [])
    {
        StoreOwnedWrites::assertLocal('decrement');
        return parent::decrement($column, $amount, $extra);
    }

    public function __call($method, $parameters)
    {
        if (in_array(strtolower($method), ['insert', 'insertgetid', 'insertorignore', 'insertusing', 'insertorignoreusing', 'updateorinsert', 'truncate', 'incrementeach', 'decrementeach', 'replace'], true)) {
            StoreOwnedWrites::assertLocal('bulk write');
        }
        return parent::__call($method, $parameters);
    }
}
