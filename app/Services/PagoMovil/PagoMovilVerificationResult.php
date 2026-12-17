<?php

namespace App\Services\PagoMovil;

/**
 * Resultado estandarizado devuelto por cualquier verificador de Pago Móvil (manual o API bancaria).
 */
class PagoMovilVerificationResult
{
    public const STATUS_PENDING_MANUAL = 'pending_manual';
    public const STATUS_VERIFIED = 'verified';
    public const STATUS_REJECTED = 'rejected';

    public function __construct(
        public readonly string $status,
        public readonly string $driver,
        public readonly string $message,
        public readonly array $payload = [],
    ) {
    }

    public static function pendingManual(string $driver, string $message, array $payload = []): self
    {
        return new self(self::STATUS_PENDING_MANUAL, $driver, $message, $payload);
    }

    public static function verified(string $driver, string $message, array $payload = []): self
    {
        return new self(self::STATUS_VERIFIED, $driver, $message, $payload);
    }

    public static function rejected(string $driver, string $message, array $payload = []): self
    {
        return new self(self::STATUS_REJECTED, $driver, $message, $payload);
    }
}
