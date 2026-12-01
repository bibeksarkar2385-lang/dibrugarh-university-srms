<?php

declare(strict_types=1);

function loadDotEnv(string $directory): void
{
    $envPath = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . '.env';
    if (!is_readable($envPath)) {
        return;
    }

    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }

        if (!str_contains($line, '=')) {
            continue;
        }

        [$key, $value] = array_map('trim', explode('=', $line, 2));
        if ($key === '') {
            continue;
        }

        $value = trim($value, " \t\n\r\0\x0B\"");
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
        putenv("{$key}={$value}");
    }
}

loadDotEnv(__DIR__ . '/..');

function getDatabaseConnection(): PDO
{
    $host = getenv('DB_HOST') ?: getenv('MYSQL_HOST') ?: '127.0.0.1';
    $port = getenv('DB_PORT') ?: getenv('MYSQL_PORT') ?: '3306';
    $database = getenv('DB_NAME') ?: getenv('MYSQL_DATABASE') ?: '';
    $username = getenv('DB_USER') ?: getenv('MYSQL_USER') ?: '';
    $password = getenv('DB_PASS') ?: getenv('MYSQL_PASSWORD') ?: '';

    if ($database === '' || $username === '' || $password === '') {
        throw new RuntimeException(
            'Database credentials are not configured. Copy backend/.env.example to backend/.env and set DB_HOST, DB_PORT, DB_NAME, DB_USER, and DB_PASS.'
        );
    }

    $dsn = "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4";

    return new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}

/**
 * Open the isolated presentation database. The database name is deliberately
 * fixed here so demonstration code cannot fall back to the production schema.
 * It uses the configured backend account after that account has been granted
 * narrowly scoped access to srms_demo. No database name is read from .env.
 */
function getDemoDatabaseConnection(): PDO
{
    $host = getenv('DB_HOST') ?: getenv('MYSQL_HOST') ?: '127.0.0.1';
    $port = getenv('DB_PORT') ?: getenv('MYSQL_PORT') ?: '3306';
    $username = getenv('DB_USER') ?: getenv('MYSQL_USER') ?: '';
    $password = getenv('DB_PASS') ?: getenv('MYSQL_PASSWORD') ?: '';

    if ($username === '' || $password === '') {
        throw new RuntimeException(
            'Demo database credentials are not configured. Set the backend database account and grant it access to srms_demo.'
        );
    }

    // Do not make this name configurable: this connection must never target
    // srms_hostel_management, even when environment values are misconfigured.
    return new PDO("mysql:host={$host};port={$port};dbname=srms_demo;charset=utf8mb4", $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}
