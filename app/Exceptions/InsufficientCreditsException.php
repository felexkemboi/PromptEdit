<?php

namespace App\Exceptions;

class InsufficientCreditsException extends \DomainException
{
    public function __construct(string $message = 'You do not have enough credits for this generation.')
    {
        parent::__construct($message);
    }
}
