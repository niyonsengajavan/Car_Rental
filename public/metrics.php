<?php
declare(strict_types=1);

require dirname(__DIR__) . '/config/bootstrap.php';
header('Content-Type: text/plain; version=0.0.4; charset=utf-8');
try {
    $db = Database::connection();
    $metrics = [
        'crms_vehicles_total' => 'SELECT COUNT(*) FROM vehicles',
        'crms_customers_total' => "SELECT COUNT(*) FROM users u JOIN roles r ON r.role_id = u.role_id WHERE r.role_name = 'Customer'",
        'crms_bookings_pending' => "SELECT COUNT(*) FROM bookings WHERE booking_status = 'Pending'",
        'crms_bookings_approved' => "SELECT COUNT(*) FROM bookings WHERE booking_status = 'Confirmed'",
        'crms_bookings_active' => "SELECT COUNT(*) FROM bookings WHERE booking_status = 'Active'",
    ];
    foreach ($metrics as $name => $sql) {
        echo "# TYPE {$name} gauge\n{$name} " . (int) $db->query($sql)->fetchColumn() . "\n";
    }
} catch (Throwable $exception) {
    error_log('Metrics collection failed: ' . $exception->getMessage());
    http_response_code(503);
    echo "# Metrics unavailable\n";
}
