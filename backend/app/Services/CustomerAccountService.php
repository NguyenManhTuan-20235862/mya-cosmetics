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
            $u = (new User)->forceFill(['name' => trim($v['name']), 'email' => strtolower(trim($v['email'])), 'password' => $v['password'], 'role' => 'customer', 'is_active' => true]);
            $u->save();
            Auth::guard('web')->login($u);
            try {
                $this->session->merge($r, $u);
            } catch (\Throwable $e) {
                Auth::guard('web')->logout();
                throw $e;
            }

            return $u;
        });
        $r->session()->regenerate();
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
        if (! $u || ! Hash::check($v['password'], $u->password) || ! $u->is_active || $u->role !== 'customer') {
            throw ValidationException::withMessages(['credentials' => 'Email hoặc mật khẩu không đúng.']);
        }
        Auth::guard('web')->login($u);
        try {
            $this->session->merge($r, $u);
        } catch (\Throwable $e) {
            Auth::guard('web')->logout();
            throw $e;
        }
        $r->session()->regenerate();

        return $u;
    }

    public function updateProfile(User $u, array $v): User
    {
        $u->fill($v)->save();

        return $u;
    }

    public function password(Request $r, User $u, array $v): void
    {
        DB::transaction(function () use ($u, $v) {
            $fresh = User::lockForUpdate()->findOrFail($u->id);
            if (! Hash::check($v['current_password'], $fresh->password)) {
                throw ValidationException::withMessages(['current_password' => 'Mật khẩu hiện tại chưa đúng.']);
            }
            $fresh->forceFill(['password' => $v['password'], 'remember_token' => Str::random(60)])->save();
            $fresh->tokens()->delete();
            $this->audit->record($fresh, 'account.password_changed', $fresh, ['fields' => ['password']]);
            Auth::guard('web')->setUser($fresh);
        });
        $r->session()->regenerate();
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
        abort_unless(User::where('email', $v['email'])->where('role', 'customer')->where('is_active', true)->exists(), 422, 'Liên kết không hợp lệ.');
        $status = Password::reset($v, function (User $u, string $password) {
            DB::transaction(function () use ($u, $password) {
                $fresh = User::lockForUpdate()->findOrFail($u->id);
                abort_unless($fresh->is_active && $fresh->role === 'customer', 422);
                $fresh->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                $fresh->tokens()->delete();
                $this->audit->record($fresh, 'account.password_reset', $fresh, ['fields' => ['password']]);
            });
        });
        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => 'Liên kết không hợp lệ hoặc đã hết hạn.']);
        }
    }
}
