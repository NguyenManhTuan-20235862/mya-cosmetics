<?php
namespace App\Http\Controllers;
use App\Services\{PublicCatalog,PublicContentCache,PublicOffers};
use Illuminate\Http\Request;
use App\Services\StoreIntegration\StoreClient;
use Illuminate\Validation\ValidationException;
class PublicCatalogController {
    private function cached(string $key,array $params,callable $read){if(StoreClient::enabled())return $read();return app(PublicContentCache::class)->remember('catalog',['endpoint'=>$key,'schema'=>4]+$params,$read);}
    public function storefront(PublicCatalog $s){return response()->json(['data'=>$this->cached('storefront',[],fn()=>$s->storefront())]);}
    public function navigation(PublicCatalog $s){return response()->json(['data'=>$this->navigationData($s)]);}
    private function navigationData(PublicCatalog $catalog): array
    {
        return $this->cached('navigation', [], fn () => $catalog->navigation());
    }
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
            // Five 80-character tags, allowing CSV quotes and doubled quote characters.
            'skin' => ['sometimes', 'required', 'string', 'max:820', 'regex:/^[^\x00]+$/u'],
            'min' => 'sometimes|integer|min:0|max:999999999999',
            'max' => 'sometimes|integer|min:0|max:999999999999',
            'sale' => 'sometimes|in:0,1',
            'stock' => 'sometimes|in:in,out',
            'sort' => 'sometimes|in:default,price-asc,price-desc,newest,featured',
            'page' => 'sometimes|integer|min:1|max:100000',
            'per_page' => 'sometimes|integer|min:1|max:48',
        ]);

        if (isset($filters['min'], $filters['max']) && (int) $filters['min'] > (int) $filters['max']) {
            throw ValidationException::withMessages([
                'min' => 'Giá tối thiểu không được lớn hơn giá tối đa.',
            ]);
        }

        if (isset($filters['skin'])) {
            $skinTypes = str_getcsv($filters['skin'], ',', '"', '');
            if (count($skinTypes) > 5) {
                throw ValidationException::withMessages(['skin' => 'Chỉ chọn tối đa 5 loại da hợp lệ.']);
            }
            $normalize = static fn (?string $label): string => mb_convert_case(
                preg_replace('/^[[:space:]]+|[[:space:]]+$/u', '', $label ?? ''),
                MB_CASE_LOWER_SIMPLE,
                'UTF-8',
            );
            $requested = array_map($normalize, $skinTypes);
            $allowed = array_map($normalize, $this->navigationData($catalog)['skin_types']);
            if (array_diff($requested, $allowed) !== []) {
                throw ValidationException::withMessages(['skin' => 'Loại da đã chọn không hợp lệ.']);
            }
            $filters['skin'] = array_values(array_unique($requested));
            sort($filters['skin'], SORT_STRING);
        }

        $read = fn () => $catalog->products($filters);
        // Free-text searches are rarely repeated within the cache TTL; caching each one only lets
        // arbitrary queries fill Redis. Searches read the trigram-indexed tables directly.
        if (trim($filters['q'] ?? '') !== '') {
            return response()->json($read());
        }

        return response()->json($this->cached('products', $filters, $read));
    }
    public function suggest(Request $request, PublicCatalog $catalog)
    {
        $query = $request->validate(['q' => ['required', 'string', 'min:1', 'max:120', 'regex:/^[^\x00]+$/u']]);

        return response()->json(['data' => $catalog->suggest($query['q'])])
            ->header('Cache-Control', 'no-store, private');
    }
    public function hydrate(Request $r,PublicCatalog $s){$d=$r->validate(['ids'=>'present|array|max:100','ids.*'=>'required|uuid']);return response()->json(['data'=>$s->hydrate($d['ids'])]);}
}
