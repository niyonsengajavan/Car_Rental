# Car Rental Management System — Project Report

## Project summary

Drivewell is a responsive car-rental management system implemented with PHP 8.2, PDO, MySQL 8, Bootstrap 5 and JavaScript. It separates public vehicle discovery and customer booking from administrator fleet, customer and booking operations. Docker Compose provides a repeatable local environment, while Jenkins, Prometheus and Grafana configuration support a student CI/CD demonstration.

## Architecture

- **Web entry point:** `public/index.php` loads the application and dispatches form actions and page requests. Apache serves only `public/`.
- **Application services:** `AuthService` handles registration and authentication, `VehicleService` validates and retrieves fleet data, and `BookingService` calculates prices, validates dates and serializes overlap checks.
- **Database:** The app targets the existing `car_rental` schema (`roles`, `users`, `vehicle_categories`, `vehicle_brands`, `vehicles`, `bookings`, `booking_status_history`, and `payments`) and maps its existing column names and enum values. The SQL initializer creates a compatible core schema only for a fresh local/Compose instance.
- **Views and assets:** `views/` contains the responsive layout and application pages; CSS and browser-side booking estimates live under `public/assets/`.
- **Operations:** Docker Compose coordinates Apache/PHP, MySQL, Prometheus and Grafana. `Jenkinsfile` gates deployment on validation and automated tests.

## Implemented workflows

Customers can register and sign in, browse/filter/paginate the vehicle fleet, view vehicle details, submit dated booking requests, view their booking history, cancel pending or approved bookings and edit their profile. Passwords are hashed with PHP's password API.

Administrators are provisioned through a CLI command. The admin dashboard shows fleet, availability, rental, customer and booking counts. Management pages support vehicle/category operations, customer search and account activation, booking status decisions, date-filtered reports and CSV export. Uploaded vehicle images are validated and stored with generated filenames.

Booking amounts are calculated from the number of nights/days between pickup and the exclusive return date multiplied by the vehicle's daily rate. The daily rate is snapshotted at booking time. Pending requests do not reserve a vehicle; a request is rejected if its date range conflicts with an approved or active rental, and approval repeats that check under a vehicle-row lock.

## Security controls

Prepared statements, HTML escaping, role checks, CSRF tokens, password hashing, session ID regeneration and server-side validation are used throughout. Customers cannot read or change another customer's booking. Database errors are logged and generic server errors are shown to users. CSV export neutralizes formula-leading cells. Apache disallows directory listings and PHP execution in the uploads folder.

## Automated tests

The PHPUnit suite covers:

- Customer registration, password hashing, login, invalid credentials and inactive-account rejection.
- Vehicle validation, creation and filtered listing.
- Booking date parsing, rental duration, quote calculations, invalid prices and adjacent-versus-overlapping date intervals.
- Administrator authorization and customer booking ownership policy.

Run using `composer install` followed by `vendor/bin/phpunit --configuration phpunit.xml`. PHPUnit's JUnit XML output is published by Jenkins. The suite uses an in-memory SQLite database and therefore requires PDO SQLite in the CI PHP runtime.

## Deployment and CI/CD

`Dockerfile` builds an Apache/PHP image with PDO MySQL. `docker-compose.yml` runs the application with a persistent MySQL data volume and container health checks. The SQL initialization script runs when the database volume is first created.

The declarative Jenkins pipeline checks out source, installs dependencies, lints PHP, validates Composer metadata, runs and reports PHPUnit tests, builds the app image, deploys on `main`, and requests the application health endpoint. Configure the GitHub push webhook to the Jenkins `/github-webhook/` endpoint and ensure the Jenkins agent has the required PHP, Composer, Docker and network access. Runtime credentials belong in Jenkins or a protected environment file, not Git.

## Monitoring

`/health.php` performs a database connectivity probe. `/metrics.php` exports aggregate Prometheus gauges. Prometheus discovers the app metrics endpoint using the Compose network; Grafana provisions a Prometheus datasource and a starter fleet/bookings dashboard. The dashboard should be opened after the first Prometheus scrape.

## Evidence and demonstration checklist

No hosted GitHub repository, Jenkins server, or deployment credentials were provided. Therefore this source tree does not claim a completed remote webhook execution or a live public deployment. Demonstrate and capture screenshots after running the system:

1. Fleet listing and filtered results at `http://localhost:8080`.
2. Customer booking history and administrator dashboard.
3. Successful Jenkins build with the published PHPUnit report.
4. Grafana **Car Rental Overview** dashboard and Prometheus target status.

Record the actual environment, build number, test totals and deployment URL in this section when the demonstration environment is available.

## Known scope boundaries

Payments are represented in the relational schema but no payment gateway is connected. The sample monitoring endpoint exposes business counters rather than host/container resource metrics; deploy node/container exporters separately if infrastructure metrics are required. The initial Jenkins deployment is suitable for a single-host student demonstration and must be adapted to a secured production environment.
