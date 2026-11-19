<?php

namespace App\Http\Controllers;

use App\Services\GoogleCustomerAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Services\GoogleSetupProvider;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;

class GoogleLoginController extends Controller
{
    public function start(Request $request): RedirectResponse
    {
        $setup = $request->query('purpose') === 'password_setup';
        $driver = $this->driver($setup);
        $link = $request->boolean('link');
        $user = $request->user();
        $session = $request->session();
        $session->forget(['google_login', 'google_setup_grant']);
        if ($setup) {
            $subject = $user?->oauthAccounts()->where('provider', 'google')->value('provider_id');
            if (! config('services.google.password_setup') || ! $this->currentCustomer($request)
                || $user->password_status !== 'unset' || ! $subject) {
                return $this->back('/tai-khoan', ['security' => 'retry']);
            }
            $nonce = Str::random(48);
            $session->put('google_login', ['setup' => true, 'expires' => time() + 600,
                'user' => (string) $user->id, 'version' => (int) $user->auth_version,
                'subject' => $subject, 'nonce' => $nonce]);
            return $driver->with(['nonce' => $nonce, 'prompt' => 'select_account',
                'claims' => '{"id_token":{"auth_time":{"essential":true}}}'])->redirect()->header('Cache-Control', 'no-store');
        }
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
        if ($attempt['setup'] ?? false) {
            return $this->confirmSetup($request, $attempt);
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

    private function confirmSetup(Request $request, array $attempt): RedirectResponse
    {
        $user = $request->user();
        if (config('services.google.password_setup') && $this->currentCustomer($request) && $user->password_status === 'unset'
            && $attempt['user'] === (string) $user->id && $attempt['version'] === (int) $user->auth_version
            && $attempt['expires'] > time() && is_string($request->query('code'))) {
            try {
                $claims = $this->driver(true)->verifiedSetupClaims();
                if (GoogleSetupProvider::confirms($claims, $attempt, time())
                    && $user->oauthAccounts()->where('provider', 'google')->where('provider_id', $attempt['subject'])->exists()) {
                    $request->session()->put('google_setup_grant', [
                        'user' => $attempt['user'], 'subject' => $attempt['subject'],
                        'version' => $attempt['version'], 'expires' => time() + 300,
                    ]);
                    return $this->back('/tai-khoan', ['security' => 'verified']);
                }
            } catch (\Exception $e) {
                Log::warning('customer.google_setup_failed', ['error_type' => $e::class]);
            }
        }
        return $this->back('/tai-khoan', ['security' => 'retry']);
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

    private function driver(bool $setup = false): GoogleProvider
    {
        foreach (['client_id', 'client_secret', 'redirect'] as $key) {
            abort_unless(filled(config('services.google.'.$key)), 404);
        }

        return $setup ? Socialite::buildProvider(GoogleSetupProvider::class, config('services.google'))->enablePKCE()
            : Socialite::driver('google')->enablePKCE();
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
