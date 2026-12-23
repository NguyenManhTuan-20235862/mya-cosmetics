<?php
namespace App\Services;

use Symfony\Component\HttpKernel\Exception\HttpException;

final class StoreOwnedWrites
{
    public static function enabled(): bool
    {
        return filter_var(config('store-integration.enabled', false), FILTER_VALIDATE_BOOLEAN);
    }

    public static function assertLocal(string $area): void
    {
        if (self::enabled()) {
            throw new HttpException(409, 'STORE_OWNED_WRITE_BLOCKED: ' . $area . ' is managed by Store.');
        }
    }

    public static function assertFields(array $fields, array $allowed): void
    {
        if (self::enabled() && ($allowed === [] || array_diff($fields, array_merge($allowed, ['updated_at'])))) {
            self::assertLocal('catalog/operations');
        }
    }
}
