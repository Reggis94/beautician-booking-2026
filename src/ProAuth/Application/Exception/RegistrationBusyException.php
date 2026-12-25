<?php

namespace App\ProAuth\Application\Exception;

final class RegistrationBusyException extends \RuntimeException
{
    public function __construct(\Throwable $previous)
    {
        parent::__construct('Registration is temporarily busy. Please try again.', 0, $previous);
    }
}
