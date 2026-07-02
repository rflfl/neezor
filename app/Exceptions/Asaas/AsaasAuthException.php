<?php

namespace App\Exceptions\Asaas;

use RuntimeException;
use Throwable;

class AsaasAuthException extends RuntimeException
{
    public function __construct(
        string $message = 'Asaas authentication failed.',
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 401, $previous);
    }
}
