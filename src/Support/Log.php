<?php

namespace EasyTransac\Commerce\Support;

use EasyTransac\Core\LogSanitizer;

/**
 * Writes to the platform logger with card data, IBANs and keys masked.
 */
final class Log
{
    /** @var callable(string $level, string $message): void */
    private $writer;
    /** @var bool */
    private $debug;

    public function __construct(callable $writer, bool $debug = false)
    {
        $this->writer = $writer;
        $this->debug = $debug;
    }

    public function info(string $message, array $context = []): void
    {
        $this->write('info', $message, $context);
    }

    public function warning(string $message, array $context = []): void
    {
        $this->write('warning', $message, $context);
    }

    public function error(string $message, array $context = []): void
    {
        $this->write('error', $message, $context);
    }

    public function debug(string $message, array $context = []): void
    {
        if ($this->debug) {
            $this->write('debug', $message, $context);
        }
    }

    private function write(string $level, string $message, array $context): void
    {
        $line = LogSanitizer::sanitize($message);
        if ($context) {
            $line .= ' ' . json_encode(LogSanitizer::sanitize($context), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        ($this->writer)($level, $line);
    }
}
