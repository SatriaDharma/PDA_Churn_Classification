<?php

namespace App\Services\Ml;

use RuntimeException;

/** Kegagalan saat memanggil layanan ML (tidak terjangkau, ditolak, atau galat di sisi Python). */
class MlServiceException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 0)
    {
        parent::__construct($message);
    }

    public function isBusy(): bool
    {
        return $this->status === 409;
    }

    public function isNotFound(): bool
    {
        return $this->status === 404;
    }
}
