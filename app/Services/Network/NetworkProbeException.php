<?php

namespace App\Services\Network;

use RuntimeException;

class NetworkProbeException extends RuntimeException
{
    public const CONNECTION = 'connection';

    public const AUTH = 'auth';

    public const PROTOCOL = 'protocol';

    public function __construct(string $message, public readonly string $reason = self::PROTOCOL)
    {
        parent::__construct($message);
    }
}
