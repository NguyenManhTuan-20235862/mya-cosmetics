<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\VerifyCustomerEmail;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CustomerAccountService
{
    public function __construct(
        private readonly StorefrontSession $session,
        private readonly AuditService $audit,
    ) {}

    public function register(Request $r, array $v): User
    {
        $u = DB::transaction(function () use ($r, $v) {
            $u = (new User)->forceFill(['name' => trim($v['name']), 'email' => strtolower(trim($v['email'])), 'password' => $v['password'], 'password_status' => 'set', 'local_password_set_at' => now(), 'role' => 'customer', 'is_active' => true]);
            $u->save();
            $u->refresh();
            $this->signIn($r, $u);

            return $u;
        });
        $u->sendEmailVerificationNotification();

        return $u;
    }

    /** Confirms a link from VerifyCustomerEmail. Works without a login so the link opens on any device. */
    public function verifyEmail(array $v): User
    {
        $invalid = fn () => ValidationException::withMessages(['email' => 'Liên kết xác minh không hợp lệ hoặc đã hết hạn.']);
        $expires = (int) $v['expires'];
        if (! hash_equals(VerifyCustomerEmail::signature((string) $v['id'], (string) $v['hash'], $expires), (string) $v['signature']) || $expires < now()->getTimestamp()) {
            throw $invalid();
        }

        return DB::transaction(function () use ($v, $invalid) {
            $u = User::whereKey($v['id'])->where('role', 'customer')->where('is_active', true)->lockForUpdate()->first();
            if (! $u || ! hash_equals(sha1($u->getEmailForVerification()), (string) $v['hash'])) {
                throw $invalid();
            }
            if (! $u->hasVerifiedEmail()) {
                $u->markEmailAsVerified();
                event(new Verified($u));
                $this->audit->record($u, 'account.email_verified', $u);
            }

            return $u;
        });
    }

    public function resendVerification(User $u): bool
    {
        if ($u->hasVerifiedEmail()) {
            return false;
        }
        $u->sendEmailVerificationNotification();

        return true;
    }

    public function login(Request $r, array $v): User
    {
        $u = User::whereRaw('lower(email)=?', [strtolower(trim($v['email']))])->first();
        if (! $u || $u->password === null || ! Hash::check($v['password'], $u->password) || ! $u->is_active || $u->role !== 'customer') {
            throw ValidationException::withMessages(['credentials' => 'Email hoặc mật khẩu không đúng.']);
        }
        if ($u->password_status === 'unknown') {
            User::whereKey($u->id)->where('auth_version', $u->auth_version)
                ->where('password_status', 'unknown')->update(['password_status' => 'set']);
            $u->password_status = 'set';
        }
        $this->signIn($r, $u);
        $r->session()->put('customer_password_login_at', time());

        return $u;
    }

    public function signIn(Request $r, User $u): void
    {
        $guard = Auth::guard('web');
        $guard->login($u);
        try {
            $this->session->merge($r, $u);
        } catch (\Throwable $e) {
            Auth::guard('web')->logout();
            throw $e;
        }
        $r->session()->regenerate();
        $r->session()->forget('customer_password_login_at');
        $r->session()->forget(['google_setup_grant', 'google_login']);
        $r->session()->put('customer_auth_version', (int) $u->auth_version);
    }

    public function updateProfile(User $u, array $v): User
    {
        $u->fill($v)->save();

        return $u;
    }

    public function password(Request $r, User $u, array $v, bool $setup = false): void
    {
        $fresh = DB::transaction(function () use ($r, $u, $v, $setup) {
            $fresh = User::lockForUpdate()->findOrFail($u->id);
            abort_unless($fresh->role === 'customer' && $fresh->is_active
                && $r->session()->get('customer_auth_version') === (int) $fresh->auth_version, 401);
            if ($setup) {
                $grant = $r->session()->pull('google_setup_grant');
                abort_unless(config('services.google.password_setup') && $fresh->password_status === 'unset'
                    && ($grant['user'] ?? null) === (string) $fresh->id
                    && $grant['version'] === (int) $fresh->auth_version && $grant['expires'] > time()
                    && $fresh->oauthAccounts()->where('provider', 'google')->where('provider_id', $grant['subject'])->exists(), 403);
            } elseif ($fresh->password_status !== 'set' || ! Hash::check($v['current_password'], $fresh->password)) {
                throw ValidationException::withMessages(['current_password' => 'Mật khẩu hiện tại chưa đúng.']);
            }
            $this->writePassword($fresh, $v['password'], $setup ? 'account.password_setup' : 'account.password_changed');
            return $fresh;
        });
        Auth::guard('web')->setUser($fresh);
        $r->session()->regenerate();
        $r->session()->forget(['google_login', 'google_pending_link', 'customer_password_login_at']);
        $r->session()->put('customer_auth_version', (int) $fresh->auth_version);
    }

    private function writePassword(User $user, string $password, string $event): void
    {
        if ($user->password_status === 'unset') {
            $user->local_password_set_at = now();
        }
        $user->forceFill(['password' => $password, 'password_status' => 'set',
            'remember_token' => Str::random(60), 'auth_version' => $user->auth_version + 1])->save();
        $user->tokens()->delete();
        $this->audit->record($user, $event, $user, ['fields' => ['password']]);
        $user->notify(new \App\Notifications\CustomerPasswordChanged);
    }

    public function forgot(array $v): void
    {
        $u = User::where('email', $v['email'])->where('role', 'customer')->where('is_active', true)->first();
        if ($u) {
            Password::sendResetLink(['email' => $u->email]);
        }
    }

    public function reset(array $v): void
    {
        DB::transaction(function () use ($v) {
            $user = User::where('email', $v['email'])->where('role', 'customer')
                ->where('is_active', true)->lockForUpdate()->first();
            if ($user) {
                $status = Password::reset($v, function (User $verified, string $password) use ($user) {
                    abort_unless($verified->is($user), 422);
                    $this->writePassword($user, $password, 'account.password_reset');
                });
                if ($status === Password::PASSWORD_RESET) {
                    return;
                }
            }
            throw ValidationException::withMessages(['email' => 'Liên kết không hợp lệ hoặc đã hết hạn.']);
        });
    }
}
