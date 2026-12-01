<?php
// Visit record with medicines given or sold (FR-09, FR-13, FR-19) and the pet's vaccination tracker (FR-10)
$root = '../';
require __DIR__ . '/../includes/init.php';
require __DIR__ . '/../includes/records.php';
$me = require_role('admin');

$id = (int) ($_GET['id'] ?? 0);
$a = row(
    'SELECT a.*, p.name AS pet_name, p.species, p.breed, p.age, p.weight_kg, p.photo, p.pet_id, u.full_name AS owner_name, v.full_name AS vet_name
       FROM appointments a JOIN pets p ON p.pet_id = a.pet_id JOIN users u ON u.user_id = p.owner_id JOIN vets v ON v.vet_id = a.vet_id
      WHERE a.appointment_id = ?',
    [$id]
);
if (!$a) {
    flash('Appointment not found.', 'danger');
    redirect('appointments.php');
}
$record = row('SELECT * FROM visit_records WHERE appointment_id = ?', [$id]);
$items = rows('SELECT * FROM inventory_items ORDER BY name');
$error = '';

if (is_post()) {
    check_csrf();
    $action = post('action');

    if ($action === 'status' && in_array(post('status'), ['Confirmed', 'Completed'], true)) {
        $from = post('status') === 'Confirmed' ? 'Pending' : 'Confirmed';
        q('UPDATE appointments SET status = ? WHERE appointment_id = ? AND status = ?', [post('status'), $id, $from]);
        flash('Appointment is now ' . post('status') . '.');
        redirect('visit.php?id=' . $id);
    }

    if ($action === 'vaccine') {
        $error = save_vaccine((int) $a['pet_id']);
        if (!$error) {
            flash('Vaccine saved.');
            redirect('visit.php?id=' . $id);
        }
    }

    if ($action === 'visit' && !$record && in_array($a['status'], ['Confirmed', 'Completed'], true)) {
        $diagnosis = post('diagnosis');
        // Medicines: item_id[] and qty[] rows from the form; the same item twice is added together
        $wanted = [];
        foreach ((array) ($_POST['item_id'] ?? []) as $i => $itemId) {
            $itemId = (int) $itemId;
            $qty = (int) ($_POST['qty'][$i] ?? 0);
            if ($itemId > 0) {
                $wanted[$itemId] = ($wanted[$itemId] ?? 0) + max($qty, 0);
            }
        }
        if ($diagnosis === '') {
            $error = 'Please enter the diagnosis.';
        } elseif (in_array(0, $wanted, true)) {
            $error = 'Please enter a quantity of at least 1 for each medicine.';
        } else {
            $pdo->beginTransaction();
            $given = [];
            foreach ($wanted as $itemId => $qty) {
                $item = row('SELECT * FROM inventory_items WHERE item_id = ? FOR UPDATE', [$itemId]);
                if (!$item || (int) $item['stock'] < $qty) {
                    $error = 'Not enough stock for ' . ($item['name'] ?? 'an item') . ': only ' . ($item['stock'] ?? 0) . ' left.';
                    break;
                }
                // Deduct from stock (FR-13). Stock never goes below zero.
                q('UPDATE inventory_items SET stock = stock - ? WHERE item_id = ?', [$qty, $itemId]);
                $given[] = $item['name'] . ' x ' . $qty;
            }
            if ($error) {
                $pdo->rollBack();
            } else {
                q('INSERT INTO visit_records (appointment_id, diagnosis, treatment, prescription, medicines_given) VALUES (?, ?, ?, ?, ?)',
                  [$id, $diagnosis, post('treatment') ?: null, post('prescription') ?: null, $given ? mb_substr(implode(', ', $given), 0, 255) : null]);
                if (!empty($_POST['mark_completed']) && $a['status'] === 'Confirmed') {
                    q("UPDATE appointments SET status = 'Completed' WHERE appointment_id = ?", [$id]);
                }
                $pdo->commit();
                flash('Visit record saved.');
                redirect('visit.php?id=' . $id);
            }
        }
    }
}

$pet = ['pet_id' => $a['pet_id'], 'name' => $a['pet_name'], 'species' => $a['species'], 'breed' => $a['breed'], 'age' => $a['age'], 'weight_kg' => $a['weight_kg'], 'photo' => $a['photo']];
$itemOptions = '';
foreach ($items as $i) {
    $itemOptions .= '<option value="' . $i['item_id'] . '"' . ((int) $i['stock'] === 0 ? ' disabled' : '') . '>' . e($i['name']) . ' (' . $i['stock'] . ' in stock)</option>';
}

$title = 'Visit record · Little Paws admin';
$layout = 'admin';
$active = 'appointments';
require __DIR__ . '/../includes/header.php';
?>
<a href="appointments.php" class="d-inline-flex align-items-center gap-2 mb-3 fw-medium"><i class="bi bi-arrow-left"></i>Back to appointments</a>
<div class="lp-card lp-card-lg mb-4">
  <div class="d-flex flex-wrap align-items-center gap-3">
    <?= pet_avatar($pet, 'lg') ?>
    <div class="flex-grow-1"><h1 class="h3 m-0">Visit · <?= e($a['pet_name']) ?></h1>
      <span class="text-secondary"><?= e(pet_meta($pet)) ?> · Owner: <?= e($a['owner_name']) ?></span><br>
      <span class="text-secondary"><?= e(ucfirst($a['appt_type'])) ?> · <?= fmt_date($a['appt_date'], true) ?>, <?= fmt_time($a['slot_time']) ?> · <?= e($a['vet_name']) ?></span></div>
    <?= status_badge($a['status']) ?>
  </div>
  <div class="lp-stat mt-3">Reason for visit<strong class="fw-medium"><?= e($a['reason']) ?></strong></div>
</div>
<?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>

<div class="row g-4">
  <div class="col-xl-7">
    <?php if ($record): ?>
      <section class="lp-card lp-card-lg"><h2 class="lp-section-title mb-3">Visit record</h2>
        <div class="row g-2 mb-3">
          <?php foreach (['Diagnosis' => $record['diagnosis'], 'Treatment' => $record['treatment'], 'Prescription' => $record['prescription'], 'Medicines given' => $record['medicines_given']] as $label => $value): ?>
            <div class="col-sm-6"><div class="lp-stat h-100"><?= $label ?><strong class="fw-medium"><?= e($value ?: '—') ?></strong></div></div>
          <?php endforeach; ?>
        </div>
        <?php if ($a['status'] === 'Confirmed'): ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="status"><input type="hidden" name="status" value="Completed">
            <button type="submit" class="btn btn-soft-success btn-pill">Mark appointment as Completed</button></form>
        <?php endif; ?>
      </section>
    <?php elseif ($a['status'] === 'Pending'): ?>
      <section class="lp-card lp-card-lg"><h2 class="lp-section-title mb-2">Visit record</h2><p class="text-secondary">Confirm this appointment first, then you can record the visit.</p>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="status"><input type="hidden" name="status" value="Confirmed">
          <button type="submit" class="btn btn-primary btn-pill">Confirm appointment</button></form></section>
    <?php elseif ($a['status'] === 'Cancelled'): ?>
      <section class="lp-card lp-card-lg lp-empty"><i class="bi bi-x-circle"></i>This appointment was cancelled, so it has no visit record.</section>
    <?php else: ?>
      <form method="post" class="lp-card lp-card-lg">
        <?= csrf_field() ?><input type="hidden" name="action" value="visit">
        <h2 class="lp-section-title mb-3">Visit form</h2>
        <div class="mb-3"><label class="form-label" for="diagnosis">Diagnosis</label><textarea class="form-control" id="diagnosis" name="diagnosis" rows="2" required placeholder="What did you find?"><?= e(post('diagnosis')) ?></textarea></div>
        <div class="mb-3"><label class="form-label" for="treatment">Treatment</label><textarea class="form-control" id="treatment" name="treatment" rows="2" placeholder="What was done during the visit?"><?= e(post('treatment')) ?></textarea></div>
        <div class="mb-4"><label class="form-label" for="prescription">Prescription</label><textarea class="form-control" id="prescription" name="prescription" rows="2" placeholder="Medicine, dose and how long"><?= e(post('prescription')) ?></textarea></div>
        <div class="p-3 rounded-4 mb-3" style="background:#f6f8fc">
          <div class="d-flex justify-content-between align-items-center mb-2"><strong>Medicines given or sold</strong><small class="text-secondary">Deducted from stock when saved</small></div>
          <div id="med-rows" class="d-flex flex-column gap-2"></div>
          <button type="button" class="btn btn-link px-0 fw-semibold" id="add-med"><i class="bi bi-plus-lg me-1"></i>Add item</button>
          <template id="med-template">
            <div class="d-flex gap-2 align-items-center lp-med">
              <select class="form-select" name="item_id[]" aria-label="Item"><option value="">Pick an item</option><?= $itemOptions ?></select>
              <input type="number" class="form-control" style="width:100px" name="qty[]" min="1" value="1" aria-label="Quantity">
              <button type="button" class="btn btn-light rounded-circle lp-remove-med" aria-label="Remove item"><i class="bi bi-x-lg"></i></button>
            </div>
          </template>
        </div>
        <div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="mark_completed" name="mark_completed" value="1" <?= $a['status'] === 'Confirmed' ? 'checked' : 'checked disabled' ?>>
          <label class="form-check-label" for="mark_completed">Mark appointment as Completed</label></div>
        <button type="submit" class="btn btn-primary btn-pill px-4 py-2">Save visit record</button>
      </form>
    <?php endif; ?>
  </div>
  <div class="col-xl-5"><section class="lp-card lp-card-lg">
    <h2 class="lp-section-title mb-3">Vaccination tracker</h2>
    <?= vaccine_list((int) $a['pet_id']) ?>
    <?= vaccine_form((int) $a['pet_id']) ?>
  </section></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
