<?php

namespace App\Http\Controllers;

use App\Services\GoogleCustomerAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;

class GoogleLoginController extends Controller
{
    public function start(Request $request): RedirectResponse
    {
        if (! $this->configured()) {
            return $this->back('/tai-khoan/dang-nhap', ['oauth' => 'error']);
        }
        $driver = $this->driver();
        $link = $request->boolean('link');
        $user = $request->user();
        $session = $request->session();
        $session->forget('google_login');
        if ($link && ! $this->canLink($request)) {
            return $this->back('/tai-khoan/dang-nhap', ['oauth' => 'error']);
        }
        if (! $link && $user) {
            return $this->back('/tai-khoan');
        }
        $request->session()->put('google_login', [
            'expires' => time() + 600,
            'expected_subject' => $link ? $session->get('google_pending_link.subject') : null,
            'link_user' => $link ? (string) $user->id : null,
            'return' => $this->returnPath($request->query('return')),
        ]);

        return $driver->redirect()->header('Cache-Control', 'no-store');
    }

    public function callback(Request $request, GoogleCustomerAccount $accounts): RedirectResponse
    {
        $attempt = $request->session()->pull('google_login');
        if (! $this->configured()) {
            return $this->back('/tai-khoan/dang-nhap', ['oauth' => 'error']);
        }
        $driver = $this->driver();
        $destination = $attempt['return'] ?? '/tai-khoan';
        $linkUser = $attempt['link_user'] ?? null;
        $result = 'error';
        try {
            if ($attempt && $attempt['expires'] >= time() && is_string($request->query('code'))
                && $linkUser === ($request->user() ? (string) $request->user()->id : null)
                && ($linkUser === null || $this->canLink($request))) {
                $profile = $driver->user();
                $subject = $profile->getId();
                $email = strtolower(trim((string) $profile->getEmail()));
                if (is_string($subject) && preg_match('/^[\x21-\x7e]{1,150}$/D', $subject)
                    && strlen($email) <= 255 && filter_var($email, FILTER_VALIDATE_EMAIL)
                    && ($profile->getRaw()['email_verified'] ?? false) === true) {
                    if ($linkUser !== null) {
                        $pending = $request->session()->pull('google_pending_link');
                        if ($pending['subject'] !== $subject || $attempt['expected_subject'] !== $subject) {
                            return $this->back('/tai-khoan/dang-nhap', ['oauth' => 'error']);
                        }
                    }
                    $result = $accounts->complete($request, $subject, $email, (string) $profile->getName(), $linkUser);
                }
            }
        } catch (\Exception $error) {
            // Provider HTTP exceptions can contain authorization codes or tokens.
            Log::warning('customer.google_login_failed', ['error_type' => $error::class]);
        }

        return $result === 'success'
            ? $this->back($destination)
            : $this->back('/tai-khoan/dang-nhap', [
                'oauth' => $result === 'error' && $linkUser !== null && $this->canLink($request) ? 'link-error' : $result,
                'return' => $destination,
            ]);
    }

    private function currentCustomer(Request $request): bool
    {
        $user = $request->user();
        return $user && $user->is_active && $user->role === 'customer'
            && $request->session()->get('customer_auth_version') === (int) $user->auth_version;
    }

    private function canLink(Request $request): bool
    {
        $pending = $request->session()->get('google_pending_link');
        return $this->currentCustomer($request) && ($pending['user'] ?? null) === (string) $request->user()->id
            && $pending['version'] === (int) $request->user()->auth_version && $pending['expires'] > time()
            && $request->session()->get('customer_password_login_at', 0) >= time() - 600;
    }

    private function configured(): bool
    {
        foreach (['client_id', 'client_secret', 'redirect'] as $key) {
            if (! filled(config('services.google.'.$key))) {
                return false;
            }
        }

        return true;
    }

    private function driver(): GoogleProvider
    {
        return Socialite::driver('google')->enablePKCE();
    }

    private function returnPath(mixed $value): string
    {
        return is_string($value) && preg_match(
            '~^/(?:dat-hang|products/[a-z0-9]+(?:-[a-z0-9]+)*|tai-khoan(?:/(?:dia-chi|yeu-thich|don-hang(?:/[0-9a-fA-F-]{36})?))?)$~D',
            $value
        ) ? $value : '/tai-khoan';
    }

    private function back(string $path, array $query = []): RedirectResponse
    {
        return redirect()->away(rtrim(config('app.frontend_url'), '/').$path.($query ? '?'.http_build_query($query) : ''))
            ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }
}
