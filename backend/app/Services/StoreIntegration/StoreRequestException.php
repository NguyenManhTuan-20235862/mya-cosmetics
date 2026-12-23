<?php
namespace App\Services\StoreIntegration;

final class StoreRequestException extends \RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $problemCode,
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct('Store integration: '.$problemCode);
    }
}
