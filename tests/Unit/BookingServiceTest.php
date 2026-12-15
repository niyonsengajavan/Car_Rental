<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class BookingServiceTest extends TestCase
{
    public function testRentalDaysAndQuoteUseTheDateDifference(): void
    {
        self::assertSame(3, BookingService::rentalDays('2026-03-10', '2026-03-13'));
        self::assertSame(375.0, BookingService::quote('2026-03-10', '2026-03-13', 125.0));
    }

    public function testReturnDateMustBeAfterPickup(): void
    {
        $this->expectException(InvalidArgumentException::class);
        BookingService::rentalDays('2026-03-13', '2026-03-13');
    }

    public function testImpossibleCalendarDateIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        BookingService::rentalDays('2026-02-30', '2026-03-02');
    }

    public function testQuoteRejectsInvalidPrice(): void
    {
        $this->expectException(InvalidArgumentException::class);
        BookingService::quote('2026-03-10', '2026-03-11', 0);
    }

    public function testOverlappingRentalDatesAreDetectedButAdjacentRentalsAreAllowed(): void
    {
        self::assertTrue(BookingService::datesOverlap('2026-03-10', '2026-03-14', '2026-03-13', '2026-03-16'));
        self::assertFalse(BookingService::datesOverlap('2026-03-10', '2026-03-14', '2026-03-14', '2026-03-16'));
    }
}
