<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserOauthAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GoogleCustomerAccount
{
    public function __construct(private readonly CustomerAccountService $accounts) {}

    public function complete(Request $request, string $subject, string $email, string $name, ?string $linkUser): string
    {
        return DB::transaction(function () use ($request, $subject, $email, $name, $linkUser) {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?,0))', ['google:'.$subject]);
            $identity = UserOauthAccount::where('provider', 'google')->where('provider_id', $subject)->first();
            $customer = $identity
                ? User::lockForUpdate()->findOrFail($identity->user_id)
                : User::where('email', $email)->lockForUpdate()->first();

            if ($customer && (! $customer->is_active || $customer->role !== 'customer')) {
                return 'blocked';
            }
            if ($linkUser !== null) {
                if (! $customer || $request->session()->get('customer_auth_version') !== (int) $customer->auth_version || (string) $customer->id !== $linkUser || strcasecmp($customer->email, $email) !== 0) {
                    return 'error';
                }
                if (! $identity) {
                    if ($customer->oauthAccounts()->where('provider', 'google')->exists()) {
                        return 'error';
                    }
                    $customer->oauthAccounts()->create(['provider' => 'google', 'provider_id' => $subject]);
                }

                return 'success';
            }
            if ($customer && ! $identity) {
                $request->session()->put('google_pending_link', [
                    'subject' => $subject, 'user' => (string) $customer->id,
                    'version' => (int) $customer->auth_version, 'expires' => time() + 600,
                ]);
                return 'link';
            }
            if (! $customer) {
                if (! config('services.google.password_setup')) {
                    return 'error';
                }
                $customer = (new User)->forceFill([
                    'name' => Str::substr(trim($name) ?: 'Khách hàng', 0, 150),
                    'email' => $email,
                    'password' => null,
                    'auth_version' => 1,
                    'password_status' => 'unset',
                    'role' => 'customer',
                    'is_active' => true,
                    // Google is authoritative for Gmail. Other addresses can be verified by Mya.
                    'email_verified_at' => str_ends_with($email, '@gmail.com') ? now() : null,
                ]);
                $customer->save();
                $customer->oauthAccounts()->create(['provider' => 'google', 'provider_id' => $subject]);
            }
            $this->accounts->signIn($request, $customer);

            return 'success';
        });
    }
}
