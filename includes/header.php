<?php
// Top of every page.
$user = current_user();
$layout = $layout ?? 'plain';
$active = $active ?? '';
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?? 'Little Paws') ?></title>
<link rel="icon" href="<?= base_url('assets/img/icon.png') ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="<?= base_url('assets/vendor/bootstrap/bootstrap.min.css') ?>">
<link rel="stylesheet" href="<?= base_url('assets/vendor/bootstrap-icons/bootstrap-icons.min.css') ?>">
<link rel="stylesheet" href="<?= base_url('assets/css/style.css') ?>">
</head>
<body>
<?php if ($layout === 'owner'):
    $links = ['dashboard' => ['Dashboard', 'owner/dashboard.php'], 'book' => ['Book appointment', 'owner/book.php'],
              'pets' => ['My pets', 'owner/pets.php'], 'records' => ['Pet records', 'owner/records.php']];
    $initials = implode('', array_map(fn ($w) => $w[0] ?? '', explode(' ', $user['full_name'])));
?>
<nav class="navbar navbar-expand-lg lp-topbar"><div class="container-xl">
  <a class="navbar-brand" href="<?= base_url('owner/dashboard.php') ?>" aria-label="Little Paws dashboard"><img src="<?= base_url('assets/img/logo.png') ?>" alt="Little Paws" class="lp-logo"></a>
  <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#lpNav" aria-controls="lpNav" aria-expanded="false" aria-label="Open menu"><i class="bi bi-list fs-2"></i></button>
  <div class="collapse navbar-collapse" id="lpNav">
    <ul class="navbar-nav mx-auto lp-pillnav">
      <?php foreach ($links as $key => [$label, $href]): ?>
        <li class="nav-item"><a class="nav-link<?= $key === $active ? ' active' : '' ?>" <?= $key === $active ? 'aria-current="page"' : '' ?> href="<?= base_url($href) ?>"><?= $label ?></a></li>
      <?php endforeach; ?>
    </ul>
    <div class="dropdown">
      <button class="btn lp-userchip dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><span class="lp-initials"><?= e(strtoupper(substr($initials, 0, 2))) ?></span><?= e($user['full_name']) ?></button>
      <ul class="dropdown-menu dropdown-menu-end"><li><a class="dropdown-item" href="<?= base_url('logout.php') ?>"><i class="bi bi-box-arrow-right me-2"></i>Log out</a></li></ul>
    </div>
  </div>
</div></nav>
<main class="container-xl py-4 py-lg-5">
<?php elseif ($layout === 'admin'):
    $links = ['dashboard' => ['Dashboard', 'admin/dashboard.php', 'bi-grid'], 'appointments' => ['Appointments', 'admin/appointments.php', 'bi-calendar3'],
              'pets' => ['Pets and vaccines', 'admin/pets.php', 'bi-heart-pulse'], 'inventory' => ['Inventory', 'admin/inventory.php', 'bi-box-seam'],
              'vets' => ['Vets', 'admin/vets.php', 'bi-people'], 'reminders' => ['Reminders', 'admin/reminders.php', 'bi-envelope']];
?>
<div class="lp-admin">
  <div id="lp-sidebar">
    <div class="d-lg-none lp-mobilebar"><a href="<?= base_url('admin/dashboard.php') ?>"><img src="<?= base_url('assets/img/logo.png') ?>" alt="Little Paws" class="lp-logo"></a>
      <button class="btn border-0" type="button" data-bs-toggle="offcanvas" data-bs-target="#lpSide" aria-controls="lpSide" aria-label="Open menu"><i class="bi bi-list fs-2"></i></button></div>
    <aside class="offcanvas-lg offcanvas-start lp-sidebar" tabindex="-1" id="lpSide" aria-label="Admin menu">
      <div class="d-flex align-items-center justify-content-between px-2 mb-4"><a href="<?= base_url('admin/dashboard.php') ?>"><img src="<?= base_url('assets/img/logo.png') ?>" alt="Little Paws" class="lp-logo"></a>
        <button type="button" class="btn-close d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#lpSide" aria-label="Close"></button></div>
      <nav class="d-flex flex-column gap-1">
        <?php foreach ($links as $key => [$label, $href, $icon]): ?>
          <a class="lp-sidelink<?= $key === $active ? ' active' : '' ?>" <?= $key === $active ? 'aria-current="page"' : '' ?> href="<?= base_url($href) ?>"><i class="bi <?= $icon ?>"></i><?= $label ?></a>
        <?php endforeach; ?>
      </nav>
      <div class="mt-auto pt-4">
        <div class="lp-profile"><span class="lp-initials lp-initials-dark"><?= e(substr($user['full_name'], 0, 1)) ?></span><span class="d-flex flex-column lh-sm"><strong><?= e($user['full_name']) ?></strong><small class="text-secondary">Admin / Vet</small></span></div>
        <a href="<?= base_url('logout.php') ?>" class="btn btn-link text-secondary text-decoration-none mt-2"><i class="bi bi-box-arrow-right me-2"></i>Log out</a>
      </div>
    </aside>
  </div>
  <main class="lp-admin-main">
<?php endif; ?>
