<?php
namespace App\Http\Controllers;
use App\Services\{PublicCatalog,PublicContentCache,PublicOffers};
use Illuminate\Http\Request;
use App\Services\StoreIntegration\StoreClient;
use Illuminate\Validation\ValidationException;
class PublicCatalogController {
    private function cached(string $key,array $params,callable $read){if(StoreClient::enabled())return $read();return app(PublicContentCache::class)->remember('catalog',['endpoint'=>$key,'schema'=>2]+$params,$read);}
    public function storefront(PublicCatalog $s){return response()->json(['data'=>$this->cached('storefront',[],fn()=>$s->storefront())]);}
    public function navigation(PublicCatalog $s){return response()->json(['data'=>$this->cached('navigation',[],fn()=>$s->navigation())]);}
    public function categories(PublicCatalog $s){return response()->json(['data'=>$this->cached('categories',[],fn()=>$s->categories())]);}
    public function brands(PublicCatalog $s){return response()->json(['data'=>$this->cached('brands',[],fn()=>$s->brands())]);}
    public function detail(PublicCatalog $s,string $slug){return response()->json(['data'=>$this->cached('detail',['slug'=>$slug],fn()=>$s->detail($slug))]);}
    public function offers(Request $request, PublicOffers $offers)
    {
        $response = response()->json([
            'data' => $offers->available(),
            'meta' => [
                'requires_account' => true,
                'requires_verified_email' => (bool) config('shop.coupons_require_verified_email'),
            ],
        ]);
        // SecurityHeaders keeps API responses private unless explicitly marked public.
        $request->attributes->set('public_media', true);
        return $response->header('Cache-Control', 'public, max-age=30');
    }
    public function products(Request $request, PublicCatalog $catalog)
    {
        $filters = $request->validate([
            'q' => 'sometimes|string|max:120',
            'category' => 'sometimes|string|max:280',
            'brand' => ['sometimes', 'string', 'regex:/^\d+(,\d+){0,19}$/'],
            'min' => 'sometimes|integer|min:0|max:999999999999',
            'max' => 'sometimes|integer|min:0|max:999999999999',
            'sale' => 'sometimes|in:0,1',
            'stock' => 'sometimes|in:in,out',
            'sort' => 'sometimes|in:default,price-asc,price-desc',
            'page' => 'sometimes|integer|min:1|max:100000',
            'per_page' => 'sometimes|integer|min:1|max:48',
        ]);

        if (isset($filters['min'], $filters['max']) && (int) $filters['min'] > (int) $filters['max']) {
            throw ValidationException::withMessages([
                'min' => 'Giá tối thiểu không được lớn hơn giá tối đa.',
            ]);
        }

        $read = fn () => $catalog->products($filters);
        // Free-text searches are rarely repeated within the cache TTL; caching each one only lets
        // arbitrary queries fill Redis. Searches read the trigram-indexed tables directly.
        if (trim($filters['q'] ?? '') !== '') {
            return response()->json($read());
        }

        return response()->json($this->cached('products', $filters, $read));
    }
    public function hydrate(Request $r,PublicCatalog $s){$d=$r->validate(['ids'=>'present|array|max:100','ids.*'=>'required|uuid']);return response()->json(['data'=>$s->hydrate($d['ids'])]);}
}
