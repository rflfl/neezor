<?php

namespace App\Exceptions\Billing;

use Exception;

class OrganizationSuspendedException extends Exception
{
    public function __construct(string $message = 'Organization is suspended.')
    {
        parent::__construct($message);
    }
}
