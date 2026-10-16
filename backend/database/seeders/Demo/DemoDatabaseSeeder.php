<?php
namespace Database\Seeders\Demo;

use App\Models\{AuditLog, User};
use App\Services\AuditService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{Auth, DB};

class DemoDatabaseSeeder extends \Illuminate\Database\Seeder
{
    public function run(): void
    {
        DemoContext::guard();
        foreach (['users','addresses','brands','categories','products','images','inventory','settings','coupons','orders','reviews','carts','wishlist','banners','posts','consultations'] as $file) DemoContext::data($file);
        foreach (['hero', 'makeup-0','makeup-1','makeup-2','makeup-3','makeup-4','makeup-5'] as $asset) {
            if (!is_file(__DIR__.'/assets/'.$asset.'.jpg')) throw new \RuntimeException('Missing demo asset: '.$asset);
        }
        $previous = Auth::user(); $ctx = null;
        try {
            DB::transaction(function () use (&$ctx) {
                DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?,0))',[DemoContext::VERSION]);
                $this->call(\Database\Seeders\DatabaseSeeder::class);
                $admin = User::where('email',config('admin.email'))->where('role','admin')->where('is_active',true)->firstOrFail();
                // setUser does not log in, change admin password, or mutate browser sessions.
                Auth::guard('web')->setUser($admin);
                $marker = AuditLog::where('action','demo.seed.anchor')->where('entity','users')->oldest('id')->first();
                $anchor = $marker ? CarbonImmutable::parse($marker->changes['scope']) : CarbonImmutable::now('UTC')->startOfMinute();
                if (!$marker) app(AuditService::class)->record($admin,'demo.seed.anchor',$admin,['scope'=>$anchor->toIso8601String()]);
                $ctx = new DemoContext($admin,$anchor); app()->instance(DemoContext::class,$ctx);
                $this->call([DemoUserSeeder::class,DemoCatalogSeeder::class,DemoInventorySeeder::class,DemoContentSeeder::class,
                    DemoCouponSeeder::class,DemoOrderSeeder::class,DemoReviewSeeder::class,DemoConsultationSeeder::class,DemoCartWishlistSeeder::class]);
            });
            $this->command?->info('Demo seed complete; existing owned rows preserved. New rows: '.json_encode($ctx->created,JSON_UNESCAPED_UNICODE));
        } finally {
            app()->forgetInstance(DemoContext::class);
            if ($previous) Auth::guard('web')->setUser($previous); else Auth::forgetGuards();
        }
    }
}
