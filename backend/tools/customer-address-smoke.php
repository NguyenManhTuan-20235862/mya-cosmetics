<?php

use App\Models\User;
use App\Services\CustomerAddressService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('local') || DB::connection()->getDatabaseName() !== 'mya_ci') {
    throw new RuntimeException('Customer address test requires the disposable CI database.');
}

DB::beginTransaction();
try {
    $customer = User::create([
        'name' => 'Address regression',
        'email' => 'address-'.Str::uuid().'@example.test',
        'password' => Str::random(32),
    ]);
    $service = app(CustomerAddressService::class);
    $input = [
        'receiver_name' => 'Address regression',
        'receiver_phone' => '0901234567',
        'province' => 'Hồ Chí Minh',
        'ward' => 'Phường kiểm thử',
        'street' => '1 Đường kiểm thử',
        'isDefault' => false,
    ];
    $home = $service->save($customer, $input, null);
    $office = $service->save($customer, $input + ['label' => 'Văn phòng'], null);
    $expectDefault = function (string $expected) use ($customer): void {
        $actual = $customer->addresses()->where('is_default', true)->pluck('id')->all();
        if ($actual !== [$expected]) {
            throw new RuntimeException('Expected exactly one default address with the requested ID.');
        }
    };
    $expectDefault($home->id);
    $edited = $service->save($customer, array_replace($input, ['street' => '2 Đường kiểm thử', 'isDefault' => true]), $home->id);
    if ($edited->street !== '2 Đường kiểm thử') {
        throw new RuntimeException('Default address edit did not persist.');
    }
    $expectDefault($home->id);
    $service->makeDefault($customer, $office->id);
    $service->makeDefault($customer, $office->id);
    $expectDefault($office->id);
    $service->delete($customer, $office->id);
    $expectDefault($home->id);
    $service->delete($customer, $home->id);
    if ($customer->addresses()->exists()) {
        throw new RuntimeException('Last address was not removed.');
    }
    echo "PASS: create, edit, switch, repeat and delete the default address.\n";
} finally {
    DB::rollBack();
}
