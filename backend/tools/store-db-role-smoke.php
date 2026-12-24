<?php
// Dedicated owner-side smoke test. Never run on a live or shared database.
require __DIR__.'/provision-db-role.php';

if (getenv('STORE_DB_ROLE_SMOKE') !== '1' || !str_ends_with(requiredEnv('DB_DATABASE'), '_test')) {
    fwrite(STDERR, "Use an isolated _test database and STORE_DB_ROLE_SMOKE=1.\n");
    exit(2);
}
$db = requiredEnv('DB_DATABASE');
$owner = requiredEnv('DB_USERNAME');
$dsn = 'pgsql:host='.(getenv('DB_HOST') ?: 'postgres').';port='.(getenv('DB_PORT') ?: '5432').';dbname='.$db;
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
$pdo = new PDO($dsn, $owner, requiredEnv('DB_PASSWORD'), $options);
$role = 'store_lock_test_'.bin2hex(random_bytes(8));
$password = bin2hex(random_bytes(24));
$checks = 0;
$created = false;
$brandId = null;
$app = null;

function expectAllowed(PDO $pdo, string $sql): void
{
    global $checks;
    $pdo->exec($sql);
    $checks++;
}

function expectDenied(PDO $pdo, string $sql): void
{
    global $checks;
    try {
        $pdo->exec($sql);
    } catch (PDOException $e) {
        if ($e->getCode() === '42501') {
            $checks++;
            return;
        }
        throw new RuntimeException('Expected an insufficient-privilege error.');
    }
    throw new RuntimeException('Forbidden SQL unexpectedly succeeded.');
}

function reprovision(PDO $pdo, string $db, string $owner, string $role, string $password, ?bool $mode, bool $expected): void
{
    $pdo->beginTransaction();
    try {
        if (provisionApplicationRole($pdo, $db, $owner, $role, $password, $mode) !== $expected) {
            throw new RuntimeException('Unexpected lock mode.');
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function proveLock(PDO $app): void
{
    foreach (storeOwnedTablePolicy() as $table => $allowed) {
        $name = 'public.'.dbIdentifier($table);
        expectAllowed($app, "SELECT id FROM $name LIMIT 1");
        expectDenied($app, "INSERT INTO $name(id) SELECT id FROM $name WHERE false");
        expectDenied($app, "DELETE FROM $name WHERE false");
        expectDenied($app, "UPDATE $name SET id=id WHERE false");
        foreach ($allowed as $field) {
            $column = dbIdentifier($field);
            expectAllowed($app, "UPDATE $name SET $column=$column WHERE false");
        }
    }
    expectDenied($app, 'UPDATE public.inventory_batches SET quantity=quantity WHERE false');
    expectDenied($app, 'UPDATE public.orders SET status=status WHERE false');
    expectDenied($app, 'UPDATE public.products SET name=name WHERE false');
    expectDenied($app, 'UPDATE public.product_variants SET price=price WHERE false');
    expectDenied($app, 'DELETE FROM public.users WHERE false');
    expectDenied($app, 'UPDATE mya_runtime_security.store_lock SET enabled=false WHERE singleton');
    expectAllowed($app, 'SELECT id FROM public.product_variants WHERE false FOR UPDATE');
    expectAllowed($app, 'UPDATE public.users SET name=name WHERE false');
    expectDenied($app, 'CREATE TABLE public.role_smoke_forbidden(id int)');
    expectDenied($app, 'CREATE TEMP TABLE role_smoke_forbidden(id int)');
}


/** Verify the actual Laravel review and content services without granting legacy write rights. */
function proveLegacyReview(PDO $pdo, PDO $runtime, string $role, string $password): void
{
    global $checks;
    $suffix = bin2hex(random_bytes(6));
    $pdo->beginTransaction();
    try {
        $createUser = $pdo->prepare('INSERT INTO public.users(name,email,password,role) VALUES(?,?,?,?) RETURNING id');
        $createUser->execute(['Fixture user', 'lock-'.$suffix.'@example.test', password_hash(bin2hex(random_bytes(12)), PASSWORD_BCRYPT), 'customer']);
        $userId = $createUser->fetchColumn();
        $createProduct = $pdo->prepare('INSERT INTO public.products(name,slug) VALUES(?,?) RETURNING id');
        $createProduct->execute(['Fixture product', 'lock-'.$suffix]);
        $productId = $createProduct->fetchColumn();
        $createVariant = $pdo->prepare('INSERT INTO public.product_variants(product_id,sku,name,price) VALUES(?,?,?,?) RETURNING id');
        $createVariant->execute([$productId, 'LOCK-'.$suffix, 'Fixture', 1000]);
        $variantId = $createVariant->fetchColumn();
        $orders = [];
        foreach (['delivered', 'new'] as $status) {
            $createOrder = $pdo->prepare("INSERT INTO public.orders(order_code,user_id,status,receiver_name,receiver_phone,shipping_address,
                subtotal,total,idempotency_key,shipping_fee_status) VALUES(?,?,?,?,?,?::jsonb,1000,1000,gen_random_uuid(),'final') RETURNING id");
            $createOrder->execute(['LOCK-'.$suffix.'-'.$status, $userId, $status, 'Fixture', '0000000000',
                json_encode(['province'=>'Fixture','ward'=>'Fixture','street'=>'Fixture'])]);
            $orderId = $createOrder->fetchColumn();
            $createItem = $pdo->prepare('INSERT INTO public.order_items(order_id,product_id,variant_id,product_name,variant_name,sku,unit_price,quantity)
                VALUES(?,?,?,?,?,?,1000,1) RETURNING id');
            $createItem->execute([$orderId, $productId, $variantId, 'Fixture product', 'Fixture', 'LOCK-'.$suffix]);
            $orders[$status] = ['id'=>$orderId, 'item'=>$createItem->fetchColumn()];
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    $laravel = require __DIR__.'/../bootstrap/app.php';
    $laravel->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    config(['database.connections.pgsql.username' => $role, 'database.connections.pgsql.password' => $password,
        'store-integration.enabled' => true, 'cache.default' => 'array']);
    \Illuminate\Support\Facades\DB::purge('pgsql');
    try {
        if (\Illuminate\Support\Facades\DB::selectOne('SELECT current_user AS name')->name !== $role) {
            throw new RuntimeException('Laravel did not use locked runtime credentials.');
        }
        $user = \App\Models\User::findOrFail($userId);
        $product = \App\Models\Product::findOrFail($productId);
        $product->forceFill(['short_desc'=>'Allowed web fixture content'])->save();
        if ($product->fresh()->short_desc !== 'Allowed web fixture content') {
            throw new RuntimeException('Eloquent web-content update failed.');
        }
        $checks++;
        $service = app(\App\Services\ReviewService::class);
        $input = ['product_id'=>$productId, 'rating'=>5, 'content'=>'Fixture review'];
        $service->submitFromStorefront($user, $orders['delivered']['id'], $input);
        if (!\App\Models\Review::where('order_id', $orders['delivered']['id'])->where('user_id', $userId)->exists()) {
            throw new RuntimeException('Legacy review was not persisted.');
        }
        $checks++;
        try {
            $service->submitFromStorefront($user, $orders['new']['id'], $input);
            throw new RuntimeException('Undelivered legacy review was accepted.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            if ($e->getStatusCode() !== 422) {
                throw $e;
            }
            $checks++;
        }
        try {
            $service->submitFromStorefront($user, $orders['delivered']['id'], $input);
            throw new RuntimeException('Duplicate review was accepted.');
        } catch (\Illuminate\Validation\ValidationException) {
            $checks++;
        }
        $raw = $runtime->prepare('INSERT INTO public.reviews(product_id,user_id,order_id,order_item_id,rating) VALUES(?,?,?,?,5)');
        try {
            $raw->execute([$productId, $userId, $orders['new']['id'], $orders['new']['item']]);
            throw new RuntimeException('Database accepted an undelivered legacy review.');
        } catch (PDOException $e) {
            if ($e->getCode() !== '23514') {
                throw $e;
            }
            $checks++;
        }
        $check = $pdo->prepare('SELECT status FROM public.orders WHERE id=?');
        $check->execute([$orders['delivered']['id']]);
        if ($check->fetchColumn() !== 'delivered') {
            throw new RuntimeException('Review changed the legacy order.');
        }
        $checks++;
    } finally {
        \Illuminate\Support\Facades\DB::purge('pgsql');
        foreach ([
            'DELETE FROM public.reviews WHERE user_id=?' => $userId,
            'DELETE FROM public.orders WHERE user_id=?' => $userId,
            'DELETE FROM public.product_variants WHERE id=?' => $variantId,
            'DELETE FROM public.products WHERE id=?' => $productId,
            'DELETE FROM public.users WHERE id=?' => $userId,
        ] as $sql => $param) {
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$param]);
        }
    }
}

$exit = 0;
try {
    // An existing lock marker means this database has been provisioned for another test.
    // Never toggle another role's lock, even when the database happens to be a _test DB.
    if ($pdo->query("SELECT to_regclass('mya_runtime_security.store_lock') IS NOT NULL")->fetchColumn()) {
        throw new RuntimeException('Start with a freshly migrated isolated test database, without a lock marker.');
    }
    reprovision($pdo, $db, $owner, $role, $password, null, false);
    $created = true;
    $app = new PDO($dsn, $role, $password, $options);
    expectAllowed($app, 'UPDATE public.inventory_batches SET quantity=quantity WHERE false');
    expectAllowed($app, 'UPDATE public.orders SET status=status WHERE false');
    $app = null;
    reprovision($pdo, $db, $owner, $role, $password, true, true);
    // Authenticate as the actual application account (not merely SET ROLE as owner).
    $app = new PDO($dsn, $role, $password, $options);
    proveLock($app);
    proveLegacyReview($pdo, $app, $role, $password);
    $suffix = bin2hex(random_bytes(6));
    $insert = $pdo->prepare("INSERT INTO public.brands(name,slug) VALUES(?,?) RETURNING id");
    $insert->execute(['Fixture '.$suffix, 'fixture-'.$suffix]);
    $brandId = $insert->fetchColumn();
    $update = $app->prepare("UPDATE public.brands SET description=?, updated_at=now() WHERE id=?");
    $update->execute(['Web content fixture', $brandId]);
    $read = $pdo->prepare('SELECT description FROM public.brands WHERE id=?');
    $read->execute([$brandId]);
    if ($read->fetchColumn() !== 'Web content fixture') {
        throw new RuntimeException('Allowed web content failed to persist.');
    }
    $checks++;
    // Normal provisioning must preserve lock and reapply the effective ACL.
    $app = null;
    reprovision($pdo, $db, $owner, $role, $password, null, true);
    $app = new PDO($dsn, $role, $password, $options);
    proveLock($app);
    $app = null;
    reprovision($pdo, $db, $owner, $role, $password, false, false);
    $app = new PDO($dsn, $role, $password, $options);
    expectAllowed($app, 'UPDATE public.inventory_batches SET quantity=quantity WHERE false');
    expectAllowed($app, 'UPDATE public.orders SET status=status WHERE false');
    expectAllowed($app, 'UPDATE public.products SET name=name WHERE false');
    expectAllowed($app, 'UPDATE public.product_variants SET price=price WHERE false');
    expectAllowed($app, 'DELETE FROM public.users WHERE false');
    expectDenied($app, 'CREATE TABLE public.role_smoke_forbidden(id int)');
    $app = null;
    reprovision($pdo, $db, $owner, $role, $password, null, false);
    echo "PASS: $checks SQL checks (actual app login, read/write split, re-provision, rollback).\n";
} catch (Throwable $e) {
    // Never print SQL, credentials or exception traces.
    fwrite(STDERR, "FAIL: Store DB role smoke did not meet its privilege contract.\n");
    $exit = 1;
} finally {
    $app = null;
    if ($brandId !== null) {
        $delete = $pdo->prepare('DELETE FROM public.brands WHERE id=?');
        $delete->execute([$brandId]);
    }
    if ($created) {
        // Only remove the randomly named role and metadata this test created.
        $r = dbIdentifier($role);
        $pdo->exec("DROP OWNED BY $r");
        $pdo->exec("DROP ROLE $r");
        $pdo->exec("DROP TABLE mya_runtime_security.store_lock");
        $pdo->exec("DROP SCHEMA mya_runtime_security");
    }
}
exit($exit);
