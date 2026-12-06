<?php
/**
 * Lightweight .env loader (no Composer required).
 * Looks for .env in project root, then falls back to getenv / defaults.
 */
function tb_load_env($baseDir = null) {
    static $loaded = false;
    if ($loaded) return;
    $loaded = true;

    if ($baseDir === null) {
        $baseDir = dirname(__DIR__);
    }

    $envFile = $baseDir . DIRECTORY_SEPARATOR . '.env';
    if (!is_readable($envFile)) {
        return;
    }

    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) return;

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') continue;
        if (strpos($line, '=') === false) continue;

        list($key, $value) = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);

        // Strip surrounding quotes
        if (strlen($value) >= 2) {
            $q = $value[0];
            if (($q === '"' || $q === "'") && substr($value, -1) === $q) {
                $value = substr($value, 1, -1);
            }
        }

        if ($key !== '' && getenv($key) === false) {
            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
        }
    }
}

function tb_env($key, $default = null) {
    $val = getenv($key);
    if ($val === false || $val === '') {
        return $default;
    }
    return $val;
}
