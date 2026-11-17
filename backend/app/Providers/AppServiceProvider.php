<?php
namespace App\Providers;
use Illuminate\Support\ServiceProvider;
class AppServiceProvider extends ServiceProvider {
    public function register(): void {}
    public function boot(): void {
        \Illuminate\Http\Middleware\TrustProxies::at(config('app.trusted_proxies'));
        foreach([\App\Models\Product::class,\App\Models\ProductVariant::class,\App\Models\ProductImage::class,
            \App\Models\Brand::class,\App\Models\Category::class,\App\Models\InventoryBatch::class,
            \App\Models\Review::class,\App\Models\Banner::class,\App\Models\Post::class,\App\Models\ShopSetting::class] as $model) {
            $model::observe(\App\Observers\PublicContentObserver::class);
        }
        // One IPv6 subscriber usually holds a whole /64; count it as one client.
        $client = static function (\Illuminate\Http\Request $request): string {
            $ip = (string) $request->ip();
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
                return 'v6:'.bin2hex(substr(inet_pton($ip), 0, 8));
            }

            return 'v4:'.$ip;
        };
        foreach(['storefront'=>60,'checkout-quote'=>15,'storefront-contact'=>5] as $name=>$maximum) {
            \Illuminate\Support\Facades\RateLimiter::for($name,fn($request)=>\Illuminate\Cache\RateLimiting\Limit::perMinute($maximum)->by($client($request)));
        }
        // The shop-wide hourly guest ceiling is enforced in PublicCheckout and counts created orders only,
        // so rejected or junk requests cannot use it up and block real guests.
        \Illuminate\Support\Facades\RateLimiter::for('checkout-submit', fn ($request) => \Illuminate\Cache\RateLimiting\Limit::perMinute(5)->by($client($request)));
        // Review submissions carry up to 15 MB of photos; photo reads are cacheable but still bounded per client.
        \Illuminate\Support\Facades\RateLimiter::for('review-submit', fn ($request) => \Illuminate\Cache\RateLimiting\Limit::perMinute(10)->by('review-submit:'.($request->user()?->getAuthIdentifier() ?? $client($request))));
        \Illuminate\Support\Facades\RateLimiter::for('review-image', fn ($request) => \Illuminate\Cache\RateLimiting\Limit::perMinute(300)->by('review-image:'.$client($request)));
        \Illuminate\Support\Facades\RateLimiter::for('catalog', function (\Illuminate\Http\Request $request) use ($client) {
            $secret = (string) config('app.storefront_internal_key');
            if ($request->isMethod('GET') && strlen($secret) >= 32 && hash_equals($secret, (string) $request->header('X-Mya-Storefront-Key'))) {
                return \Illuminate\Cache\RateLimiting\Limit::perMinute(1200)->by('internal-storefront');
            }

            return \Illuminate\Cache\RateLimiting\Limit::perMinute(120)->by('public:'.$client($request));
        });
        \Illuminate\Support\Facades\RateLimiter::for('customer-auth', function (\Illuminate\Http\Request $request) use ($client) {
            $action = $request->route()->getActionMethod();
            $ip = $client($request);
            $limits = [\Illuminate\Cache\RateLimiting\Limit::perMinute(in_array($action, ['login', 'forgot'], true) ? 30 : 5)->by("$action:ip:$ip")];
            $email = $request->input('email');
            if (in_array($action, ['login', 'forgot'], true) && is_string($email) && strlen($email) <= 255 && trim($email) !== '') {
                $account = hash_hmac('sha256', mb_strtolower(trim($email)), (string) config('app.key'));
                $limits[] = \Illuminate\Cache\RateLimiting\Limit::perMinute(5)->by("$action:pair:$account:$ip");
                $limits[] = \Illuminate\Cache\RateLimiting\Limit::perMinute($action === 'login' ? 15 : 5)->by("$action:account:$account");
            }

            return $limits;
        });
        // Resending a verification email: 3 per 10 minutes per account, 10 per minute per IP.
        \Illuminate\Support\Facades\RateLimiter::for('customer-verification', fn (\Illuminate\Http\Request $request) => [
            \Illuminate\Cache\RateLimiting\Limit::perMinutes(10, 3)->by('verify-resend:user:'.($request->user()?->getAuthIdentifier() ?? $client($request))),
            \Illuminate\Cache\RateLimiting\Limit::perMinute(10)->by('verify-resend:ip:'.$client($request)),
        ]);
        \Illuminate\Auth\Notifications\ResetPassword::createUrlUsing(fn ($user, string $token) => rtrim(config('app.frontend_url'),'/').'/tai-khoan/dat-lai-mat-khau?token='.urlencode($token).'&email='.urlencode($user->email));
        foreach ([\App\Models\User::class, \App\Models\ContactMessage::class, \App\Models\Banner::class,
            \App\Models\Post::class, \App\Models\AuditLog::class, \App\Models\Order::class,
            \App\Models\Coupon::class, \App\Models\Review::class, \App\Models\Address::class,
            \App\Models\LoyaltyTransaction::class] as $model) {
            \Illuminate\Support\Facades\Gate::policy($model, \App\Policies\AdminPolicy::class);
        }
        foreach ([\App\Models\Brand::class, \App\Models\Category::class, \App\Models\Product::class,
            \App\Models\ProductVariant::class, \App\Models\InventoryBatch::class,
            \App\Models\InventoryMovement::class] as $model) {
            \Illuminate\Support\Facades\Gate::policy($model, \App\Policies\CatalogPolicy::class);
        }
        \Illuminate\Support\Facades\Gate::policy(\App\Models\ProductImage::class, \App\Policies\ProductImagePolicy::class);
        \Illuminate\Support\Facades\Gate::policy(\App\Models\ContactMessage::class, \App\Policies\ContactMessagePolicy::class);
        \Illuminate\Support\Facades\Gate::policy(\App\Models\InventoryMovement::class, \App\Policies\InventoryMovementPolicy::class);
        foreach ([\App\Models\AuditLog::class, \App\Models\OrderStatusHistory::class,
            \App\Models\CouponUsage::class, \App\Models\LoyaltyTransaction::class, \App\Models\ProductReviewStat::class] as $model) {
            \Illuminate\Support\Facades\Gate::policy($model, \App\Policies\ReadOnlyPolicy::class);
        }
        \Filament\Support\Facades\FilamentTimezone::set('Asia/Ho_Chi_Minh');
        \Illuminate\Support\Facades\Gate::policy(\App\Models\Order::class, \App\Policies\OrderPolicy::class);
        \Illuminate\Support\Facades\Gate::policy(\App\Models\InventoryBatch::class, \App\Policies\InventoryBatchPolicy::class);
        \Illuminate\Support\Facades\Gate::policy(\App\Models\ShopSetting::class, \App\Policies\ReadOnlyPolicy::class);
        \Illuminate\Support\Facades\Gate::policy(\App\Models\Review::class, \App\Policies\ReviewPolicy::class);
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Login::class, function ($event) {
            if ($event->user instanceof \App\Models\User && $event->user->isBackoffice()) {
                \Illuminate\Support\Facades\DB::transaction(function () use ($event) {
                    $event->user->forceFill(['last_login_at' => now()])->save();
                    app(\App\Services\AuditService::class)->record($event->user, 'account.login', $event->user);
                });
            }
        });
        foreach ([\App\Models\Brand::class, \App\Models\Category::class, \App\Models\Product::class,
            \App\Models\ProductVariant::class, \App\Models\ProductImage::class, \App\Models\InventoryBatch::class,
            \App\Models\InventoryMovement::class, \App\Models\ContactMessage::class, \App\Models\Banner::class, \App\Models\Post::class] as $model) {
            $model::observe(\App\Observers\AdminAuditObserver::class);
        }
    }
}
