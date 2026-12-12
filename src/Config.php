<?php

namespace App;

class Config
{
    private const FILES = [
        'development' => 'development.ini',
        'production'  => 'production.ini',
    ];

    private const KEYS = [
        'database.host'     => 'string',
        'database.name'     => 'string',
        'database.user'     => 'string',
        'database.password' => 'string',
        'errors.mode'       => 'string',
        'errors.log_file'   => 'string',
        'errors.log_level'  => 'string',
        'app.host'          => 'string',
        'app.https'         => 'bool',
    ];

    private static array $values = [];

    public static function load(string $root): void
    {
        $env = @file_get_contents($root . '/config/environment');
        $env = $env === false ? '' : trim($env);
        if (!isset(self::FILES[$env])) {
            throw new SetupError('config/environment must hold development or production');
        }
        $name = 'config/' . self::FILES[$env];

        $ini = is_readable($root . '/' . $name)
            ? @parse_ini_file($root . '/' . $name, true, INI_SCANNER_TYPED) : false;
        if (!is_array($ini)) {
            throw new SetupError("$name is missing, cannot be read, or is not a valid INI file");
        }

        $values = [];
        foreach (self::KEYS as $key => $type) {
            [$section, $field] = explode('.', $key);
            $value = $ini[$section][$field] ?? null;
            if (get_debug_type($value) !== $type) {
                $what = $type === 'bool' ? 'true or false' : 'text in "quotes"';
                throw new SetupError("$name: $key is missing or is not $what");
            }
            $values[$key] = $value;
        }

        if (!in_array($values['errors.mode'], ['development', 'production'], true)) {
            throw new SetupError("$name: errors.mode must be development or production");
        }
        if (!array_key_exists($values['errors.log_level'], Logger::LEVELS)) {
            throw new SetupError("$name: errors.log_level must be debug, info, warning or error");
        }
        if ($values['errors.log_file'] !== basename($values['errors.log_file'])) {
            throw new SetupError("$name: errors.log_file must be a file name only");
        }

        if ($env === 'production' && $values['errors.mode'] !== 'production') {
            throw new SetupError("$name: errors.mode must be production in production");
        }
        if ($env === 'production' && $values['app.https'] !== true) {
            throw new SetupError("$name: app.https must be true in production");
        }

        self::$values = $values;
    }

    public static function get(string $section): array
    {
        $result = [];
        foreach (self::$values as $key => $value) {
            [$keySection, $field] = explode('.', $key);
            if ($keySection === $section) {
                $result[$field] = $value;
            }
        }
        if ($result === []) {
            throw new SetupError("The settings have no section $section");
        }
        return $result;
    }
}
