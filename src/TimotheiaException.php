<?php
declare(strict_types=1);
namespace Timotheia;

/** Machine-readable error: code + message (+ HTTP status when the server answered). */
final class TimotheiaException extends \RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 0,
    ) { parent::__construct($message); }
}
