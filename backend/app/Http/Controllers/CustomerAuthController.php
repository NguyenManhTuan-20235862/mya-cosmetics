<?php

namespace App\Http\Controllers;

use App\Http\Requests\ResetCustomerPasswordRequest;
use App\Http\Requests\ForgotCustomerPasswordRequest;
use App\Http\Requests\ChangeCustomerPasswordRequest;
use App\Http\Requests\UpdateCustomerProfileRequest;
use App\Http\Requests\LoginCustomerRequest;
use App\Http\Requests\RegisterCustomerRequest;
use App\Http\Requests\VerifyCustomerEmailRequest;
use App\Models\User;
use App\Services\CustomerAccountService;
use App\Services\StorefrontSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CustomerAuthController extends Controller
{
    public function __construct(
        private readonly StorefrontSession $session,
        private readonly CustomerAccountService $accounts,
    ) {}

    private function profile(User $u): array
    {
        return ['id' => (string) $u->id, 'name' => $u->name, 'email' => $u->email, 'phone' => $u->phone, 'email_verified' => $u->hasVerifiedEmail()];
    }

    public function me(Request $r)
    {
        $u = $this->session->customer($r);
        if (! $u) {
            return ['data' => null];
        }
        $u->loadCount(['orders', 'addresses', 'wishlistProducts']);

        $methods = $u->oauthAccounts()->pluck('provider')->all();
        if ($u->password_status === 'set') {
            $methods[] = 'password';
        }
        $grant = $r->session()->get('google_setup_grant');
        return ['data' => $this->profile($u) + ['password_status' => $u->password_status, 'login_methods' => $methods,
            'google_setup_enabled' => (bool) config('services.google.password_setup'),
            'google_setup_verified' => ($grant['user'] ?? null) === (string) $u->id
                && $grant['version'] === (int) $u->auth_version && $grant['expires'] > time(),
            'orders_count' => (int) $u->orders_count, 'addresses_count' => (int) $u->addresses_count, 'wishlist_count' => (int) $u->wishlist_products_count]];
    }

    public function register(RegisterCustomerRequest $r)
    {
        $u = $this->accounts->register($r, $r->validated());

        return response()->json(['data' => $this->profile($u)], 201);
    }

    public function login(LoginCustomerRequest $r)
    {
        $u = $this->accounts->login($r, $r->validated());

        return ['data' => $this->profile($u)];
    }

    public function logout(Request $r)
    {
        $this->session->customer($r, true);
        Auth::guard('web')->logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();
        // The guest cart/order key must not outlive the signed-in session on a shared device.
        $this->session->forgetGuest($r);

        return response()->noContent();
    }

    public function updateProfile(UpdateCustomerProfileRequest $r)
    {
        $u = $this->accounts->updateProfile($this->session->customer($r, true), $r->validated());

        return ['data' => $this->profile($u)];
    }

    public function password(ChangeCustomerPasswordRequest $r)
    {
        $this->accounts->password($r, $this->session->customer($r, true), $r->validated());

        return response()->noContent();
    }

    public function setup(\App\Http\Requests\SetupCustomerPasswordRequest $r)
    {
        $this->accounts->password($r, $this->session->customer($r, true), $r->validated(), true);
        return response()->noContent();
    }

    public function forgot(ForgotCustomerPasswordRequest $r)
    {
        $this->accounts->forgot($r->validated());

        return ['message' => 'Nếu email thuộc tài khoản hợp lệ, hướng dẫn đặt lại mật khẩu sẽ được gửi.'];
    }

    public function reset(ResetCustomerPasswordRequest $r)
    {
        $this->accounts->reset($r->validated());

        return ['message' => 'Đã đặt lại mật khẩu. Vui lòng đăng nhập.'];
    }

    public function verify(VerifyCustomerEmailRequest $r)
    {
        $this->accounts->verifyEmail($r->validated());

        return ['message' => 'Email đã được xác minh.', 'data' => ['email_verified' => true]];
    }

    public function resendVerification(Request $r)
    {
        $sent = $this->accounts->resendVerification($this->session->customer($r, true));

        return ['message' => $sent ? 'Đã gửi lại email xác minh. Hãy kiểm tra hộp thư (cả mục Spam).' : 'Email đã được xác minh.', 'data' => ['email_verified' => ! $sent]];
    }
}
