<?php

namespace App\Exceptions\Billing;

use RuntimeException;
use Throwable;

/**
 * Thrown by the Asaas billing layer when Asaas rejects the request payload
 * (typically a 400 or 422 from the Asaas API — e.g. invalid CPF/CNPJ format,
 * missing required field, business rule violation). The exception carries the
 * structured Asaas error list so the controller can surface it to the
 * front-end as a 422 validation response.
 */
class AsaasValidationException extends RuntimeException
{
    /**
     * @param  array<int, array<string, mixed>>  $errors
     */
    public function __construct(
        string $message = 'Asaas rejected the request payload.',
        public readonly array $errors = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 422, $previous);
    }
}
