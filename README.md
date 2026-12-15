# Drivewell Car Rental Management System

A PHP 8.2, MySQL 8 and Bootstrap 5 rental management application. Customers can find vehicles, request and track bookings, and update their profiles. Administrators can manage vehicles and categories, customers, booking decisions and date-filtered CSV reports.

## Features

- Role-aware customer and administrator sign-in, secure password hashing, session ID rotation and CSRF-protected state changes.
- Searchable, paginated fleet listings with category and price filters, detail pages and rental estimates.
- Administrator vehicle and category CRUD, validated image uploads, dashboard statistics and booking status management.
- Booking date/price validation, per-vehicle transactional locking and overlap checks when requests are submitted and approved.
- Customer booking history/cancellation and profile updates; administrators can activate or deactivate customer accounts.
- Date-filtered booking and estimated revenue reports with CSV export.
- Docker Compose deployment with persistent MySQL, health checks, Prometheus metrics, Grafana datasource and a provisioned dashboard.
- PHPUnit tests for authentication/registration, vehicle creation/listing, access policy, rental calculations, date validation and overlapping date ranges.

## Run locally with Docker Compose

Requirements: Docker Desktop with Compose v2.

1. Copy `.env.example` to `.env`. Change the database, root, and Grafana passwords before exposing the services.
2. From the project root, run:

   ```powershell
   docker compose up --build -d
   docker compose ps
   ```

3. Open `http://localhost:8080`. For a new Compose volume, MySQL creates the compatible core schema in `car_rental` from `database/car_rental_db.sql`.
4. Create an administrator. On PowerShell:

   ```powershell
   $env:CRMS_ADMIN_PASSWORD = Read-Host "Administrator password"
   docker compose exec -e CRMS_ADMIN_PASSWORD app php app/Console/create-admin.php "Rental Admin" admin@example.com
   Remove-Item Env:CRMS_ADMIN_PASSWORD
   ```

   If Compose names the app container differently, find its name with `docker compose ps` and substitute it in the command. Use a unique password of at least 12 characters. (The Compose default app container name is `car-rental-crms-app-1`.)
5. Sign in, add vehicles under **Vehicles**, and create customer accounts from **Create account**.

The initialization script only runs on a new, empty Compose database volume. Your existing XAMPP `car_rental` schema already has the required tables, so do not import the starter script over it. For a fresh manually managed MySQL 8 instance, run `mysql -u root -p < database/car_rental_db.sql`.

### Run under XAMPP

Use your existing `car_rental` database; no schema import is needed. If `.env` exists, set `DB_NAME=car_rental`, `DB_HOST=127.0.0.1`, `DB_USER=root`, and an empty `DB_PASSWORD` for the default XAMPP setup. Visit `http://localhost/Car%20Rental/` for the welcome page; sign-in, sign-up, and app links open under `public/`. Ensure PHP has `pdo_mysql`, `mbstring`, and `fileinfo` enabled. The project root is not the Apache document root; serve the `public/` directory in production.

## Testing and validation

Install Composer dependencies and run the focused suite:

```powershell
composer install
vendor/bin/phpunit --configuration phpunit.xml
```

The tests use PDO SQLite for isolated service tests. The CI PHP installation must therefore enable `pdo_sqlite` as well as `pdo_mysql`, `mbstring`, and `fileinfo`. The Jenkins validation stage runs `php -l` over PHP source, validates Composer metadata, and publishes PHPUnit's JUnit XML report.

## CI/CD with Jenkins and GitHub

1. Push this project to GitHub and create a Jenkins **Pipeline** or **Multibranch Pipeline** job with the repository URL and suitable GitHub credentials.
2. Install Jenkins' GitHub and Pipeline plugins; provision an agent with PHP 8.2, Composer, Docker Engine/Compose, and `curl`.
3. For a standard Pipeline job, configure the GitHub project URL and enable **GitHub hook trigger for GITScm polling**. Add this repository webhook: `https://<jenkins-host>/github-webhook/`, content type `application/json`, push events. A reachable HTTPS Jenkins URL is required.
4. Configure Jenkins access to the Docker daemon. Supply runtime secrets through the job/agent environment or a protected `.env` outside source control. Do not commit credentials.
5. The Jenkinsfile checks out, installs dependencies, validates PHP and Composer, runs PHPUnit, builds the image, and deploys/verifies only on the `main` branch. Tests and validation must pass before deployment.

The sample Jenkins deployment uses Compose's development fallback credentials when no protected environment is supplied. Override these before using it beyond a local demonstration; deploy on a dedicated host because Compose publishes web, Prometheus, and Grafana ports.

## Monitoring and health

- Application health: `GET /health.php` returns JSON and checks the database connection.
- Application metrics: `GET /metrics.php` exposes low-cardinality Prometheus gauges for vehicles, customers and bookings by selected statuses.
- Prometheus: `http://localhost:9090`; scrape configuration is in `monitoring/prometheus.yml`.
- Grafana: `http://localhost:3000`; default local login is `admin` / `crms-grafana-local` unless overridden. The provisioned **Car Rental Overview** dashboard queries Prometheus.

Change default monitoring credentials before exposing these ports. Metrics intentionally contain aggregate counts only.

## Security and operations notes

- Every database operation uses PDO prepared statements. HTML output is escaped and mutation forms carry CSRF tokens.
- Only administrators can access management routes; customers can see and cancel only their own eligible bookings.
- Approval and booking-request checks use a database transaction and vehicle row lock to serialize concurrent reservations. Date ranges use an exclusive return date.
- Image uploads are limited to 3 MB, checked by MIME type, renamed randomly, and served from a directory that denies PHP execution.
- The report revenue figure is an estimate based on approved, active and completed booking totals. No payment gateway or payment collection is implemented; the payments table is ready for future integration.
- Public registration creates customer accounts only. Provision the first administrator with the CLI command above; admin passwords are not stored in source.

See [REPORT.md](REPORT.md) for architecture, implementation, test and deployment notes.
