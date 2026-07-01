<?php

namespace App\Exceptions\Asaas;

use RuntimeException;
use Throwable;

class AsaasNotFoundException extends RuntimeException
{
    public function __construct(
        string $message = 'Asaas resource not found.',
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 404, $previous);
    }
}
