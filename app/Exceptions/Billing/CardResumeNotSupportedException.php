<?php

namespace App\Exceptions\Billing;

use Exception;

class CardResumeNotSupportedException extends Exception
{
    public function __construct(string $message = 'Reativação automática não é suportada para assinaturas de cartão de crédito. Peça ao salão para assinar novamente informando um novo cartão.')
    {
        parent::__construct($message);
    }
}
