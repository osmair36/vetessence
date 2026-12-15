<?php

namespace App\Services\Portal;

class OtpRequestResult
{
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_RATE_LIMITED = 'rate_limited';
    public const STATUS_DELIVERY_FAILED = 'delivery_failed';

    public function __construct(
        public readonly string $status,
        public readonly string $message,
        public readonly ?string $maskedPhone = null,
        public readonly int $retryAfterSeconds = 0,
    ) {}

    public function isAccepted(): bool
    {
        return $this->status === self::STATUS_ACCEPTED;
    }

    public function isRateLimited(): bool
    {
        return $this->status === self::STATUS_RATE_LIMITED;
    }

    public function isDeliveryFailed(): bool
    {
        return $this->status === self::STATUS_DELIVERY_FAILED;
    }
}
