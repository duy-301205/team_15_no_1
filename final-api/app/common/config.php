<?php
declare(strict_types=1);

function app_config(string $key, string $default = ''): string
{
    $environmentValue = getenv($key);
    if ($environmentValue !== false) {
        return $environmentValue;
    }

    static $localValues = null;
    if ($localValues === null) {
        $path = dirname(__DIR__, 3) . '/.env';
        $localValues = is_file($path) ? (parse_ini_file($path, false, INI_SCANNER_RAW) ?: []) : [];
    }
    return $localValues[$key] ?? $default;
}
