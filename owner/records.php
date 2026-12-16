<?php
// Pet medical history: (FR-17)
$root = '../';
require __DIR__ . '/../includes/init.php';
require __DIR__ . '/../includes/records.php';
$me = require_role('owner');

$pets = rows('SELECT * FROM pets WHERE owner_id = ? ORDER BY pet_id', [$me['user_id']]);
$petId = (int) ($_GET['pet'] ?? 0);
$pet = current(array_filter($pets, fn ($p) => (int) $p['pet_id'] === $petId)) ?: ($pets[0] ?? null);

$title = 'Pet records · Little Paws';
$layout = 'owner';
$active = 'records';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
  <div><h1 class="lp-page-title">Pet records</h1><p class="text-secondary m-0">Visit history and vaccines of your pets.</p></div>
  <div class="d-flex flex-wrap gap-2">
    <?php foreach ($pets as $p): ?>
      <a href="?pet=<?= $p['pet_id'] ?>" class="lp-choice<?= $pet && $p['pet_id'] === $pet['pet_id'] ? ' is-on' : '' ?>"><?= e($p['name']) ?></a>
    <?php endforeach; ?>
  </div>
</div>

<?php if (!$pet): ?>
  <div class="lp-card lp-empty"><i class="bi bi-heart"></i>No pets yet. <a href="pets.php">Add a pet</a> to see records here.</div>
<?php else: ?>
  <div class="lp-card lp-card-lg d-flex flex-wrap align-items-center gap-3 mb-4">
    <?= pet_avatar($pet, 'lg') ?>
    <div class="flex-grow-1"><h2 class="h3 m-0"><?= e($pet['name']) ?></h2><span class="text-secondary"><?= e(pet_meta($pet)) ?></span></div>
  </div>
  <section class="lp-card lp-card-lg mb-4"><h2 class="lp-section-title mb-3">Appointments</h2><?= appointment_history((int) $pet['pet_id'], true) ?></section>
  <div class="row g-4">
    <div class="col-lg-7"><section class="lp-card lp-card-lg h-100"><h2 class="lp-section-title mb-3">Visit history</h2><?= visit_history((int) $pet['pet_id']) ?></section></div>
    <div class="col-lg-5"><section class="lp-card lp-card-lg h-100"><h2 class="lp-section-title mb-3">Vaccination tracker</h2><?= vaccine_list((int) $pet['pet_id']) ?>
      <a href="book.php?type=vaccination&pet=<?= $pet['pet_id'] ?>" class="btn btn-soft btn-pill w-100 mt-3">Book a vaccination</a></section></div>
  </div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
