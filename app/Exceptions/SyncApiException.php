<?php

namespace App\Exceptions;

use RuntimeException;

class SyncApiException extends RuntimeException
{
    public function __construct(
        public string $title,
        string $detail,
        public int $status = 422
    ) {
        parent::__construct($detail);
    }
}
