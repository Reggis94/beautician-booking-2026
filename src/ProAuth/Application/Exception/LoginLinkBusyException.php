<?php

namespace App\ProAuth\Application\Exception;

final class LoginLinkBusyException extends \RuntimeException
{
    public function __construct(\Throwable $previous)
    {
        parent::__construct('Login link requests are temporarily busy.', 0, $previous);
    }
}
