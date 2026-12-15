<?php
declare(strict_types=1);

require dirname(__DIR__) . '/config/bootstrap.php';

try {
    (new WebController(Database::connection()))->run();
} catch (AccessDeniedException $exception) {
    http_response_code(403);
    $message = e($exception->getMessage());
    require dirname(__DIR__) . '/views/error.php';
} catch (Throwable $exception) {
    error_log((string) $exception);
    http_response_code(500);
    $message = getenv('APP_DEBUG') === 'true'
        ? e($exception->getMessage())
        : 'The request could not be completed. Please try again later.';
    require dirname(__DIR__) . '/views/error.php';
}
