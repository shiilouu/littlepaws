<?php
// Pets and vaccines: any pet's visit history and vaccination tracker (FR-10, FR-17)
$root = '../';
require __DIR__ . '/../includes/init.php';
require __DIR__ . '/../includes/records.php';
$me = require_role('admin');

$search = trim((string) ($_GET['q'] ?? ''));
$pets = rows(
    'SELECT p.*, u.full_name AS owner_name FROM pets p JOIN users u ON u.user_id = p.owner_id
      WHERE p.name LIKE ? OR u.full_name LIKE ? ORDER BY p.name',
    ["%$search%", "%$search%"]
);
$pet = row('SELECT p.*, u.full_name AS owner_name FROM pets p JOIN users u ON u.user_id = p.owner_id WHERE p.pet_id = ?', [(int) ($_GET['pet'] ?? 0)]);
$error = '';

if (is_post() && $pet && post('action') === 'vaccine') {
    check_csrf();
    $error = save_vaccine((int) $pet['pet_id']);
    if (!$error) {
        flash('Vaccine saved.');
        redirect('pets.php?pet=' . $pet['pet_id']);
    }
}

$title = 'Pets and vaccines · Little Paws admin';
$layout = 'admin';
$active = 'pets';
require __DIR__ . '/../includes/header.php';
?>
<div class="mb-4"><h1 class="lp-page-title">Pets and vaccines</h1><p class="text-secondary m-0">Find a pet to see its visit history and vaccination tracker, or record a vaccine.</p></div>
<div class="row g-4">
  <div class="col-lg-4"><section class="lp-card">
    <form method="get" class="mb-3"><?php if ($pet): ?><input type="hidden" name="pet" value="<?= $pet['pet_id'] ?>"><?php endif; ?>
      <input type="search" class="form-control" name="q" value="<?= e($search) ?>" placeholder="Search pet or owner" aria-label="Search pet or owner"></form>
    <div class="d-flex flex-column gap-1" style="max-height:70vh;overflow:auto">
      <?php foreach ($pets as $p): ?>
        <a href="?pet=<?= $p['pet_id'] ?><?= $search !== '' ? '&q=' . urlencode($search) : '' ?>" class="d-flex align-items-center gap-3 p-2 rounded-4 text-body <?= $pet && $pet['pet_id'] === $p['pet_id'] ? 'lp-tone-blue' : '' ?>">
          <?= pet_avatar($p, 'sm') ?><span class="d-flex flex-column lh-sm"><strong><?= e($p['name']) ?></strong><small class="text-secondary"><?= e($p['owner_name']) ?> · <?= e(ucfirst($p['species'])) ?></small></span></a>
      <?php endforeach; ?>
      <?php if (!$pets): ?><p class="text-secondary small p-2 m-0">No pets match.</p><?php endif; ?>
    </div>
  </section></div>
  <div class="col-lg-8">
    <?php if (!$pet): ?>
      <div class="lp-card lp-empty"><i class="bi bi-heart-pulse"></i>Pick a pet on the left.</div>
    <?php else: ?>
      <div class="lp-card lp-card-lg d-flex flex-wrap align-items-center gap-3 mb-4"><?= pet_avatar($pet, 'lg') ?>
        <div><h2 class="h3 m-0"><?= e($pet['name']) ?></h2><span class="text-secondary"><?= e(pet_meta($pet)) ?> · Owner: <?= e($pet['owner_name']) ?></span></div></div>
      <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
      <section class="lp-card lp-card-lg mb-4"><h2 class="lp-section-title mb-3">Appointments</h2><?= appointment_history((int) $pet['pet_id'], false) ?></section>
      <div class="row g-4">
        <div class="col-xl-6"><section class="lp-card lp-card-lg h-100"><h2 class="lp-section-title mb-3">Vaccination tracker</h2><?= vaccine_list((int) $pet['pet_id']) ?><?= vaccine_form((int) $pet['pet_id']) ?></section></div>
        <div class="col-xl-6"><section class="lp-card lp-card-lg h-100"><h2 class="lp-section-title mb-3">Visit history</h2><?= visit_history((int) $pet['pet_id']) ?></section></div>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
