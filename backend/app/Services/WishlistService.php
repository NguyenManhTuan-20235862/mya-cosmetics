<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WishlistService
{
    public function __construct(private readonly PublicCatalog $catalog) {}

    public function add(User $u, string $id): void
    {
        DB::transaction(function () use ($u, $id) {
            User::whereKey($u->id)->lockForUpdate()->firstOrFail();
            $this->catalog->available()->whereKey($id)->firstOrFail();
            if (! $u->wishlistProducts()->where('products.id', $id)->exists() && $u->wishlistProducts()->count() >= 200) {
                throw ValidationException::withMessages(['wishlist' => 'Tối đa 200 sản phẩm yêu thích.']);
            }
            $u->wishlistProducts()->syncWithoutDetaching([$id]);
        }, 3);
    }

    public function remove(User $u, string $id): void
    {
        $u->wishlistProducts()->detach($id);
    }
}
