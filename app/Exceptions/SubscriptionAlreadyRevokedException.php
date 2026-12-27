<?php

namespace App\Exceptions;

use RuntimeException;

class SubscriptionAlreadyRevokedException extends RuntimeException
{
    public function __construct(string $message = 'La suscripción ya se encuentra revocada.')
    {
        parent::__construct($message, 409);
    }
}
