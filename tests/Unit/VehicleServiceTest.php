<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class VehicleServiceTest extends TestCase
{
    private PDO $db;
    private VehicleService $vehicles;

    protected function setUp(): void
    {
        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db->exec('CREATE TABLE vehicle_categories (category_id INTEGER PRIMARY KEY, category_name TEXT NOT NULL)');
        $this->db->exec('CREATE TABLE vehicle_brands (brand_id INTEGER PRIMARY KEY AUTOINCREMENT, brand_name TEXT UNIQUE NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
        $this->db->exec('CREATE TABLE bookings (booking_id INTEGER PRIMARY KEY, vehicle_id INTEGER, booking_status TEXT, pickup_date TEXT, return_date TEXT)');
        $this->db->exec("CREATE TABLE vehicles (
            vehicle_id INTEGER PRIMARY KEY AUTOINCREMENT, category_id INTEGER NOT NULL, brand_id INTEGER NOT NULL,
            vehicle_name TEXT NOT NULL, registration_number TEXT UNIQUE NOT NULL, manufacture_year INTEGER,
            transmission TEXT NOT NULL, fuel_type TEXT NOT NULL, seating_capacity INTEGER NOT NULL,
            daily_rate REAL NOT NULL, description TEXT, image TEXT, status TEXT NOT NULL,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )");
        $this->db->exec("INSERT INTO vehicle_categories VALUES (1, 'Economy')");
        $this->vehicles = new VehicleService($this->db);
    }

    public function testVehicleCanBeCreatedAndListedBySearch(): void
    {
        $id = $this->vehicles->save(null, [
            'category_id' => 1, 'vehicle_name' => 'City Runner', 'brand' => 'Acme', 'manufacture_year' => 2024,
            'registration_number' => 'ABC123', 'transmission' => 'Automatic', 'fuel_type' => 'Hybrid',
            'seating_capacity' => 5, 'daily_price' => 80, 'description' => '', 'image' => null,
            'availability_status' => 'available',
        ]);
        $listing = $this->vehicles->listing(['q' => 'Acme']);
        self::assertSame(1, $id);
        self::assertSame('City Runner', $listing['vehicles'][0]['vehicle_name']);
        self::assertSame(1, $listing['total']);
    }

    public function testInvalidVehiclePriceIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->vehicles->save(null, [
            'category_id' => 1, 'vehicle_name' => 'City Runner', 'brand' => 'Acme', 'manufacture_year' => '',
            'registration_number' => 'ABC123', 'transmission' => 'Automatic', 'fuel_type' => 'Hybrid',
            'seating_capacity' => 5, 'daily_price' => 0, 'description' => '', 'image' => null,
            'availability_status' => 'available',
        ]);
    }
}
