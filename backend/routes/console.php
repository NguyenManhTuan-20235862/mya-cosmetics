<?php
use App\Support\PrivateReviewStorage;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\{DB,Schedule};
Artisan::command('storefront:cleanup',function(){
    $expired=DB::table('guest_order_access')->where('expires_at','<=',now())->delete();
    $count=0;
    \App\Models\Cart::whereNotNull('session_id')->where('updated_at','<',now()->subDays(30))->select('id')->chunkById(100,function($rows)use(&$count){
        foreach($rows as $row)DB::transaction(function()use($row,&$count){$cart=\App\Models\Cart::whereKey($row->id)->lockForUpdate()->first();if($cart && $cart->session_id && $cart->updated_at->lt(now()->subDays(30))){$cart->delete();++$count;}});
    });
    $this->info("Expired access: $expired; inactive guest carts: $count. Orders and durable request keys retained.");
})->purpose('Remove expired guest access and inactive guest carts; retain all orders');
Schedule::command('storefront:cleanup')->dailyAt('02:00')->timezone('Asia/Ho_Chi_Minh')->withoutOverlapping();
Artisan::command('storage:initialize', function () {
    if (!app()->environment('local') || parse_url(config('filesystems.disks.s3.endpoint'), PHP_URL_HOST) !== 'minio') {
        throw new RuntimeException('This command initializes local MinIO only.');
    }
    $client = Storage::disk('s3')->getClient();
    $bucket = config('filesystems.disks.s3.bucket');
    $exports = config('filesystems.disks.private_exports.bucket');
    $reviews = PrivateReviewStorage::bucket();
    if ($exports === $bucket) { throw new RuntimeException('Export bucket must differ from catalog image bucket.'); }
    foreach ([$bucket, $exports, $reviews] as $name) {
        if (!$client->doesBucketExistV2($name)) { $client->createBucket(['Bucket' => $name]); }
    }
    // Only catalog prefixes receive an anonymous policy; private buckets are never published here.
    $client->putBucketPolicy(['Bucket'=>$bucket,'Policy'=>json_encode([
        'Version'=>'2012-10-17','Statement'=>[['Effect'=>'Allow','Principal'=>'*','Action'=>['s3:GetObject'],
            'Resource'=>array_map(fn($prefix)=>"arn:aws:s3:::$bucket/$prefix/*",['products','banners','categories'])]],
    ],JSON_UNESCAPED_SLASHES)]);
    $this->info('Local catalog, private review and private export buckets are ready.');
})->purpose('Initialize the local MinIO bucket');
Artisan::command('shop:mail-test {to : Recipient address}', function (string $to) {
    if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Recipient must be a valid email address.');
    }
    $mailer = (string) config('mail.default');
    $from = (string) config('mail.from.address');
    $this->line("Mailer: $mailer; from: $from; host: ".config("mail.mailers.$mailer.host", '-').':'.config("mail.mailers.$mailer.port", '-'));
    if (in_array($mailer, ['log', 'array'], true)) {
        $this->warn("MAIL_MAILER=$mailer only writes mail locally. Set MAIL_MAILER=smtp to deliver real email.");
    }
    \Illuminate\Support\Facades\Mail::raw('Email thử nghiệm từ '.config('app.name').'. Nếu bạn nhận được email này, cấu hình SMTP đã hoạt động.', function ($message) use ($to) {
        $message->to($to)->subject('Kiểm tra cấu hình email '.config('app.name'));
    });
    $this->info("Sent test email to $to synchronously (not through the queue).");
})->purpose('Send one test email to check the SMTP settings');

// Origin integration is contract-only until switched on explicitly, server-side.
Artisan::command('store:poll', function () {
    if (!\App\Services\StoreIntegration\StoreClient::enabled()) return 0;
    $polled = app(\App\Services\StoreIntegration\StoreSynchronizer::class)->poll();
    app(\App\Services\StoreIntegration\StoreCheckout::class)->settlePending();
    return $polled ? 0 : 1;
})->purpose('Poll Store events with durable projections');
Artisan::command('store:reconcile {--on-demand : Create a separate immutable diagnostic run}', function () {
    if (!\App\Services\StoreIntegration\StoreClient::enabled()) return 0;
    return app(\App\Services\StoreIntegration\StoreSynchronizer::class)->reconcile((bool)$this->option('on-demand')) ? 0 : 1;
})->purpose('Compare Store and Origin manifest without repairs');
Artisan::command('store:unmapped', function () {
    $rows = app(\App\Services\StoreIntegration\StoreMappings::class)->unmapped();
    $this->table(['Mã hàng Store', 'SKU', 'Tên', 'Biến thể web cùng SKU (chỉ gợi ý)'], $rows);
    $this->info(count($rows).' hàng Store đang bán chưa có trên web.');
})->purpose('List active Store products without a website variant');
Artisan::command('store:map {store_product : Store product UUID} {variant? : Website variant UUID} {--create : Create a new website product from the Store data}', function () {
    $mappings = app(\App\Services\StoreIntegration\StoreMappings::class);
    try {
        $variant = $this->option('create')
            ? $mappings->create($this->argument('store_product'))
            : $mappings->map($this->argument('store_product'), (string) $this->argument('variant'));
    } catch (DomainException $error) {
        $this->error($error->getMessage());
        return 1;
    }
    $this->info("Đã ghép với biến thể $variant.");
    return 0;
})->purpose('Pair one Store product with one website variant after checking both');
if (\App\Services\StoreIntegration\StoreClient::enabled()) {
    Schedule::command('store:poll')->everyTwentySeconds()->withoutOverlapping(5);
    Schedule::command('store:reconcile')->dailyAt('02:00')->timezone('Asia/Ho_Chi_Minh')->withoutOverlapping(60);
}
