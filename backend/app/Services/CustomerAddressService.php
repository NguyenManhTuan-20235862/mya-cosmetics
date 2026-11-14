<?php

namespace App\Services;

use App\Models\Address;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerAddressService
{
    public function save(User $u, array $v, ?string $id): Address
    {
        return DB::transaction(function () use ($u, $v, $id) {
            User::whereKey($u->id)->lockForUpdate()->firstOrFail();
            $a = $id ? $u->addresses()->findOrFail($id) : new Address;
            if (! $id && $u->addresses()->count() >= 20) {
                throw ValidationException::withMessages(['addresses' => 'Tối đa 20 địa chỉ.']);
            }
            $default = $v['isDefault'] || $a->is_default || ! $u->addresses()->where('is_default', true)->exists();
            if ($default) {
                $u->addresses()->where('is_default', true)
                    ->when($id, fn ($query) => $query->whereKeyNot($id))
                    ->update(['is_default' => false]);
            }
            $a->fill(collect($v)->except(['receiver_phone', 'isDefault'])->all() + ['user_id' => $u->id, 'phone' => $v['receiver_phone'], 'is_default' => $default])->save();

            return $a;
        }, 3);
    }

    public function makeDefault(User $u, string $id): void
    {
        DB::transaction(function () use ($u, $id) {
            User::whereKey($u->id)->lockForUpdate()->firstOrFail();
            $a = $u->addresses()->findOrFail($id);
            $u->addresses()->where('is_default', true)->whereKeyNot($id)->update(['is_default' => false]);
            $a->update(['is_default' => true]);
        }, 3);
    }

    public function delete(User $u, string $id): void
    {
        DB::transaction(function () use ($u, $id) {
            User::whereKey($u->id)->lockForUpdate()->firstOrFail();
            $a = $u->addresses()->findOrFail($id);
            $default = $a->is_default;
            $a->delete();
            if ($default) {
                $u->addresses()->orderBy('id')->first()?->update(['is_default' => true]);
            }
        }, 3);
    }
}
