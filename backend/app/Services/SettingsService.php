<?php
namespace App\Services;
use App\Models\{ShopSetting, User};
use Illuminate\Support\Facades\{Cache, DB, Validator};
use Illuminate\Validation\ValidationException;
class SettingsService
{
    public const DEFAULTS = ['low_stock_threshold' => 5, 'expiry_warning_days' => 30];
    private const CACHE_KEY = 'shop:inventory-settings:v1';
    public function read(): array {
        $read=fn()=>array_replace(self::DEFAULTS,ShopSetting::whereIn('key',array_keys(self::DEFAULTS))->pluck('value','key')->map(fn($value)=>(int)$value)->all());
        return DB::transactionLevel()>0 ? $read() : Cache::remember(self::CACHE_KEY,60,$read);
    }
    public function forget():void {Cache::forget(self::CACHE_KEY);}
    public function save(User $actor, array $input): void {
        abort_unless(User::find($actor->id)?->isAdmin(), 403);
        if (array_diff(array_keys($input), array_keys(self::DEFAULTS))) {
            throw ValidationException::withMessages(['settings' => 'Chỉ được đổi ngưỡng kho và hạn dùng; coupon/điểm chưa bật.']);
        }
        $data = Validator::make($input, ['low_stock_threshold' => 'required|integer|min:0|max:100000',
            'expiry_warning_days' => 'required|integer|min:1|max:365'])->validate();
        DB::transaction(function () use ($actor, $data) {
            // Serialize settings commands including the very first insert.
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['shop:settings']);
            foreach ($data as $key => $value) {
                $setting = ShopSetting::find($key) ?? (new ShopSetting())->forceFill(['key' => $key]);
                $before = $setting->exists ? $setting->value : self::DEFAULTS[$key];
                $setting->forceFill(['value' => (int) $value])->save();
                app(AuditService::class)->record($actor, 'settings.updated', $setting,
                    ['settings' => ['before' => $before, 'after' => (int) $value]]);
            }
            DB::afterCommit(fn () => Cache::forget(self::CACHE_KEY));
        });
    }
}
