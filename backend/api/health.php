<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../config/database.php';

try {
    $pdo = getDatabaseConnection();

    $statement = $pdo->query(
        "SELECT DATABASE() AS database_name, VERSION() AS mysql_version"
    );

    $databaseInfo = $statement->fetch();

    http_response_code(200);

    echo json_encode([
        'success' => true,
        'message' => 'SRMS backend is connected to MySQL.',
        'database' => $databaseInfo['database_name'],
        'mysql_version' => $databaseInfo['mysql_version'],
        'timestamp' => date(DATE_ATOM)
    ], JSON_PRETTY_PRINT);

} catch (Throwable $exception) {
    http_response_code(503);

    error_log('SRMS health check failed: ' . $exception->getMessage());

    $errorMessage = $exception instanceof RuntimeException
        ? $exception->getMessage()
        : 'Database connection failed.';

    echo json_encode([
        'success' => false,
        'message' => $errorMessage,
        'details' => $exception->getMessage()
    ], JSON_PRETTY_PRINT);
}
