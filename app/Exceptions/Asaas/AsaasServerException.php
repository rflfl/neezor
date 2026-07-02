<?php

namespace App\Exceptions\Asaas;

use RuntimeException;
use Throwable;

class AsaasServerException extends RuntimeException
{
    public function __construct(
        string $message = 'Asaas server error.',
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 502, $previous);
    }
}
