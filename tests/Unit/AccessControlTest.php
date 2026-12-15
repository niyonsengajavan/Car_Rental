<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class AccessControlTest extends TestCase
{
    public function testNonAdministratorsAreDeniedAdminAccess(): void
    {
        $this->expectException(AccessDeniedException::class);
        AccessControl::assertAdmin(['id' => 15, 'role' => 'customer']);
    }

    public function testCustomerCannotAccessAnotherUsersBooking(): void
    {
        $this->expectException(AccessDeniedException::class);
        AccessControl::assertBookingOwner(['id' => 15, 'role' => 'customer'], 16);
    }

    public function testAdministratorCanManageBookings(): void
    {
        AccessControl::assertAdmin(['id' => 1, 'role' => 'admin']);
        AccessControl::assertBookingOwner(['id' => 1, 'role' => 'admin'], 16);
        self::assertTrue(true);
    }
}
