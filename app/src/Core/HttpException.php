<?php
namespace MLMS\Core;
use RuntimeException;
final class HttpException extends RuntimeException {
    public function __construct(string $message,public readonly int $status) { parent::__construct($message); }
}
