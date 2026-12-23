<?php

namespace App\Http\Controllers;

use App\Services\PublicCatalog;
use App\Services\WishlistService;
use App\Services\StoreIntegration\StoreClient;
use App\Services\StorefrontSession;
use Illuminate\Http\Request;

class WishlistController extends Controller
{
    public function __construct(
        private readonly StorefrontSession $session,
        private readonly PublicCatalog $catalog,
        private readonly WishlistService $wishlistService,
    ) {}

    public function wishlist(Request $r)
    {
        $u = $this->session->customer($r, true);
        $r->validate(['summary' => 'sometimes|boolean', 'page' => 'sometimes|integer|min:1|max:100000']);
        $ids = $u->wishlistProducts()->pluck('products.id')->all();
        if ($r->boolean('summary')) {
            return ['data' => ['ids' => $ids, 'products' => []]];
        }
        $p = $this->catalog->load($this->catalog->available()->whereIn('id', $ids), false)->orderBy('id')->paginate(12);

        // Keep saved IDs on tombstone/unmapped and surface them separately, not as fictional products.
        $unavailable=StoreClient::enabled() ? array_values(array_diff($ids,$this->catalog->available()->whereIn('id',$ids)->pluck('id')->all())) : [];
        return ['data' => ['ids' => $ids, ... (StoreClient::enabled()?['unavailable_ids'=>$unavailable]:[]), 'products' => $p->getCollection()->filter(fn ($p) => $p->variants->isNotEmpty())->map(fn ($p) => $this->catalog->product($p, false))->values()->all()],
            'meta' => ['page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total(), 'per_page' => 12]];
    }

    public function putWishlist(Request $r, string $id)
    {
        $this->wishlistService->add($this->session->customer($r, true), $id);

        return $this->wishlist($r);
    }

    public function deleteWishlist(Request $r, string $id)
    {
        $this->wishlistService->remove($this->session->customer($r, true), $id);

        return $this->wishlist($r);
    }
}
