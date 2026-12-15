<?php
declare(strict_types=1);

final class AccessDeniedException extends RuntimeException
{
}

final class CsrfException extends RuntimeException
{
}

final class AccessControl
{
    public static function assertAdmin(array $user): void
    {
        if (($user['role'] ?? '') !== 'admin') {
            throw new AccessDeniedException('Administrator access is required.');
        }
    }

    public static function assertBookingOwner(array $user, int $bookingUserId): void
    {
        if (($user['role'] ?? '') !== 'admin' && (int) ($user['id'] ?? 0) !== $bookingUserId) {
            throw new AccessDeniedException('You cannot access another customer’s booking.');
        }
    }
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function verify_csrf(): void
{
    $provided = $_POST['_csrf'] ?? '';
    if (!is_string($provided) || !hash_equals(csrf_token(), $provided)) {
        throw new CsrfException('Your form session expired. Reload the page and try again.');
    }
}

function require_user(): array
{
    $user = $_SESSION['user'] ?? null;
    if (!is_array($user)) {
        redirect('index.php?page=login');
    }
    $query = Database::connection()->prepare(
        'SELECT u.status FROM users u JOIN roles r ON r.role_id = u.role_id WHERE u.user_id = ? AND LOWER(r.role_name) = ?'
    );
    $query->execute([(int) ($user['id'] ?? 0), (string) ($user['role'] ?? '')]);
    if ($query->fetchColumn() !== 'Active') {
        unset($_SESSION['user']);
        flash('danger', 'This account is no longer active. Please contact the rental team.');
        redirect('index.php?page=login');
    }
    return $user;
}

function require_admin(): array
{
    $user = require_user();
    AccessControl::assertAdmin($user);
    return $user;
}

function redirect(string $location): never
{
    header('Location: ' . $location, true, 303);
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['_flash'] = ['type' => $type, 'message' => $message];
}

function money(mixed $amount): string
{
    return '$' . number_format((float) $amount, 2);
}
