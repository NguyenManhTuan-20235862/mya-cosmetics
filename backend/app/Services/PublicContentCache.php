<?php
namespace App\Services;

use Illuminate\Support\Facades\{Cache,DB};
use Illuminate\Support\Str;

/** Versioned keys prevent an older in-flight read from repopulating a new generation. */
class PublicContentCache
{
    public function remember(string $scope,array $parameters,callable $read): mixed
    {
        // Transactional reads must see their own writes and never publish uncommitted data.
        if (DB::transactionLevel()>0) return $read();
        $version=Cache::get('public:version:'.$scope);
        if (!$version) {
            Cache::add('public:version:'.$scope,(string)Str::uuid(),86400);
            $version=Cache::get('public:version:'.$scope);
        }
        ksort($parameters);
        $key='public:'.$scope.':'.hash('sha256',json_encode([$version,InventoryAlerts::today(),$parameters]));
        $hit=Cache::get($key);if($hit!==null)return $hit;
        try{return Cache::lock($key.':build',10)->block(2,fn()=>Cache::remember($key,30,$read));}
        catch(\Illuminate\Contracts\Cache\LockTimeoutException){return $read();}
    }

    public function invalidate(string $scope): void
    {
        DB::afterCommit(fn()=>Cache::put('public:version:'.$scope,(string)Str::uuid(),86400));
    }
}
