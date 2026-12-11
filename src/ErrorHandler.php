<?php

namespace App;

use ErrorException;
use PDOException;
use Throwable;

class ErrorHandler {

    private static string $requestId = '';
    private static string $mode = 'production';
    private static ?Logger $logger = null;
    private static bool $isJson = false;

    public static function register(bool $isJson): void {

        self::$isJson = $isJson;
        self::$requestId = bin2hex(random_bytes(16));
        header('X-Request-Id: ' . self::$requestId);

        ob_start();

        set_error_handler([self::class, 'handleError']);
        set_exception_handler([self::class, 'handleException']);
        register_shutdown_function([self::class, 'handleShutdown']);
    }

    public static function configure(string $mode, Logger $logger): void {

        self::$mode = $mode;
        self::$logger = $logger;
    }

    public static function requestId(): string {

        return self::$requestId;
    }

    public static function handleError(int $severity, string $message, string $file, int $line): bool {

        if (!(error_reporting() & $severity)) {
            return false;
        }
        throw new ErrorException($message, 0, $severity, $file, $line);
    }

    public static function handleException(Throwable $exception): void {

        $context = ['class' => get_class($exception), 'file' => $exception->getFile(), 'line' => $exception->getLine()];

        $previous = $exception->getPrevious();
        if ($previous !== null) {
            $context['previous'] = get_class($previous);
        }

        $pdoException = $exception instanceof PDOException ? $exception : $previous;
        if ($pdoException instanceof PDOException) {
            $context['sqlstate'] = $pdoException->errorInfo[0] ?? $pdoException->getCode();
            $context['driver_code'] = $pdoException->errorInfo[1] ?? null;
        }

        if ($exception instanceof SetupError || self::$mode === 'development') {
            $context['message'] = $exception->getMessage();
        }

        self::log('uncaught', $context);

        if ($exception instanceof DatabaseUnavailable) {
            self::respond(503, 'Study Group Finder is not available at the moment.');
        } else {
            self::respond(500, 'Something went wrong on our side.');
        }
    }

    public static function handleShutdown(): void {

        $error = error_get_last();
        if ($error === null || !in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
            return;
        }

        self::log('fatal', ['type' => $error['type'], 'file' => $error['file'], 'line' => $error['line']]);
        self::respond(500, 'Something went wrong on our side.');
    }

    private static function log(string $event, array $context): void {

        if (self::$logger !== null) {
            self::$logger->error($event, $context);
        } else {
            error_log(date('c') . "\tERROR\t" . self::$requestId . "\t" . $event . "\t" . json_encode($context));
        }
    }

    private static function respond(int $status, string $message): void {

        if (headers_sent()) {
            return;
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        http_response_code($status);
        header_remove('Content-Disposition');

        if (self::$isJson) {
            header('Content-Type: application/json');
            echo json_encode(['error' => ['message' => $message]]);
        } else {
            header('Content-Type: text/html; charset=utf-8');
            $requestId = self::$requestId;
            require __DIR__ . '/../views/errors/' . $status . '.php';
        }
    }
}
