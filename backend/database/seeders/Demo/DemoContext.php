<?php
namespace Database\Seeders\Demo;

use App\Models\{AuditLog, User};
use App\Services\AuditService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\{Crypt, DB, Storage};

/** Create-only ownership registry uses existing audit rows, not a new business table. */
final class DemoContext
{
    public const VERSION = 'mya-demo-v1';
    public array $models = [];
    public array $created = [];
    private array $registry;

    public function __construct(public readonly User $admin, public readonly CarbonImmutable $anchor)
    {
        $this->registry = AuditLog::where('action', 'demo.seed.created')->get()
            ->mapWithKeys(fn ($row) => [$row->changes['scope'] => ['table'=>$row->entity, 'id'=>$row->entity_id]])->all();
    }

    public static function guard(): void
    {
        if (!app()->environment('local') || parse_url(config('filesystems.disks.s3.endpoint'), PHP_URL_HOST) !== 'minio') {
            throw new \RuntimeException('Demo seeding requires APP_ENV=local and the local MinIO endpoint.');
        }
        if (strlen((string) config('demo.password')) < 12) throw new \RuntimeException('Set DEMO_SEED_PASSWORD (12+ characters), or use the local ADMIN_PASSWORD fallback.');
    }

    public static function data(string $name): array
    {
        $path = __DIR__.'/data/'.$name.'.json';
        $data = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data)) throw new \RuntimeException('Expected JSON array/object: '.$name);
        return $data;
    }

    public static function uuid(string $key): string
    {
        $h = hash('sha256', self::VERSION.':'.$key);
        return substr($h,0,8).'-'.substr($h,8,4).'-5'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20,12);
    }

    public function once(string $key, string $class, callable $create, array $unique, bool $newRow = true): Model
    {
        $scope = self::VERSION.':'.$key;
        $table = (new $class())->getTable();
        if (isset($this->registry[$scope])) {
            $entry = $this->registry[$scope];
            if ($entry['table'] !== $table) throw new \RuntimeException('Demo key changed table: '.$key);
            $model = $class::find($entry['id']);
            if (!$model) throw new \RuntimeException('Previously seeded record was removed: '.$key.'. Refusing to replay stock/order operations.');
        } else {
            if ($class::where($unique)->exists()) throw new \RuntimeException('Unowned existing record conflicts with demo key: '.$key);
            $model = $create();
            if (!$model instanceof $class) throw new \LogicException('Seeder returned wrong model: '.$key);
            app(AuditService::class)->record($this->admin, 'demo.seed.created', $model, ['scope'=>$scope]);
            $this->registry[$scope] = ['table'=>$table, 'id'=>(string)$model->getKey()];
            if ($newRow) $this->created[$table] = ($this->created[$table] ?? 0) + 1;
        }
        return $this->models[$key] = $model;
    }

    public function ref(string $key): Model
    {
        return $this->models[$key] ?? throw new \RuntimeException('Missing demo reference: '.$key);
    }

    public function insert(string $class, array $data): Model
    {
        return tap((new $class())->forceFill($data),fn($model)=>$model->save());
    }

    public function asset(string $directory, string $file): string
    {
        if (!in_array($directory,['brands','products','banners','posts'],true) || !preg_match('/^(makeup-[0-5]|hero)\.jpg$/D',$file)) throw new \RuntimeException('Unsupported demo asset.');
        $bytes = file_get_contents(__DIR__.'/assets/'.$file);
        $path = $directory.'/demo-v1/'.substr(hash('sha256',$bytes),0,16).'-'.$file;
        $disk = Storage::disk('s3');
        if (!$disk->exists($path)) $disk->put($path,$bytes,['visibility'=>'private','ContentType'=>'image/jpeg','CacheControl'=>'public,max-age=31536000,immutable']);
        return $path;
    }

    /** Opaque secrets are encrypted in ignored local storage, never in fixture JSON or logs. */
    public function guest(int $number): string
    {
        $disk = Storage::disk('local'); $path = 'demo/'.self::VERSION.'-guest-'.$number.'.json';
        if ($disk->exists($path)) return Crypt::decryptString(json_decode($disk->get($path),true,512,JSON_THROW_ON_ERROR)['encrypted_token']);
        if (isset($this->registry[self::VERSION.':cart-'.($number+8)])) throw new \RuntimeException('Missing private demo guest token file; restore it with the database instead of rotating access.');
        $secret = bin2hex(random_bytes(32));
        $disk->put($path,json_encode(['encrypted_token'=>Crypt::encryptString($secret)],JSON_THROW_ON_ERROR));
        return $secret;
    }

    public function at(CarbonImmutable $date, callable $operation): mixed
    {
        $previous = \Carbon\Carbon::getTestNow();
        \Illuminate\Support\Carbon::setTestNow($date);
        try { return $operation(); } finally { \Illuminate\Support\Carbon::setTestNow($previous); }
    }
}
