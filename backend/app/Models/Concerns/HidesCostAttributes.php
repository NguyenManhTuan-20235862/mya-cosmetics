<?php

namespace App\Models\Concerns;

trait HidesCostAttributes
{
    protected function getArrayableAttributes(): array
    {
        $attributes = parent::getArrayableAttributes();
        if (!(auth()->user()?->isAdmin() ?? false)) {
            unset($attributes['cost_price'], $attributes['import_price']);
        }
        return $attributes;
    }
}
