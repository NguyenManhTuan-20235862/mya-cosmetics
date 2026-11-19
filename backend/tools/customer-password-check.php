<?php

use App\Models\User;
use App\Services\CustomerAccountService;
use App\Services\GoogleCustomerAccount;
use App\Notifications\CustomerPasswordChanged;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
set_exception_handler(static function (Throwable $error): void {
    fwrite(STDERR, 'FAIL: '.$error::class.' at '.basename($error->getFile()).':'.$error->getLine()."\n");
    exit(1);
});
$db = DB::selectOne('select current_database() as name')->name;
if (!preg_match('/^mya_(ci|auth_check_[a-f0-9]+)$/D', $db)) {
    throw new RuntimeException('Disposable database required.');
}
config(['session.driver' => 'array']);
Notification::fake();
$accounts = app(CustomerAccountService::class);
function check(bool $ok, string $label): void
{
    if (!$ok) {
        throw new RuntimeException($label);
    }
}
if (($argv[1] ?? '') === 'reset-worker') {
    $payload = json_decode(fgets(STDIN), true, flags: JSON_THROW_ON_ERROR);
    echo "ready\n";
    fgets(STDIN);
    try {
        $accounts->reset($payload);
        $user = User::where('email', $payload['email'])->firstOrFail();
        check(Notification::sent($user, CustomerPasswordChanged::class)->count() === 1, 'reset notification');
        exit(0);
    } catch (ValidationException) {
        exit(2);
    }
}
$request = Request::create('/api/v1/customer/oauth/google/callback', 'GET');
$request->setLaravelSession(new Store('fixture', new ArraySessionHandler(10)));
$suffix = bin2hex(random_bytes(10));
$email = 'oauth-'.$suffix.'@example.test';
$subject = 'test-'.$suffix;
$google = app(GoogleCustomerAccount::class);
try {
    check($google->complete($request, $subject, $email, 'OAuth test', null) === 'success', 'Google login');
    $user = User::where('email', $email)->firstOrFail();
    check($user->password === null && $user->password_status === 'unset' && $request->session()->get('customer_auth_version') === 1, 'new customer');
    check($google->complete($request, $subject, $email, 'OAuth test', null) === 'success', 'repeat login');
    check($google->complete($request, $subject.'other', $email, 'OAuth test', null) === 'link', 'email collision');
    // A Google-only customer has no current password to prove, so the authenticated route refuses.
    try {
        $accounts->password($request, $user, ['current_password' => 'anything', 'password' => bin2hex(random_bytes(20))]);
        throw new RuntimeException('password changed without a current password');
    } catch (ValidationException $e) {
        check(isset($e->errors()['current_password']), 'current password required');
    }
    // The first password is chosen through the emailed reset link, which proves control of the mailbox.
    $password = bin2hex(random_bytes(20));
    $token = Password::createToken($user);
    $accounts->reset(['email' => $email, 'token' => $token, 'password' => $password]);
    $user->refresh();
    $firstSet = $user->local_password_set_at;
    check($user->password_status === 'set' && $firstSet && $user->auth_version === 2, 'first password');
    try {
        $accounts->reset(['email' => $email, 'token' => $token, 'password' => $password.'x']);
        throw new RuntimeException('replayed reset link');
    } catch (ValidationException) {
        check(Hash::check($password, $user->refresh()->password) && $user->auth_version === 2, 'replay kept the password');
    }
    $accounts->login($request, ['email' => $email, 'password' => $password]);
    $accounts->password($request, $user, ['current_password' => $password, 'password' => bin2hex(random_bytes(20))]);
    check($user->refresh()->local_password_set_at === $firstSet && $user->auth_version === 3, 'change');

    $token = Password::createToken($user);
    $workers = [];
    for ($i = 0; $i < 2; $i++) {
        $proc = proc_open([PHP_BINARY, __FILE__, 'reset-worker'], [0 => ['pipe','r'], 1 => ['pipe','w'], 2 => STDERR], $pipes);
        $candidate = bin2hex(random_bytes(20));
        fwrite($pipes[0], json_encode(['email' => $email, 'token' => $token, 'password' => $candidate])."\n");
        check(trim((string) fgets($pipes[1])) === 'ready', 'worker bootstrap');
        $workers[] = [$proc, $pipes, $candidate];
    }
    foreach ($workers as [, $pipes]) {
        fwrite($pipes[0], "start\n");
        fclose($pipes[0]);
    }
    $codes = [];
    foreach ($workers as [$proc, $pipes, $candidate]) {
        fclose($pipes[1]);
        $code = proc_close($proc);
        $codes[] = $code;
        if ($code === 0) {
            check(Hash::check($candidate, $user->refresh()->password), 'winning password');
        }
    }
    sort($codes);
    check($codes === [0,2] && $user->refresh()->auth_version === 4 && $user->local_password_set_at === $firstSet, 'atomic reset');
    $user->forceFill(['password_status' => 'unknown', 'local_password_set_at' => null])->save();
    foreach ($workers as [, , $candidate]) {
        if (Hash::check($candidate, $user->password)) {
            $accounts->login($request, ['email' => $email, 'password' => $candidate]);
        }
    }
    check($user->refresh()->password_status === 'set' && $user->local_password_set_at === null, 'historical password');
    echo "PASS: Google identity, first password by email link, version rotation, legacy login and concurrent reset.\n";
} finally {
    if (isset($user)) {
        DB::table('audit_logs')->where('entity', 'users')->where('entity_id', (string) $user->id)->delete();
        Password::deleteToken($user);
        $user->delete();
    }
}
