<?php

namespace App\Domain\Imports;

use Symfony\Component\HttpKernel\Exception\HttpException;

final class ImportOperationException extends HttpException
{
    public function __construct(public readonly string $errorCode, int $status)
    {
        parent::__construct($status, $errorCode);
    }
}
