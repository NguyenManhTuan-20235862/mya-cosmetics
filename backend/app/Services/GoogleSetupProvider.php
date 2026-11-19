<?php

namespace App\Services;

use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\InvalidStateException;

class GoogleSetupProvider extends GoogleProvider
{
    public function verifiedSetupClaims(): array
    {
        if ($this->hasInvalidState()) {
            throw new InvalidStateException;
        }
        $response = $this->getAccessTokenResponse($this->getCode());
        if (! is_string($response['id_token'] ?? null)) {
            throw new \UnexpectedValueException('Missing ID token');
        }
        // The Socialite Google provider verifies the signature, issuer and audience.
        return $this->getUserFromJwtToken($response['id_token']);
    }

    public static function confirms(array $claims, array $attempt, int $now): bool
    {
        return is_string($claims['nonce'] ?? null) && hash_equals($attempt['nonce'], $claims['nonce'])
            && ($claims['sub'] ?? null) === $attempt['subject']
            && is_int($claims['exp'] ?? null) && $claims['exp'] > $now
            && is_int($claims['auth_time'] ?? null)
            && $claims['auth_time'] >= $now - 300 && $claims['auth_time'] <= $now;
    }
}
