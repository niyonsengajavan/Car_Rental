<?php
declare(strict_types=1);

final class WebController
{
    private PDO $db;
    private AuthService $auth;
    private BookingService $bookings;
    private VehicleService $vehicles;

    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->auth = new AuthService($db);
        $this->bookings = new BookingService($db);
        $this->vehicles = new VehicleService($db);
    }

    public function run(): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                verify_csrf();
                $this->post((string) ($_POST['action'] ?? ''));
            } catch (InvalidArgumentException | CsrfException | AccessDeniedException $exception) {
                flash('danger', $exception->getMessage());
                $defaultPages = [
                    'booking_status' => 'bookings', 'booking_cancel' => 'bookings',
                    'vehicle_save' => 'admin-vehicles', 'vehicle_delete' => 'admin-vehicles',
                    'category_save' => 'categories', 'category_delete' => 'categories',
                    'customer_status' => 'customers', 'profile_save' => 'profile',
                    'register' => 'register', 'login' => 'login',
                ];
                $page = preg_replace('/[^a-z-]/', '', (string) ($_POST['return_page'] ?? $defaultPages[$_POST['action'] ?? ''] ?? 'vehicles')) ?: 'vehicles';
                redirect('index.php?page=' . rawurlencode($page));
            }
        }

        $page = preg_replace('/[^a-z-]/', '', (string) ($_GET['page'] ?? 'vehicles')) ?: 'vehicles';
        $data = $this->pageData($page);
        $flashMessage = $_SESSION['_flash'] ?? null;
        unset($_SESSION['_flash']);
        extract($data, EXTR_SKIP);
        require dirname(__DIR__, 2) . '/views/layout.php';
    }

    private function post(string $action): never
    {
        switch ($action) {
            case 'register':
                $id = $this->auth->register(
                    (string) ($_POST['full_name'] ?? ''),
                    (string) ($_POST['email'] ?? ''),
                    (string) ($_POST['phone'] ?? ''),
                    (string) ($_POST['password'] ?? '')
                );
                session_regenerate_id(true);
                $_SESSION['user'] = ['id' => $id, 'full_name' => trim((string) $_POST['full_name']), 'email' => strtolower(trim((string) $_POST['email'])), 'role' => 'customer'];
                flash('success', 'Your account has been created.');
                redirect('index.php?page=vehicles');
            case 'login':
                $user = $this->auth->authenticate((string) ($_POST['email'] ?? ''), (string) ($_POST['password'] ?? ''));
                if (!$user) {
                    throw new InvalidArgumentException('Email or password is incorrect, or this account is inactive.');
                }
                session_regenerate_id(true);
                $_SESSION['user'] = $user;
                flash('success', 'Welcome back, ' . $user['full_name'] . '.');
                redirect($user['role'] === 'admin' ? 'index.php?page=dashboard' : 'index.php?page=vehicles');
            case 'logout':
                $_SESSION = [];
                session_regenerate_id(true);
                flash('success', 'You have been logged out.');
                redirect('index.php?page=vehicles');
            case 'booking_create':
                $user = require_user();
                if ($user['role'] !== 'customer') {
                    throw new InvalidArgumentException('Only customer accounts can submit rental requests.');
                }
                $this->bookings->create(
                    (int) $user['id'],
                    (int) ($_POST['vehicle_id'] ?? 0),
                    (string) ($_POST['pickup_date'] ?? ''),
                    (string) ($_POST['return_date'] ?? ''),
                    (string) ($_POST['pickup_location'] ?? ''),
                    (string) ($_POST['additional_information'] ?? '')
                );
                flash('success', 'Booking request submitted. You can follow its status in My bookings.');
                redirect('index.php?page=bookings');
            case 'booking_status':
                $admin = require_admin();
                $this->bookings->updateStatus((int) ($_POST['booking_id'] ?? 0), (string) ($_POST['status'] ?? ''), (int) $admin['id']);
                flash('success', 'Booking status updated.');
                redirect('index.php?page=bookings');
            case 'booking_cancel':
                $user = require_user();
                $this->db->beginTransaction();
                try {
                    $bookingId = (int) ($_POST['booking_id'] ?? 0);
                    $query = $this->db->prepare('SELECT booking_status FROM bookings WHERE booking_id = ? AND user_id = ? FOR UPDATE');
                    $query->execute([$bookingId, (int) $user['id']]);
                    $oldStatus = $query->fetchColumn();
                    if (!in_array($oldStatus, ['Pending', 'Confirmed'], true)) {
                        throw new InvalidArgumentException('This booking cannot be cancelled.');
                    }
                    $this->db->prepare("UPDATE bookings SET booking_status = 'Cancelled' WHERE booking_id = ?")->execute([$bookingId]);
                    $this->db->prepare('INSERT INTO booking_status_history (booking_id, changed_by, old_status, new_status) VALUES (?, ?, ?, ?)')
                        ->execute([$bookingId, (int) $user['id'], $oldStatus, 'Cancelled']);
                    $this->db->commit();
                } catch (Throwable $exception) {
                    if ($this->db->inTransaction()) {
                        $this->db->rollBack();
                    }
                    throw $exception;
                }
                flash('success', 'Booking cancelled.');
                redirect('index.php?page=bookings');
            case 'vehicle_save':
                require_admin();
                $this->saveVehicle();
                flash('success', 'Vehicle saved.');
                redirect('index.php?page=admin-vehicles');
            case 'vehicle_delete':
                require_admin();
                try {
                    $statement = $this->db->prepare('DELETE FROM vehicles WHERE vehicle_id = ?');
                    $statement->execute([(int) ($_POST['vehicle_id'] ?? 0)]);
                } catch (PDOException $exception) {
                    if ($exception->getCode() === '23000') {
                        throw new InvalidArgumentException('This vehicle has booking history and cannot be deleted.', 0, $exception);
                    }
                    throw $exception;
                }
                if (!$statement->rowCount()) {
                    throw new InvalidArgumentException('Vehicle not found.');
                }
                flash('success', 'Vehicle deleted.');
                redirect('index.php?page=admin-vehicles');
            case 'category_save':
                require_admin();
                $name = trim((string) ($_POST['category_name'] ?? ''));
                $description = trim((string) ($_POST['description'] ?? ''));
                if (mb_strlen($name) < 2 || mb_strlen($name) > 80 || mb_strlen($description) > 500) {
                    throw new InvalidArgumentException('Category name must be 2–80 characters; description is limited to 500 characters.');
                }
                try {
                    $this->db->prepare('INSERT INTO vehicle_categories (category_name, description) VALUES (?, ?)')->execute([$name, $description]);
                } catch (PDOException $exception) {
                    if ($exception->getCode() === '23000') {
                        throw new InvalidArgumentException('A category with that name already exists.', 0, $exception);
                    }
                    throw $exception;
                }
                flash('success', 'Category created.');
                redirect('index.php?page=categories');
            case 'category_delete':
                require_admin();
                try {
                    $statement = $this->db->prepare('DELETE FROM vehicle_categories WHERE category_id = ?');
                    $statement->execute([(int) ($_POST['category_id'] ?? 0)]);
                } catch (PDOException $exception) {
                    if ($exception->getCode() === '23000') {
                        throw new InvalidArgumentException('A category assigned to vehicles cannot be deleted.', 0, $exception);
                    }
                    throw $exception;
                }
                if (!$statement->rowCount()) {
                    throw new InvalidArgumentException('Category not found or still assigned to vehicles.');
                }
                flash('success', 'Category deleted.');
                redirect('index.php?page=categories');
            case 'customer_status':
                require_admin();
                $id = (int) ($_POST['user_id'] ?? 0);
                $status = (string) ($_POST['status'] ?? '');
                if (!in_array($status, ['active', 'inactive'], true)) {
                    throw new InvalidArgumentException('Invalid customer status.');
                }
                $roleId = $this->db->query("SELECT role_id FROM roles WHERE role_name = 'Customer' LIMIT 1")->fetchColumn();
                $dbStatus = $status === 'active' ? 'Active' : 'Inactive';
                $this->db->prepare('UPDATE users SET status = ? WHERE user_id = ? AND role_id = ?')->execute([$dbStatus, $id, (int) $roleId]);
                flash('success', 'Customer account status updated.');
                redirect('index.php?page=customers');
            case 'profile_save':
                $user = require_user();
                $name = trim((string) ($_POST['full_name'] ?? ''));
                $email = strtolower(trim((string) ($_POST['email'] ?? '')));
                $phone = trim((string) ($_POST['phone'] ?? ''));
                $password = (string) ($_POST['password'] ?? '');
                if (mb_strlen($name) < 2 || mb_strlen($name) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($phone) > 20
                    || mb_strlen($email) > 150 || ($password !== '' && (strlen($password) < 10 || strlen($password) > 256))) {
                    throw new InvalidArgumentException('Enter a valid name, email and phone; a new password must have at least 10 characters.');
                }
                $nameParts = preg_split('/\s+/', $name, 2) ?: [$name];
                $firstName = $nameParts[0];
                $lastName = $nameParts[1] ?? '';
                $sql = 'UPDATE users SET first_name = ?, last_name = ?, email = ?, phone = ?';
                $params = [$firstName, $lastName, $email, $phone];
                if ($password !== '') {
                    $sql .= ', password = ?';
                    $params[] = password_hash($password, PASSWORD_DEFAULT);
                }
                $sql .= ' WHERE user_id = ?';
                $params[] = $user['id'];
                try {
                    $this->db->prepare($sql)->execute($params);
                } catch (PDOException $exception) {
                    if ($exception->getCode() === '23000') {
                        throw new InvalidArgumentException('That email address is already in use.', 0, $exception);
                    }
                    throw $exception;
                }
                $_SESSION['user']['full_name'] = $name;
                $_SESSION['user']['email'] = $email;
                flash('success', 'Profile updated.');
                redirect('index.php?page=profile');
            default:
                throw new InvalidArgumentException('Unknown form action.');
        }
    }

    private function pageData(string $page): array
    {
        $user = $_SESSION['user'] ?? null;
        $data = ['page' => $page, 'user' => $user, 'db' => $this->db];
        switch ($page) {
            case 'vehicles':
                $data['categories'] = $this->db->query('SELECT category_id AS id, category_name FROM vehicle_categories ORDER BY category_name')->fetchAll();
                $filters = ['q' => (string) ($_GET['q'] ?? ''), 'category' => $_GET['category'] ?? '', 'max_price' => $_GET['max_price'] ?? ''];
                $listing = $this->vehicles->listing($filters, max(1, (int) ($_GET['p'] ?? 1)));
                $data['vehicles'] = $listing['vehicles'];
                $data['vehiclePages'] = $listing['pages'];
                $data['vehiclePage'] = $listing['page'];
                $data['filters'] = $filters;
                break;
            case 'vehicle':
                $query = $this->db->prepare(
                    "SELECT v.vehicle_id AS id, v.category_id, v.vehicle_name, v.manufacture_year, b.brand_name AS brand, v.registration_number,
                            v.transmission, v.fuel_type, v.seating_capacity, v.daily_rate AS daily_price,
                            v.description, v.image, LOWER(v.status) AS availability_status, c.category_name
                     FROM vehicles v JOIN vehicle_categories c ON c.category_id = v.category_id
                     JOIN vehicle_brands b ON b.brand_id = v.brand_id WHERE v.vehicle_id = ?"
                );
                $query->execute([(int) ($_GET['id'] ?? 0)]);
                $data['vehicle'] = $query->fetch();
                break;
            case 'login':
            case 'register':
                break;
            case 'dashboard':
                require_admin();
                $data['stats'] = [
                    'vehicles' => (int) $this->db->query('SELECT COUNT(*) FROM vehicles')->fetchColumn(),
                    'available' => (int) $this->db->query("SELECT COUNT(*) FROM vehicles v WHERE v.status = 'Available' AND NOT EXISTS (SELECT 1 FROM bookings b WHERE b.vehicle_id = v.vehicle_id AND b.booking_status IN ('Confirmed','Active') AND b.pickup_date <= NOW() AND b.return_date > NOW())")->fetchColumn(),
                    'rented' => (int) $this->db->query("SELECT COUNT(DISTINCT vehicle_id) FROM bookings WHERE booking_status IN ('Confirmed','Active') AND pickup_date <= NOW() AND return_date > NOW()")->fetchColumn(),
                    'customers' => (int) $this->db->query("SELECT COUNT(*) FROM users u JOIN roles r ON r.role_id = u.role_id WHERE r.role_name = 'Customer'")->fetchColumn(),
                    'bookings' => (int) $this->db->query('SELECT COUNT(*) FROM bookings')->fetchColumn(),
                    'pending' => (int) $this->db->query("SELECT COUNT(*) FROM bookings WHERE booking_status = 'Pending'")->fetchColumn(),
                    'approved' => (int) $this->db->query("SELECT COUNT(*) FROM bookings WHERE booking_status = 'Confirmed'")->fetchColumn(),
                    'active' => (int) $this->db->query("SELECT COUNT(*) FROM bookings WHERE booking_status = 'Active'")->fetchColumn(),
                    'completed' => (int) $this->db->query("SELECT COUNT(*) FROM bookings WHERE booking_status = 'Completed'")->fetchColumn(),
                ];
                $data['monthly'] = $this->db->query("SELECT DATE_FORMAT(created_at, '%Y-%m') AS period, COUNT(*) AS total FROM bookings WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH) GROUP BY period ORDER BY period")->fetchAll();
                break;
            case 'admin-vehicles':
                require_admin();
                $data['vehicles'] = $this->db->query(
                    "SELECT v.vehicle_id AS id, v.vehicle_name, v.manufacture_year, b.brand_name AS brand, v.registration_number, c.category_name,
                            v.daily_rate AS daily_price, LOWER(v.status) AS availability_status
                     FROM vehicles v JOIN vehicle_categories c ON c.category_id = v.category_id
                     JOIN vehicle_brands b ON b.brand_id = v.brand_id ORDER BY v.vehicle_id DESC"
                )->fetchAll();
                $data['categories'] = $this->db->query('SELECT category_id AS id, category_name FROM vehicle_categories ORDER BY category_name')->fetchAll();
                $editId = (int) ($_GET['edit'] ?? 0);
                $query = $this->db->prepare(
                    "SELECT v.vehicle_id AS id, v.category_id, v.vehicle_name, v.manufacture_year, b.brand_name AS brand, v.registration_number,
                            v.transmission, v.fuel_type, v.seating_capacity, v.daily_rate AS daily_price,
                            v.description, v.image, LOWER(v.status) AS availability_status
                     FROM vehicles v JOIN vehicle_brands b ON b.brand_id = v.brand_id WHERE v.vehicle_id = ?"
                );
                $query->execute([$editId]);
                $data['editing'] = $query->fetch() ?: null;
                break;
            case 'categories':
                require_admin();
                $data['categories'] = $this->db->query(
                    'SELECT c.category_id AS id, c.category_name, c.description, COUNT(v.vehicle_id) AS vehicle_count
                     FROM vehicle_categories c LEFT JOIN vehicles v ON v.category_id = c.category_id
                     GROUP BY c.category_id ORDER BY c.category_name'
                )->fetchAll();
                break;
            case 'bookings':
                $user = require_user();
                if (($user['role'] ?? '') === 'admin') {
                    $data['bookings'] = $this->db->query(
                        "SELECT b.booking_id AS id, b.pickup_date, b.return_date, b.pickup_location,
                                b.total_days AS rental_days, b.total_amount AS total_price, b.created_at,
                                {$this->bookingStatusExpression()} AS booking_status,
                                CONCAT_WS(' ', u.first_name, u.last_name) AS full_name, u.email,
                                v.vehicle_name, br.brand_name AS brand
                         FROM bookings b JOIN users u ON u.user_id = b.user_id
                         JOIN vehicles v ON v.vehicle_id = b.vehicle_id
                         JOIN vehicle_brands br ON br.brand_id = v.brand_id
                         ORDER BY b.created_at DESC LIMIT 200"
                    )->fetchAll();
                } else {
                    $query = $this->db->prepare(
                        "SELECT b.booking_id AS id, b.pickup_date, b.return_date, b.pickup_location,
                                b.total_days AS rental_days, b.total_amount AS total_price, b.created_at,
                                {$this->bookingStatusExpression()} AS booking_status,
                                v.vehicle_name, br.brand_name AS brand
                         FROM bookings b JOIN vehicles v ON v.vehicle_id = b.vehicle_id
                         JOIN vehicle_brands br ON br.brand_id = v.brand_id
                         WHERE b.user_id = ? ORDER BY b.created_at DESC"
                    );
                    $query->execute([(int) $user['id']]);
                    $data['bookings'] = $query->fetchAll();
                }
                break;
            case 'customers':
                require_admin();
                $search = trim((string) ($_GET['q'] ?? ''));
                $query = $this->db->prepare(
                    "SELECT u.user_id AS id, CONCAT_WS(' ', u.first_name, u.last_name) AS full_name,
                            u.email, u.phone, u.created_at, LOWER(u.status) AS status,
                            (SELECT COUNT(*) FROM bookings b WHERE b.user_id = u.user_id) AS booking_count
                     FROM users u JOIN roles r ON r.role_id = u.role_id
                     WHERE r.role_name = 'Customer'
                       AND (u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)
                     ORDER BY u.created_at DESC"
                );
                $like = '%' . $search . '%';
                $query->execute([$like, $like, $like, $like]);
                $data['customers'] = $query->fetchAll();
                $data['search'] = $search;
                break;
            case 'profile':
                $user = require_user();
                $query = $this->db->prepare("SELECT CONCAT_WS(' ', first_name, last_name) AS full_name, email, phone FROM users WHERE user_id = ?");
                $query->execute([(int) $user['id']]);
                $data['profile'] = $query->fetch();
                break;
            case 'reports':
                require_admin();
                if (isset($_GET['export']) && $_GET['export'] === 'csv') {
                    $this->exportBookings();
                }
                $from = $this->reportDate((string) ($_GET['from'] ?? ''), '-30 days');
                $to = $this->reportDate((string) ($_GET['to'] ?? ''), 'today');
                if ($from > $to) {
                    throw new InvalidArgumentException('Report start date must not be after end date.');
                }
                $query = $this->db->prepare(
                    "SELECT b.booking_id AS id, b.pickup_date, b.return_date, b.total_days AS rental_days,
                            b.total_amount AS total_price, b.created_at, {$this->bookingStatusExpression()} AS booking_status,
                            CONCAT_WS(' ', u.first_name, u.last_name) AS full_name,
                            v.vehicle_name, br.brand_name AS brand
                     FROM bookings b JOIN users u ON u.user_id = b.user_id
                     JOIN vehicles v ON v.vehicle_id = b.vehicle_id
                     JOIN vehicle_brands br ON br.brand_id = v.brand_id
                     WHERE DATE(b.created_at) BETWEEN ? AND ? ORDER BY b.created_at DESC"
                );
                $query->execute([$from, $to]);
                $data['reportBookings'] = $query->fetchAll();
                $data['reportRange'] = ['from' => $from, 'to' => $to];
                $data['revenue'] = array_sum(array_map(static fn(array $booking): float => in_array($booking['booking_status'], ['approved', 'active', 'completed'], true) ? (float) $booking['total_price'] : 0.0, $data['reportBookings']));
                break;
            default:
                http_response_code(404);
                $data['page'] = 'not-found';
        }
        return $data;
    }

    private function saveVehicle(): void
    {
        $id = (int) ($_POST['vehicle_id'] ?? 0);
        $image = null;
        if ($id > 0) {
            $query = $this->db->prepare('SELECT image FROM vehicles WHERE vehicle_id = ?');
            $query->execute([$id]);
            $existing = $query->fetch();
            if (!$existing) {
                throw new InvalidArgumentException('Vehicle not found.');
            }
            $image = $existing['image'];
        }
        if (!empty($_FILES['image']['name'])) {
            $upload = $_FILES['image'];
            if ($upload['error'] !== UPLOAD_ERR_OK || $upload['size'] > 3 * 1024 * 1024 || !is_uploaded_file($upload['tmp_name'])) {
                throw new InvalidArgumentException('Vehicle images must be no larger than 3 MB.');
            }
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($upload['tmp_name']);
            $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            if (!isset($extensions[$mime])) {
                throw new InvalidArgumentException('Upload a JPEG, PNG, or WebP image.');
            }
            $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
            $destination = dirname(__DIR__, 2) . '/public/uploads/' . $filename;
            if (!move_uploaded_file($upload['tmp_name'], $destination)) {
                throw new RuntimeException('The uploaded image could not be saved.');
            }
            $image = 'uploads/' . $filename;
        }

        $this->vehicles->save($id > 0 ? $id : null, [
            'category_id' => $_POST['category_id'] ?? 0,
            'vehicle_name' => $_POST['vehicle_name'] ?? '',
            'brand' => $_POST['brand'] ?? '',
            'manufacture_year' => $_POST['manufacture_year'] ?? '',
            'registration_number' => $_POST['registration_number'] ?? '',
            'transmission' => $_POST['transmission'] ?? '',
            'fuel_type' => $_POST['fuel_type'] ?? '',
            'seating_capacity' => $_POST['seating_capacity'] ?? 0,
            'daily_price' => $_POST['daily_price'] ?? '',
            'description' => $_POST['description'] ?? '',
            'image' => $image ?: null,
            'availability_status' => $_POST['availability_status'] ?? '',
        ]);
    }

    private function exportBookings(): never
    {
        $from = $this->reportDate((string) ($_GET['from'] ?? ''), '-30 days');
        $to = $this->reportDate((string) ($_GET['to'] ?? ''), 'today');
        if ($from > $to) {
            throw new InvalidArgumentException('Report start date must not be after end date.');
        }
        $query = $this->db->prepare(
            "SELECT b.booking_id, CONCAT_WS(' ', u.first_name, u.last_name) AS full_name, u.email,
                    v.vehicle_name, b.pickup_date, b.return_date, b.total_days, b.total_amount,
                    {$this->bookingStatusExpression()} AS booking_status
             FROM bookings b JOIN users u ON u.user_id = b.user_id
             JOIN vehicles v ON v.vehicle_id = b.vehicle_id
             WHERE DATE(b.created_at) BETWEEN ? AND ? ORDER BY b.created_at DESC"
        );
        $query->execute([$from, $to]);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="rental-report-' . $from . '-to-' . $to . '.csv"');
        $output = fopen('php://output', 'wb');
        fputcsv($output, ['Booking ID', 'Customer', 'Email', 'Vehicle', 'Pickup', 'Return', 'Days', 'Estimated total', 'Status']);
        while ($row = $query->fetch(PDO::FETCH_NUM)) {
            foreach ($row as &$cell) {
                if (is_string($cell) && preg_match('/^[\s]*[=+\-@]/', $cell)) {
                    $cell = "'" . $cell;
                }
            }
            unset($cell);
            fputcsv($output, $row);
        }
        fclose($output);
        exit;
    }

    private function bookingStatusExpression(): string
    {
        return "CASE
            WHEN b.booking_status = 'Cancelled' AND (
                SELECT h.new_status FROM booking_status_history h
                WHERE h.booking_id = b.booking_id ORDER BY h.history_id DESC LIMIT 1
            ) = 'Rejected' THEN 'rejected'
            WHEN b.booking_status = 'Confirmed' THEN 'approved'
            ELSE LOWER(b.booking_status)
        END";
    }

    private function reportDate(string $value, string $fallback): string
    {
        if ($value === '') {
            return date('Y-m-d', strtotime($fallback));
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException('Select valid report dates.');
        }
        return $value;
    }
}
