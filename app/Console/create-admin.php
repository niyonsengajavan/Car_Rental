<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__, 2) . '/config/bootstrap.php';

try {
    if ($argc !== 3) {
        fwrite(STDERR, "Set CRMS_ADMIN_PASSWORD and run: php app/Console/create-admin.php <full-name> <email>\n");
        exit(2);
    }
    [, $name, $email] = $argv;
    $password = (string) getenv('CRMS_ADMIN_PASSWORD');
    if (mb_strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 12) {
        throw new InvalidArgumentException('Use a valid name and email, and an administrator password of at least 12 characters.');
    }
    $db = Database::connection();
    $roleId = $db->query("SELECT role_id FROM roles WHERE role_name = 'Admin' LIMIT 1")->fetchColumn();
    if (!$roleId) {
        throw new RuntimeException('The Admin role is missing from the database.');
    }
    $nameParts = preg_split('/\s+/', trim($name), 2) ?: [$name];
    $statement = $db->prepare("INSERT INTO users (role_id, first_name, last_name, email, password, status) VALUES (?, ?, ?, ?, ?, 'Active')");
    $statement->execute([(int) $roleId, $nameParts[0], $nameParts[1] ?? '', strtolower(trim($email)), password_hash($password, PASSWORD_DEFAULT)]);
    fwrite(STDOUT, "Administrator account created.\n");
} catch (Throwable $exception) {
    fwrite(STDERR, 'Could not create administrator: ' . $exception->getMessage() . "\n");
    exit(1);
}
