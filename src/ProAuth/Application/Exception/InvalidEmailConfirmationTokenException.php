<?php

namespace App\ProAuth\Application\Exception;

final class InvalidEmailConfirmationTokenException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('The email confirmation token is invalid.');
    }
}
