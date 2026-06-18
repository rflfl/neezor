<?php

namespace App\Exceptions\Billing;

use Exception;

class PlanArchivedException extends Exception
{
    public function __construct(string $message = 'Cannot assign an archived plan.')
    {
        parent::__construct($message);
    }
}
