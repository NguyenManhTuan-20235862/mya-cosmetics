<?php
namespace App\Services\StoreIntegration;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

final class StoreClient
{
    public static function enabled(): bool
    {
        return config('store-integration.enabled') === true;
    }

    private function url(string $key): string
    {
        $url = (string) config('store-integration.'.$key);
        $parts = parse_url($url);
        if (!self::enabled() || !$parts || !isset($parts['host']) || isset($parts['user'], $parts['pass'])
            || isset($parts['user']) || isset($parts['fragment']) || isset($parts['query'])
            || !(($parts['scheme'] ?? '') === 'https'
                || (($parts['scheme'] ?? '') === 'http' && app()->environment('local', 'testing')
                    && config('store-integration.allow_local_http') === true))) {
            throw new StoreRequestException(503, 'STORE_UNAVAILABLE');
        }
        return rtrim($url, '/');
    }

    private function token(bool $refresh = false): string
    {
        $url = $this->url('token_url');
        $id = (string) config('store-integration.client_id');
        $secret = (string) config('store-integration.client_secret');
        if ($id === '' || $secret === '') throw new StoreRequestException(503, 'STORE_UNAVAILABLE');
        $key = 'store-integration:token:'.hash('sha256', $url.'|'.$id.'|'.$secret);
        if ($refresh) Cache::forget($key);
        try {
            return Cache::lock($key.':lock', 12)->block(3, function () use ($key, $url, $id, $secret) {
                $cached = Cache::get($key);
                if (is_string($cached) && $cached !== '') return $cached;
                $response = Http::asForm()->acceptJson()->withoutRedirecting()->connectTimeout(2)->timeout(5)
                    ->post($url, ['grant_type'=>'client_credentials','client_id'=>$id,'client_secret'=>$secret]);
                $token = $response->json('access_token');
                $expires = $response->json('expires_in');
                if (!$response->successful() || !is_string($token) || $token === '' || !is_int($expires) || $expires < 1) {
                    throw new StoreRequestException(503, 'STORE_UNAVAILABLE');
                }
                if ($expires > 60) Cache::put($key, $token, min(240, $expires - 60));
                return $token;
            });
        } catch (\Throwable $e) {
            if ($e instanceof StoreRequestException) throw $e;
            throw new StoreRequestException(503, 'STORE_UNAVAILABLE');
        }
    }

    private function request(string $method, string $path, array $data = [], ?string $key = null): array
    {
        $url = $this->url('base_url').'/api/v1/integration/origin'.$path;
        $requestId = (string) Str::uuid();
        $refreshed = false;
        $max = 3;
        for ($i = 0; $i < $max; $i++) {
            try {
                $request = Http::acceptJson()->asJson()->withoutRedirecting()->connectTimeout(2)->timeout(15)
                    ->withToken($this->token())->withHeaders(['X-Request-Id'=>$requestId]);
                if ($key !== null) $request = $request->withHeaders(['Idempotency-Key'=>$key]);
                $response = $method === 'GET' ? $request->get($url, $data) : $request->post($url, $data);
                if ($response->successful()) {
                    $body = $response->json();
                    if (!is_array($body)) throw new StoreRequestException(503, 'STORE_UNAVAILABLE');
                    return $body;
                }
                if ($response->status() === 401 && !$refreshed) {
                    $this->token(true);
                    $refreshed = true;
                    continue;
                }
                $status = $response->status();
                $code = $response->json('code');
                if (!is_string($code) || !preg_match('/^[A-Z][A-Z0-9_]{1,80}$/D', $code)) $code = 'STORE_UNAVAILABLE';
                $after = $response->header('Retry-After');
                $wait = is_string($after) && ctype_digit($after) ? min(3600, (int) $after) : null;
                $error = new StoreRequestException($status, $code, $wait);
                if ($status !== 429 && $status < 500) throw $error;
                if (($wait ?? 0) > 4 || $i === $max - 1) throw $error;
            } catch (\Illuminate\Http\Client\ConnectionException) {
                $error = new StoreRequestException(503, 'STORE_UNAVAILABLE');
                if ($i === $max - 1) throw $error;
            }
            usleep((max($error->retryAfter ?? 0, 1 << $i) * 1000000) + random_int(0, 150000));
        }
        throw new StoreRequestException(503, 'STORE_UNAVAILABLE');
    }

    private function page(string $path, ?string $cursor): array
    {
        return $this->request('GET', $path, ['limit'=>500] + ($cursor === null ? [] : ['cursor'=>$cursor]));
    }
    public function catalog(?string $cursor = null): array { return $this->page('/catalog', $cursor); }
    public function changes(?string $cursor): array { return $this->page('/catalog/changes', $cursor); }
    public function events(?string $cursor): array { return $this->page('/events', $cursor); }
    public function reconciliation(?string $cursor): array { return $this->page('/reconciliation', $cursor); }
    public function validateCheckout(array $lines): array { return $this->request('POST', '/checkout/validate', ['lines'=>$lines]); }
    public function createOrder(array $body, string $key): array { return $this->request('POST', '/orders', $body, $key); }
    public function getOrder(string $id): array { return $this->request('GET', '/orders/'.rawurlencode($id)); }
    /** Tối đa 200 đơn mỗi lượt; đơn Store không có thì vắng trong kết quả. @return array<string,array> theo originOrderId */
    public function lookupOrders(array $ids): array
    {
        $items = $this->request('POST', '/orders/lookup', ['originOrderIds'=>array_values($ids)])['items'] ?? null;
        if (!is_array($items) || !array_is_list($items)) StoreProjection::invalid();
        $found = [];
        foreach ($items as $item) {
            $id = is_array($item) ? ($item['originOrderId'] ?? null) : null;
            if (!is_string($id) || !in_array($id, $ids, true) || isset($found[$id])) StoreProjection::invalid();
            $found[$id] = $item;
        }
        return $found;
    }
    public function cancelOrder(string $id, array $body, string $key): array { return $this->request('POST', '/orders/'.rawurlencode($id).'/cancel', $body, $key); }
}
