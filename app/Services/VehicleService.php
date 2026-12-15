<?php
declare(strict_types=1);

final class VehicleService
{
    public function __construct(private PDO $db)
    {
    }

    public function save(?int $id, array $vehicle): int
    {
        $categoryId = (int) ($vehicle['category_id'] ?? 0);
        $name = trim((string) ($vehicle['vehicle_name'] ?? ''));
        $brand = trim((string) ($vehicle['brand'] ?? ''));
        $year = ($vehicle['manufacture_year'] ?? '') === '' ? null : (int) $vehicle['manufacture_year'];
        $registration = strtoupper(trim((string) ($vehicle['registration_number'] ?? '')));
        $transmission = (string) ($vehicle['transmission'] ?? '');
        $fuel = (string) ($vehicle['fuel_type'] ?? '');
        $seats = (int) ($vehicle['seating_capacity'] ?? 0);
        $price = filter_var($vehicle['daily_price'] ?? null, FILTER_VALIDATE_FLOAT);
        $description = trim((string) ($vehicle['description'] ?? ''));
        $image = $vehicle['image'] ?? null;
        $availability = (string) ($vehicle['availability_status'] ?? '');
        if ($categoryId < 1 || mb_strlen($name) < 1 || mb_strlen($name) > 150 || mb_strlen($brand) < 1 || mb_strlen($brand) > 100
            || $registration === '' || mb_strlen($registration) > 50 || !in_array($transmission, ['Automatic', 'Manual'], true)
            || !in_array($fuel, ['Petrol', 'Diesel', 'Hybrid', 'Electric'], true) || $seats < 1 || $seats > 20
            || $price === false || $price <= 0 || mb_strlen($description) > 5000
            || ($year !== null && ($year < 1886 || $year > (int) date('Y') + 1))
            || !in_array($availability, ['available', 'unavailable', 'maintenance'], true)
            || ($image !== null && (!preg_match('#^(uploads|assets/images)/[A-Za-z0-9._/-]{1,240}$#', (string) $image) || str_contains((string) $image, '..')))) {
            throw new InvalidArgumentException('Check all vehicle fields. Price must be positive and capacity must be 1–20.');
        }

        $brandId = $this->findOrCreateBrand($brand);
        $availabilityStatus = match ($availability) {
            'unavailable' => 'Unavailable',
            'maintenance' => 'Maintenance',
            default => 'Available',
        };
        $values = [$categoryId, $brandId, $name, $registration, $year, $transmission, $fuel, $seats, $price, $description, $image, $availabilityStatus];
        try {
            if ($id !== null) {
                $this->db->prepare('UPDATE vehicles SET category_id=?, brand_id=?, vehicle_name=?, registration_number=?, manufacture_year=?, transmission=?, fuel_type=?, seating_capacity=?, daily_rate=?, description=?, image=?, status=? WHERE vehicle_id=?')
                    ->execute([...$values, $id]);
                return $id;
            }
            $this->db->prepare('INSERT INTO vehicles (category_id, brand_id, vehicle_name, registration_number, manufacture_year, transmission, fuel_type, seating_capacity, daily_rate, description, image, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute($values);
            return (int) $this->db->lastInsertId();
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                throw new InvalidArgumentException('That registration number is already in use, or the selected category does not exist.', 0, $exception);
            }
            throw $exception;
        }
    }

    public function listing(array $filters, int $page = 1, int $perPage = 12): array
    {
        $conditions = [];
        $parameters = [];
        $search = trim((string) ($filters['q'] ?? ''));
        if ($search !== '') {
            $conditions[] = '(v.vehicle_name LIKE ? OR b.brand_name LIKE ?)';
            array_push($parameters, "%{$search}%", "%{$search}%");
        }
        $category = (int) ($filters['category'] ?? 0);
        if ($category > 0) {
            $conditions[] = 'v.category_id = ?';
            $parameters[] = $category;
        }
        $maxPrice = filter_var($filters['max_price'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($maxPrice !== false && $maxPrice > 0) {
            $conditions[] = 'v.daily_rate <= ?';
            $parameters[] = $maxPrice;
        }
        $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
        $count = $this->db->prepare("SELECT COUNT(*) FROM vehicles v JOIN vehicle_brands b ON b.brand_id = v.brand_id {$where}");
        $count->execute($parameters);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max($page, 1), $pages);
        $offset = ($page - 1) * $perPage;
        $today = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? "datetime('now')" : 'NOW()';
        $query = $this->db->prepare(
            "SELECT v.vehicle_id AS id, v.category_id, v.vehicle_name, v.manufacture_year, b.brand_name AS brand, v.registration_number,
                    v.transmission, v.fuel_type, v.seating_capacity, v.daily_rate AS daily_price, v.description,
                    v.image, LOWER(v.status) AS availability_status, c.category_name,
                    CASE WHEN v.status = 'Available' AND NOT EXISTS (
                      SELECT 1 FROM bookings bk WHERE bk.vehicle_id = v.vehicle_id AND bk.booking_status IN ('Confirmed','Active')
                      AND bk.pickup_date <= {$today} AND bk.return_date > {$today}
                    ) THEN 'available' ELSE 'unavailable' END AS current_availability
             FROM vehicles v JOIN vehicle_categories c ON c.category_id = v.category_id
             JOIN vehicle_brands b ON b.brand_id = v.brand_id {$where}
             ORDER BY v.created_at DESC LIMIT {$perPage} OFFSET {$offset}"
        );
        $query->execute($parameters);
        return ['vehicles' => $query->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    private function findOrCreateBrand(string $name): int
    {
        $find = $this->db->prepare('SELECT brand_id FROM vehicle_brands WHERE brand_name = ?');
        $find->execute([$name]);
        $id = $find->fetchColumn();
        if ($id !== false) {
            return (int) $id;
        }
        try {
            $this->db->prepare('INSERT INTO vehicle_brands (brand_name) VALUES (?)')->execute([$name]);
        } catch (PDOException $exception) {
            if ($exception->getCode() !== '23000') {
                throw $exception;
            }
        }
        $find->execute([$name]);
        $id = $find->fetchColumn();
        if ($id === false) {
            throw new RuntimeException('The vehicle brand could not be saved.');
        }
        return (int) $id;
    }
}
