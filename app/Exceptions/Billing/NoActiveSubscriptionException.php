<?php

namespace App\Exceptions\Billing;

use Exception;

class NoActiveSubscriptionException extends Exception
{
    public function __construct(string $message = 'No active subscription found.')
    {
        parent::__construct($message);
    }
}
