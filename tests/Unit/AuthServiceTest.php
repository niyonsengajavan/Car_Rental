<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class AuthServiceTest extends TestCase
{
    private PDO $db;
    private AuthService $auth;

    protected function setUp(): void
    {
        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db->exec('CREATE TABLE roles (role_id INTEGER PRIMARY KEY, role_name TEXT NOT NULL)');
        $this->db->exec("INSERT INTO roles VALUES (1, 'Admin'), (2, 'Customer')");
        $this->db->exec("CREATE TABLE users (user_id INTEGER PRIMARY KEY AUTOINCREMENT, role_id INTEGER NOT NULL, first_name TEXT NOT NULL, last_name TEXT NOT NULL, email TEXT UNIQUE NOT NULL, phone TEXT, password TEXT NOT NULL, status TEXT NOT NULL)");
        $this->auth = new AuthService($this->db);
    }

    public function testRegistrationStoresAHashAndCreatesCustomerRole(): void
    {
        $id = $this->auth->register('Taylor Driver', 'TAYLOR@example.com', '555-1234', 'correct horse battery');
        self::assertSame(1, $id);
        $row = $this->db->query('SELECT * FROM users')->fetch(PDO::FETCH_ASSOC);
        self::assertSame('Taylor', $row['first_name']);
        self::assertSame('Driver', $row['last_name']);
        self::assertSame(2, (int) $row['role_id']);
        self::assertNotSame('correct horse battery', $row['password']);
        self::assertTrue(password_verify('correct horse battery', $row['password']));
        self::assertSame('taylor@example.com', $row['email']);
    }

    public function testInactiveAccountsCannotAuthenticate(): void
    {
        $this->auth->register('Taylor Driver', 'taylor@example.com', '', 'correct horse battery');
        $this->db->exec("UPDATE users SET status = 'Inactive'");
        self::assertNull($this->auth->authenticate('taylor@example.com', 'correct horse battery'));
    }

    public function testCustomerCanAuthenticateWithTheCorrectPassword(): void
    {
        $this->auth->register('Taylor Driver', 'taylor@example.com', '', 'correct horse battery');
        self::assertSame('customer', $this->auth->authenticate('taylor@example.com', 'correct horse battery')['role']);
        self::assertNull($this->auth->authenticate('taylor@example.com', 'wrong password'));
    }

    public function testRegistrationRejectsShortPasswords(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->auth->register('Taylor Driver', 'taylor@example.com', '', 'short');
    }
}
