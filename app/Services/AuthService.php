<?php
declare(strict_types=1);

final class AuthService
{
    public function __construct(private PDO $db)
    {
    }

    public function register(string $name, string $email, string $phone, string $password): int
    {
        $name = trim($name);
        $email = strtolower(trim($email));
        $phone = trim($phone);
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || mb_strlen($email) > 150 || mb_strlen($phone) > 20 || strlen($password) < 10 || strlen($password) > 256) {
            throw new InvalidArgumentException('Enter a valid name, email, phone number, and password (at least 10 characters).');
        }

        $role = $this->db->query("SELECT role_id FROM roles WHERE role_name = 'Customer' LIMIT 1")->fetchColumn();
        if (!$role) {
            throw new RuntimeException('The Customer role is missing from the database.');
        }
        $nameParts = preg_split('/\s+/', $name, 2) ?: [$name];
        $firstName = $nameParts[0];
        $lastName = $nameParts[1] ?? '';
        $statement = $this->db->prepare(
            "INSERT INTO users (role_id, first_name, last_name, email, phone, password, status) VALUES (?, ?, ?, ?, ?, ?, 'Active')"
        );
        try {
            $statement->execute([(int) $role, $firstName, $lastName, $email, $phone, password_hash($password, PASSWORD_DEFAULT)]);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                throw new InvalidArgumentException('An account with that email address already exists.', 0, $exception);
            }
            throw $exception;
        }
        return (int) $this->db->lastInsertId();
    }

    public function authenticate(string $email, string $password): ?array
    {
        $fullName = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
            ? "TRIM(u.first_name || ' ' || u.last_name)"
            : "CONCAT_WS(' ', u.first_name, u.last_name)";
        $statement = $this->db->prepare(
            "SELECT u.user_id AS id, {$fullName} AS full_name, u.email, u.password,
                    LOWER(r.role_name) AS role, u.status
             FROM users u JOIN roles r ON r.role_id = u.role_id WHERE u.email = ? LIMIT 1"
        );
        $statement->execute([strtolower(trim($email))]);
        $user = $statement->fetch();
        if (!$user || $user['status'] !== 'Active' || !password_verify($password, $user['password'])) {
            return null;
        }
        unset($user['password']);
        return $user;
    }
}
