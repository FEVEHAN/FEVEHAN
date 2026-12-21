<?php

namespace App\Domain\Marketplace;

use RuntimeException;

class MarketplaceException extends RuntimeException
{
    public static function notConnected(string $channel): self
    {
        return new self(__(':channel bağlantısı henüz kurulmadı; sözleşme ve API anahtarları gelince eklenir.', ['channel' => (string) config('marketplace.channels.'.$channel, $channel)]));
    }

    public static function refused(string $reason): self
    {
        return new self($reason);
    }
}
