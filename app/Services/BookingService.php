<?php
declare(strict_types=1);

final class BookingService
{
    public function __construct(private PDO $db)
    {
    }

    public static function rentalDays(string $pickupDate, string $returnDate): int
    {
        $pickup = self::parseDate($pickupDate);
        $return = self::parseDate($returnDate);
        if ($return <= $pickup) {
            throw new InvalidArgumentException('Return date must be after the pickup date.');
        }
        $days = (int) $pickup->diff($return)->format('%a');
        if ($days < 1 || $days > 365) {
            throw new InvalidArgumentException('A rental must be between 1 and 365 days.');
        }
        return $days;
    }

    public static function quote(string $pickupDate, string $returnDate, float $dailyPrice): float
    {
        if ($dailyPrice <= 0) {
            throw new InvalidArgumentException('The vehicle rental price is invalid.');
        }
        return round(self::rentalDays($pickupDate, $returnDate) * $dailyPrice, 2);
    }

    public static function datesOverlap(string $firstStart, string $firstEnd, string $secondStart, string $secondEnd): bool
    {
        return $firstStart < $secondEnd && $firstEnd > $secondStart;
    }

    public function create(int $customerId, int $vehicleId, string $pickupDate, string $returnDate, string $location, string $notes = ''): int
    {
        $days = self::rentalDays($pickupDate, $returnDate);
        $location = trim($location);
        if ($customerId < 1 || $vehicleId < 1 || $location === '' || mb_strlen($location) > 255 || mb_strlen($notes) > 2000) {
            throw new InvalidArgumentException('Provide a valid vehicle, pickup location, and booking details.');
        }
        if ($pickupDate < date('Y-m-d')) {
            throw new InvalidArgumentException('Pickup date cannot be in the past.');
        }

        $this->db->beginTransaction();
        try {
            $vehicleQuery = $this->db->prepare("SELECT daily_rate AS daily_price, status AS availability_status FROM vehicles WHERE vehicle_id = ? FOR UPDATE");
            $vehicleQuery->execute([$vehicleId]);
            $vehicle = $vehicleQuery->fetch();
            if (!$vehicle || $vehicle['availability_status'] !== 'Available') {
                throw new InvalidArgumentException('This vehicle is not available for booking.');
            }
            $this->assertNoConflict($vehicleId, $pickupDate, $returnDate);
            $price = (float) $vehicle['daily_price'];
            $reference = 'DW' . date('ymdHis') . strtoupper(bin2hex(random_bytes(4)));
            $insert = $this->db->prepare(
                "INSERT INTO bookings (booking_reference, user_id, vehicle_id, pickup_date, return_date, pickup_location, daily_rate, total_days, total_amount, booking_status, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending', ?)"
            );
            $insert->execute([$reference, $customerId, $vehicleId, $pickupDate, $returnDate, $location, $price, $days, self::quote($pickupDate, $returnDate, $price), trim($notes)]);
            $id = (int) $this->db->lastInsertId();
            $this->db->prepare("INSERT INTO booking_status_history (booking_id, changed_by, old_status, new_status, change_reason) VALUES (?, ?, NULL, 'Pending', 'Booking request submitted')")
                ->execute([$id, $customerId]);
            $this->db->commit();
            return $id;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    public function updateStatus(int $bookingId, string $status, int $changedBy): void
    {
        $allowed = ['approved', 'rejected', 'active', 'completed', 'cancelled'];
        if (!in_array($status, $allowed, true)) {
            throw new InvalidArgumentException('Invalid booking status.');
        }
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare('SELECT vehicle_id, DATE(pickup_date) AS pickup_date, DATE(return_date) AS return_date, booking_status FROM bookings WHERE booking_id = ? FOR UPDATE');
            $query->execute([$bookingId]);
            $booking = $query->fetch();
            if (!$booking) {
                throw new InvalidArgumentException('Booking not found.');
            }
            if ($status === 'approved') {
                $vehicleLock = $this->db->prepare('SELECT vehicle_id FROM vehicles WHERE vehicle_id = ? FOR UPDATE');
                $vehicleLock->execute([$booking['vehicle_id']]);
                $this->assertNoConflict((int) $booking['vehicle_id'], $booking['pickup_date'], $booking['return_date'], $bookingId);
            }
            $databaseStatus = $status === 'approved' || $status === 'rejected'
                ? 'Cancelled'
                : ucfirst($status);
            if ($status === 'approved') {
                $databaseStatus = 'Confirmed';
            }
            $historyStatus = $status === 'approved' ? 'Confirmed' : ucfirst($status);
            $update = $this->db->prepare('UPDATE bookings SET booking_status = ? WHERE booking_id = ?');
            $update->execute([$databaseStatus, $bookingId]);
            $history = $this->db->prepare('INSERT INTO booking_status_history (booking_id, changed_by, old_status, new_status) VALUES (?, ?, ?, ?)');
            $history->execute([$bookingId, $changedBy, $booking['booking_status'], $historyStatus]);
            $this->db->commit();
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    private function assertNoConflict(int $vehicleId, string $pickup, string $return, ?int $exceptBooking = null): void
    {
        $query = $this->db->prepare("SELECT booking_id AS id, DATE(pickup_date) AS pickup_date, DATE(return_date) AS return_date
                                     FROM bookings WHERE vehicle_id = ? AND booking_status IN ('Confirmed', 'Active')");
        $query->execute([$vehicleId]);
        while ($booking = $query->fetch()) {
            if ((int) $booking['id'] !== $exceptBooking
                && self::datesOverlap($booking['pickup_date'], $booking['return_date'], $pickup, $return)) {
                throw new InvalidArgumentException('This vehicle already has a confirmed or active booking for those dates.');
            }
        }
    }

    private static function parseDate(string $value): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = DateTimeImmutable::getLastErrors();
        if (!$date || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException('Enter valid pickup and return dates.');
        }
        return $date;
    }
}
