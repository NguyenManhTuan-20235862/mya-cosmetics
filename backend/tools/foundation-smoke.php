<?php

// Run only on local development; all SQL fixtures are rolled back, no extra test package.
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('app.env') !== 'local') { throw new RuntimeException('This check is for local development only.'); }

use App\Filament\Resources as R;
use App\Models as M;
use App\Services\AccountService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function verifyFoundation(bool $value, string $label): void
{
    if (!$value) { throw new RuntimeException($label); }
}

$panel = \Filament\Facades\Filament::getPanel('admin');
\Filament\Facades\Filament::setCurrentPanel($panel);
\Filament\Facades\Filament::bootCurrentPanel();
$suffix = bin2hex(random_bytes(6));
$password = bin2hex(random_bytes(16));
$adminPassword = bin2hex(random_bytes(16));
DB::beginTransaction();
try {
    // Do not depend on the seeder password after the owner changes it in the UI.
    $admin = (new M\User())->forceFill(['name' => 'Chủ shop thử', 'email' => "admin-$suffix@example.test",
        'password' => $adminPassword, 'role' => 'admin', 'is_active' => true]);
    $admin->app_authentication_secret = (new \PragmaRX\Google2FA\Google2FA())->generateSecretKey();
    $admin->save();
    Livewire::actingAs($admin);
    $employees = Livewire::test(R\EmployeeResource\Pages\ManageEmployees::class);
    $employees->call('mountAction', 'create')->set('mountedActions.0.data', [
        'name' => 'Nhân viên thử', 'email' => "staff-$suffix@example.test", 'role' => 'staff', 'is_active' => true,
        'password' => $password, 'password_confirmation' => $password, 'current_password' => $adminPassword,
    ])->call('callMountedAction');
    verifyFoundation($employees->instance()->getErrorBag()->isEmpty(), 'Employee create form has validation errors.');
    $staff = M\User::where('email', "staff-$suffix@example.test")->firstOrFail();
    $staff->forceFill(['app_authentication_secret' => (new \PragmaRX\Google2FA\Google2FA())->generateSecretKey()])->save();
    verifyFoundation(Hash::check($password, $staff->password), 'Employee password not hashed correctly.');
    verifyFoundation(M\AuditLog::where('entity_id', (string) $staff->id)->where('action', 'account.created')->exists(), 'Employee creation missing audit.');
    verifyFoundation($staff->canAccessPanel($panel) && !$staff->isAdmin(), 'Staff panel access elevated isAdmin.');
    verifyFoundation(!Gate::forUser($staff)->allows('viewHorizon'), 'Staff can access Horizon.');
    echo "PASS: employee form creates staff through service, password hashing, audit, panel/Horizon boundaries\n";

    $product = M\Product::create(['name' => 'Sản phẩm thử', 'slug' => "foundation-$suffix", 'is_active' => true]);
    $variant = $product->variants()->create(['sku' => "F-$suffix", 'name' => 'Mặc định', 'price' => 50000, 'cost_price' => 12345]);
    $batch = M\InventoryBatch::create(['variant_id' => $variant->id, 'batch_code' => $suffix,
        'expiry_date' => '2028-01-01', 'import_price' => 11337]);
    Livewire::actingAs($staff);
    foreach ([R\BrandResource::class, R\CategoryResource::class, R\ProductResource::class,
        R\InventoryBatchResource::class, R\InventoryMovementResource::class] as $resource) {
        verifyFoundation($resource::canViewAny() && $resource::canCreate() === ($resource === R\InventoryBatchResource::class), 'Staff catalog write permission.');
        Livewire::test($resource::getPages()['index']->getPage());
    }
    foreach ([R\EmployeeResource::class, R\AuditLogResource::class,
        R\PostResource::class, R\BannerResource::class] as $resource) {
        verifyFoundation(!$resource::canViewAny() && !$resource::canCreate(), 'Staff can access privileged resource.');
    }
    verifyFoundation(!R\ProductResource::canEdit($product), 'Staff can edit product.');
    verifyFoundation(!array_key_exists('cost_price', $variant->toArray()), 'Serialized SKU leaks cost.');
    verifyFoundation(!array_key_exists('import_price', $batch->toArray()), 'Serialized batch leaks cost.');
    verifyFoundation(!array_key_exists('import_price', R\InventoryBatchResource::getEloquentQuery()->findOrFail($batch->id)->getAttributes()), 'Staff batch query fetches import price.');
    $stock = Livewire::test(R\InventoryBatchResource\Pages\ManageInventoryBatch::class);
    $stock->call('mountAction', 'move', [], ['table' => true, 'recordKey' => $batch->id]);
    verifyFoundation(!empty($stock->instance()->mountedActions), 'Staff cannot receive/export stock in phase 2.');
    $kernel = app(\Illuminate\Contracts\Http\Kernel::class);
    $response = $kernel->handle(\Illuminate\Http\Request::create("/admin/products/{$product->id}/edit"));
    verifyFoundation($response->getStatusCode() === 403, 'Staff direct product edit URL accepted.');
    $kernel->terminate(request(), $response);
    echo "PASS: staff catalog reads, stock operation mounts, no catalog edit URL, costs excluded from query/serialization\n";

    Auth::setUser($staff);
    $message = M\ContactMessage::create(['name' => 'Khách thử', 'phone' => '0901234567',
        'email' => 'private@example.test', 'message' => 'Nội dung riêng tư']);
    // Observer must record staff mutations, while PII values never enter changes.
    $message->update(['internal_note' => 'Ghi chú riêng tư']);
    $log = M\AuditLog::where('entity', 'contact_messages')->where('entity_id', (string) $message->id)->where('action', 'updated')->firstOrFail();
    verifyFoundation($log->user_id === $staff->id, 'Staff audit missing.');
    $json = json_encode($log->changes);
    verifyFoundation(!str_contains($json, '0901234567') && !str_contains($json, 'private@example.test') &&
        !str_contains($json, 'Ghi chú riêng tư'), 'Audit leaks PII.');
    Livewire::actingAs($admin);
    $contacts = Livewire::test(R\ContactMessageResource\Pages\ManageContactMessage::class);
    verifyFoundation(!str_contains($contacts->html(), '0901234567') && !str_contains($contacts->html(), 'private@example.test'), 'Contact list leaks PII.');
    $contacts->call('mountAction', 'edit', [], ['table' => true, 'recordKey' => $message->id]);
    verifyFoundation($contacts->instance()->mountedActions[0]['data']['phone'] === '0901234567', 'Authorized contact detail masked.');
    $accessCount = M\AuditLog::where('entity_id', (string) $message->id)->where('action', 'contact.contact_viewed')->count();
    $contacts->call('$refresh');
    verifyFoundation($accessCount === 1 && M\AuditLog::where('entity_id', (string) $message->id)
        ->where('action', 'contact.contact_viewed')->count() === 1, 'PII access logs duplicate on hydrate.');
    verifyFoundation(!Gate::allows('create', M\AuditLog::class) && !Gate::allows('update', $log), 'Audit CRUD policy open.');
    echo "PASS: staff audit redaction, masked contact list, full authorized detail, automatic access audit without hydrate duplicates\n";

    // Last active admin protection must work in the service, not only the button.
    M\User::where('role', 'admin')->where('id', '<>', $admin->id)->update(['is_active' => false]);
    $accountForm = Livewire::test(R\EmployeeResource\Pages\ManageEmployees::class);
    $accountForm->call('mountAction', 'edit', [], ['table' => true, 'recordKey' => $admin->id])
        ->set('mountedActions.0.data.role', 'staff')->set('mountedActions.0.data.current_password', $adminPassword)
        ->call('callMountedAction');
    verifyFoundation($accountForm->instance()->getErrorBag()->has('mountedActions.0.data.role'), 'Last admin error not visible on form.');
    try {
        app(AccountService::class)->saveEmployee($admin, ['name' => $admin->name, 'email' => $admin->email,
            'role' => 'staff', 'is_active' => true, 'current_password' => $adminPassword], $admin);
        throw new RuntimeException('Last active admin demoted.');
    } catch (ValidationException $error) { verifyFoundation(isset($error->errors()['role']), 'Wrong last admin error.'); }
    $staff->createToken('foundation-test');
    app(AccountService::class)->saveEmployee($admin, ['name' => $staff->name, 'email' => $staff->email,
        'role' => 'staff', 'is_active' => false, 'current_password' => $adminPassword], $staff);
    verifyFoundation($staff->tokens()->count() === 0, 'Disabled employee tokens not revoked.');
    $request = \Illuminate\Http\Request::create('/admin');
    $request->setUserResolver(fn () => $staff); // deliberately stale, still active in memory
    try {
        app(\App\Http\Middleware\EnsureBackofficeUser::class)->handle($request, fn () => response('unexpected'));
        throw new RuntimeException('Stale staff session was accepted.');
    } catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) { verifyFoundation($error->getStatusCode() === 403, 'Wrong disabled session error.'); }
    Livewire::actingAs($admin);
    app(AccountService::class)->saveEmployee($admin, ['name' => $staff->name, 'email' => $staff->email,
        'role' => 'staff', 'is_active' => true, 'current_password' => $adminPassword], $staff);
    $staff = $staff->fresh();
    try {
        app(AccountService::class)->saveEmployee($staff, ['current_password' => $password]);
        throw new RuntimeException('Staff managed accounts.');
    } catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) { verifyFoundation($error->getStatusCode() === 403, 'Wrong account policy error.'); }
    echo "PASS: last admin retained, account service denies staff, token revocation, stale session rejected on next request\n";

    Livewire::actingAs($staff);
    $newPassword = bin2hex(random_bytes(16));
    $staff->createToken('profile-test');
    $profile = Livewire::test(\App\Filament\Pages\EditProfile::class);
    $profile->set('data.password', $newPassword)->set('data.passwordConfirmation', $newPassword)
        ->set('data.currentPassword', 'wrong-password')->call('save');
    verifyFoundation($profile->instance()->getErrorBag()->has('data.currentPassword'), 'Password change accepted without current password.');
    $profile->set('data.currentPassword', $password)->call('save');
    verifyFoundation($profile->instance()->getErrorBag()->isEmpty(), 'Valid profile password change failed.');
    verifyFoundation(Hash::check($newPassword, $staff->fresh()->password) && $staff->tokens()->count() === 0, 'Password or token revocation failed.');
    verifyFoundation(M\AuditLog::where('action', 'account.password_changed')->where('entity_id', (string) $staff->id)->exists(), 'Self password change audit missing.');
    verifyFoundation(app()->getLocale() === 'vi' && str_contains(__('validation.required', ['attribute' => 'tên']), 'Vui lòng'), 'Vietnamese validation missing.');
    echo "PASS: staff changes own password with reauthentication, audit/token revocation, Vietnamese messages\n";
} catch (Throwable $error) {
    $failure = $error;
    fwrite(STDERR, get_class($error) . ': ' . $error->getMessage() . "\n" . $error->getTraceAsString() . "\n");
} finally {
    DB::rollBack();
    Auth::forgetGuards();
}
if (isset($failure)) { exit(1); }
echo "PASS: foundation fixtures rolled back\n";
