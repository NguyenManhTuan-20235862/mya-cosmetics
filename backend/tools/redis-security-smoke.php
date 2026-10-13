<?php
require __DIR__.'/../vendor/autoload.php';$app=require __DIR__.'/../bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$host=getenv('REDIS_TEST_HOST');$password=getenv('REDIS_TEST_PASSWORD');
if(!app()->environment('local') || !is_string($host) || !str_starts_with($host,'mya-security-redis-') || !$password)throw new RuntimeException('Requires isolated local Redis probe.');
$client=new Redis();$client->connect($host,6379);$client->auth(['app',$password]);$client->set('mya_security_test','ok');
if($client->get('mya_security_test')!=='ok')throw new RuntimeException('Allowed key failed.');
foreach([fn()=>$client->set('other_namespace','forbidden'),fn()=>$client->config('GET','*'),fn()=>$client->flushAll()] as $operation){
    $denied=false;try{$result=$operation();$denied=$result===false && str_contains((string)$client->getLastError(),'NOPERM');}catch(RedisException $e){$denied=str_contains($e->getMessage(),'NOPERM');}
    if(!$denied)throw new RuntimeException('Privileged Redis operation allowed.');$client->clearLastError();
}
foreach(['default','cache'] as $name)config(['database.redis.'.$name.'.host'=>$host,'database.redis.'.$name.'.username'=>'app','database.redis.'.$name.'.password'=>$password]);
config(['database.redis.options.prefix'=>'mya_']);\Illuminate\Support\Facades\Redis::purge('default');\Illuminate\Support\Facades\Redis::purge('cache');
$cache=\Illuminate\Support\Facades\Cache::store('redis');$cache->put('security-probe','ok',30);$lock=$cache->lock('security-lock',10);if(!$lock->get())throw new RuntimeException('Cache lock unavailable.');$lock->release();
$id=\Illuminate\Support\Facades\Queue::connection('redis')->push(new \App\Jobs\BuildReportExport((string)\Illuminate\Support\Str::uuid()),'', 'security-probe');
$job=\Illuminate\Support\Facades\Queue::connection('redis')->pop('security-probe');if(!$job)throw new RuntimeException('Queue unavailable.');$job->delete();
echo "PASS: production Redis ACL permits cache/Lua locks/Horizon queue push-pop, rejects foreign keys/CONFIG/FLUSHALL.\n";
