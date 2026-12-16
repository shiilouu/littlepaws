<?php
// Manage vets: add, edit and deactivate (FR-20)
$root = '../';
require __DIR__ . '/../includes/init.php';
$me = require_role('admin');

$error = '';
$form = ['vet_id' => 0, 'full_name' => '', 'specialization' => '', 'email' => '', 'is_active' => 1];
if (isset($_GET['edit'])) {
    $form = row('SELECT * FROM vets WHERE vet_id = ?', [(int) $_GET['edit']]) ?? $form;
}

if (is_post()) {
    check_csrf();
    $id = (int) post('vet_id');
    if (post('action') === 'toggle') {
        q('UPDATE vets SET is_active = NOT is_active WHERE vet_id = ?', [$id]);
        $vet = row('SELECT * FROM vets WHERE vet_id = ?', [$id]);
        flash($vet['full_name'] . ($vet['is_active'] ? ' can be booked again.' : ' is now inactive and hidden from booking.'));
        redirect('vets.php');
    }
    $form = ['vet_id' => $id, 'full_name' => post('full_name'), 'specialization' => post('specialization'), 'email' => strtolower(post('email')), 'is_active' => empty($_POST['is_active']) ? 0 : 1];
    if ($form['full_name'] === '') {
        $error = 'Please enter the vet\'s name.';
    } elseif ($form['email'] !== '' && !filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        $values = [mb_substr($form['full_name'], 0, 100), $form['specialization'] !== '' ? mb_substr($form['specialization'], 0, 100) : null,
                   $form['email'] !== '' ? mb_substr($form['email'], 0, 150) : null, $form['is_active']];
        if ($id) {
            q('UPDATE vets SET full_name = ?, specialization = ?, email = ?, is_active = ? WHERE vet_id = ?', [...$values, $id]);
            flash('Vet updated.');
        } else {
            q('INSERT INTO vets (full_name, specialization, email, is_active) VALUES (?, ?, ?, ?)', $values);
            flash('Vet added.');
        }
        redirect('vets.php');
    }
}

$vets = rows(
    "SELECT v.*, (SELECT COUNT(*) FROM appointments a WHERE a.vet_id = v.vet_id AND a.appt_date = ? AND a.status <> 'Cancelled') AS today_count
       FROM vets v ORDER BY v.is_active DESC, v.full_name",
    [today()]
);
$tones = ['blue', 'lavender', 'butter', 'mint'];

$title = 'Vets · Little Paws admin';
$layout = 'admin';
$active = 'vets';
require __DIR__ . '/../includes/header.php';
?>
<div class="mb-4"><h1 class="lp-page-title">Vets</h1><p class="text-secondary m-0">Owners can only book active vets. Deactivated vets stay in the records.</p></div>
<div class="row g-4 align-items-start">
  <div class="col-xl-8"><div class="row g-3">
    <?php foreach ($vets as $v):
      $initials = implode('', array_map(fn ($w) => $w[0] ?? '', array_slice(explode(' ', preg_replace('/^Dr\.?\s*/i', '', $v['full_name'])), 0, 2))); ?>
      <div class="col-md-6"><div class="lp-card h-100 d-flex flex-column gap-3" style="<?= $v['is_active'] ? '' : 'background:#eef1f5' ?>">
        <div class="d-flex justify-content-between align-items-start">
          <span class="lp-avatar <?= $v['is_active'] ? 'lp-tone-' . $tones[$v['vet_id'] % 4] : '' ?>" style="<?= $v['is_active'] ? '' : 'background:#dfe3ea;color:#6b7690' ?>"><?= e(strtoupper($initials)) ?></span>
          <?= $v['is_active'] ? '<span class="lp-chip lp-chip-green">Active</span>' : '<span class="lp-chip bg-white text-secondary">Inactive</span>' ?>
        </div>
        <div><strong class="fs-5 d-block<?= $v['is_active'] ? '' : ' text-secondary' ?>"><?= e($v['full_name']) ?></strong><span class="text-secondary"><?= e($v['specialization'] ?: 'Veterinarian') ?></span>
          <?php if ($v['email']): ?><small class="d-block text-secondary"><i class="bi bi-envelope me-1"></i><?= e($v['email']) ?></small><?php endif; ?></div>
        <span class="small text-secondary"><?= $v['is_active'] ? $v['today_count'] . ' appointment' . ($v['today_count'] == 1 ? '' : 's') . ' today' : 'Hidden from booking' ?></span>
        <a href="vet.php?id=<?= $v['vet_id'] ?>" class="btn btn-navy btn-pill mt-auto"><i class="bi bi-calendar-week me-1"></i>Schedule, pets and days off</a>
        <div class="d-flex gap-2">
          <a href="?edit=<?= $v['vet_id'] ?>" class="btn btn-soft btn-pill flex-fill">Edit</a>
          <form method="post" class="flex-fill" <?= $v['is_active'] ? 'data-confirm="Deactivate ' . e($v['full_name']) . '? Owners will no longer see this vet when booking." data-confirm-yes="Deactivate"' : '' ?>>
            <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="vet_id" value="<?= $v['vet_id'] ?>">
            <button type="submit" class="btn btn-pill w-100 <?= $v['is_active'] ? 'btn-soft-danger' : 'btn-soft-success' ?>"><?= $v['is_active'] ? 'Deactivate' : 'Reactivate' ?></button>
          </form>
        </div>
      </div></div>
    <?php endforeach; ?>
  </div></div>
  <div class="col-xl-4"><form method="post" class="lp-card lp-card-lg">
    <?= csrf_field() ?><input type="hidden" name="vet_id" value="<?= (int) $form['vet_id'] ?>">
    <h2 class="h5 mb-3"><?= $form['vet_id'] ? 'Edit ' . e($form['full_name']) : 'Add a vet' ?></h2>
    <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
    <div class="mb-3"><label class="form-label" for="full_name">Full name</label><input class="form-control" id="full_name" name="full_name" value="<?= e($form['full_name']) ?>" maxlength="100" placeholder="Dr. Juan Dela Cruz" required></div>
    <div class="mb-3"><label class="form-label" for="email">Email <span class="text-secondary fw-normal">(copied on reminder emails)</span></label><input type="email" class="form-control" id="email" name="email" value="<?= e($form['email'] ?? '') ?>" maxlength="150" placeholder="vet@littlepaws.test"></div>
    <div class="mb-3"><label class="form-label" for="specialization">Specialization</label><input class="form-control" id="specialization" name="specialization" value="<?= e($form['specialization']) ?>" maxlength="100" placeholder="e.g. General practice"></div>
    <div class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" <?= $form['is_active'] ? 'checked' : '' ?>><label class="form-check-label" for="is_active">Active (can be booked)</label></div>
    <div class="d-flex gap-2"><button type="submit" class="btn btn-primary btn-pill flex-fill">Save vet</button><?php if ($form['vet_id']): ?><a href="vets.php" class="btn btn-light btn-pill">Cancel</a><?php endif; ?></div>
  </form></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
