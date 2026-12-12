<?php

namespace App;

class Logger
{
    public const LEVELS = ['debug' => 0, 'info' => 1, 'warning' => 2, 'error' => 3];

    private static ?Logger $current = null;

    public function __construct(private string $path, private string $minimum, private string $requestId)
    {
    }

    public static function setCurrent(Logger $logger): void
    {
        self::$current = $logger;
    }

    public static function current(): ?Logger
    {
        return self::$current;
    }

    public function debug(string $event, array $context = []): void
    {
        $this->write('debug', $event, $context);
    }

    public function info(string $event, array $context = []): void
    {
        $this->write('info', $event, $context);
    }

    public function warning(string $event, array $context = []): void
    {
        $this->write('warning', $event, $context);
    }

    public function error(string $event, array $context = []): void
    {
        $this->write('error', $event, $context);
    }

    private function write(string $level, string $event, array $context): void
    {
        if (self::LEVELS[$level] < self::LEVELS[$this->minimum]) {
            return;
        }

        $event = str_replace(["\t", "\r", "\n"], ' ', $event);

        $json = $context === [] ? '{}' : json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $line = gmdate('c') . "\t" . strtoupper($level) . "\t" . $this->requestId . "\t" . $event . "\t" . $json . "\n";

        if (@file_put_contents($this->path, $line, FILE_APPEND | LOCK_EX) === false) {
            error_log('app log unwritable; ' . rtrim($line, "\n"));
        }
    }
}
