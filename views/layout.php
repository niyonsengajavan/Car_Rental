<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Browse vehicles and manage car rental bookings.">
    <title><?= e(ucfirst(str_replace('-', ' ', $page))) ?> | Drivewell Rentals</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="assets/css/app.css" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark site-nav sticky-top">
    <div class="container">
        <a class="navbar-brand fw-bold" href="index.php"><i class="fa-solid fa-car-side me-2"></i>DRIVEWELL</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav" aria-label="Toggle navigation"><span class="navbar-toggler-icon"></span></button>
        <div class="collapse navbar-collapse" id="mainNav">
            <div class="navbar-nav ms-auto align-items-lg-center gap-lg-2">
                <a class="nav-link" href="index.php?page=vehicles">Our cars</a>
                <?php if (($user['role'] ?? '') === 'admin'): ?>
                    <a class="nav-link" href="index.php?page=dashboard">Dashboard</a>
                    <a class="nav-link" href="index.php?page=admin-vehicles">Vehicles</a>
                    <a class="nav-link" href="index.php?page=bookings">Bookings</a>
                    <a class="nav-link" href="index.php?page=customers">Customers</a>
                    <a class="nav-link" href="index.php?page=reports">Reports</a>
                <?php elseif ($user): ?>
                    <a class="nav-link" href="index.php?page=bookings">My bookings</a>
                <?php endif; ?>
                <?php if ($user): ?>
                    <a class="nav-link" href="index.php?page=profile"><i class="fa-regular fa-user me-1"></i><?= e($user['full_name']) ?></a>
                    <form method="post" action="index.php" class="d-inline">
                        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="logout">
                        <button class="btn btn-sm btn-outline-light ms-lg-2">Log out</button>
                    </form>
                <?php else: ?>
                    <a class="nav-link" href="index.php?page=login">Log in</a>
                    <a class="btn btn-sm btn-accent ms-lg-2" href="index.php?page=register">Create account</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>
<?php if (is_array($flashMessage)): ?>
    <div class="container mt-3"><div class="alert alert-<?= e($flashMessage['type']) ?> alert-dismissible fade show" role="alert">
        <?= e($flashMessage['message']) ?><button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div></div>
<?php endif; ?>
<main><?php require __DIR__ . '/page.php'; ?></main>
<footer class="site-footer mt-5"><div class="container py-4 d-flex flex-column flex-md-row justify-content-between gap-2">
    <span><i class="fa-solid fa-road me-2"></i>Drivewell Rentals</span><span>Reliable journeys start here.</span>
</div></footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/app.js"></script>
</body>
</html>
