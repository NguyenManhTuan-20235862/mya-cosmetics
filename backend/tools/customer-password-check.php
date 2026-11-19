<?php

use App\Models\User;
use App\Services\CustomerAccountService;
use App\Services\GoogleCustomerAccount;
use App\Services\GoogleSetupProvider;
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
config(['services.google.password_setup' => true, 'session.driver' => 'array']);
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
$request = Request::create('/api/v1/customer/password/setup', 'POST');
$request->setLaravelSession(new Store('fixture', new ArraySessionHandler(10)));
$suffix = bin2hex(random_bytes(10));
$email = 'oauth-'.$suffix.'@example.test';
$subject = 'test-'.$suffix;
$google = app(GoogleCustomerAccount::class);
$now = time();
$claims = ['sub' => $subject, 'nonce' => $suffix, 'exp' => $now + 60, 'auth_time' => $now];
$attempt = ['subject' => $subject, 'nonce' => $suffix];
check(GoogleSetupProvider::confirms($claims, $attempt, $now), 'recent claims');
foreach ([['auth_time' => $now - 301], ['auth_time' => null], ['nonce' => 'other'], ['exp' => $now], ['sub' => 'other']] as $invalid) {
    check(!GoogleSetupProvider::confirms($invalid + $claims, $attempt, $now), 'invalid claims accepted');
}
try {
    check($google->complete($request, $subject, $email, 'OAuth test', null) === 'success', 'Google login');
    $user = User::where('email', $email)->firstOrFail();
    check($user->password === null && $user->password_status === 'unset' && $request->session()->get('customer_auth_version') === 1, 'new customer');
    check($google->complete($request, $subject, $email, 'OAuth test', null) === 'success', 'repeat login');
    check($google->complete($request, $subject.'other', $email, 'OAuth test', null) === 'link', 'email collision');
    $password = bin2hex(random_bytes(20));
    $request->session()->put('google_setup_grant', ['user' => (string) $user->id, 'subject' => $subject, 'version' => 1, 'expires' => time() + 60]);
    $accounts->password($request, $user, ['password' => $password], true);
    $user->refresh();
    $firstSet = $user->local_password_set_at;
    check($user->password_status === 'set' && $firstSet && $request->session()->get('customer_auth_version') === 2, 'setup');
    try {
        $accounts->password($request, $user, ['password' => $password], true);
        throw new RuntimeException('replayed setup');
    } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
        check($e->getStatusCode() === 403, 'setup replay status');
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
    echo "PASS: Google identity, setup proof, version rotation, legacy login and concurrent reset.\n";
} finally {
    if (isset($user)) {
        DB::table('audit_logs')->where('entity', 'users')->where('entity_id', (string) $user->id)->delete();
        Password::deleteToken($user);
        $user->delete();
    }
}
