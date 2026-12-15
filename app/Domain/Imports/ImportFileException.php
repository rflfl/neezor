<?php

namespace App\Domain\Imports;

use Symfony\Component\HttpKernel\Exception\HttpException;

final class ImportFileException extends HttpException
{
    public function __construct(public readonly string $errorCode)
    {
        parent::__construct(422, $errorCode);
    }
}
