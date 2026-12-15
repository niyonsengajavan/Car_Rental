<?php
declare(strict_types=1);

require dirname(__DIR__) . '/config/bootstrap.php';
try {
    Database::connection()->query('SELECT 1');
    header('Content-Type: application/json');
    echo json_encode(['status' => 'ok', 'database' => 'connected']);
} catch (Throwable $exception) {
    error_log('Health check failed: ' . $exception->getMessage());
    http_response_code(503);
    header('Content-Type: application/json');
    echo json_encode(['status' => 'error', 'database' => 'unavailable']);
}
