<?php

$root = '../';
require __DIR__ . '/../includes/init.php';
$me = require_role('admin');

//Status changes

    if (is_post()) {
    check_csrf();
    if (post('action') === 'cancel') {
        $reason = posted_cancel_reason();
        $a = row('SELECT a.*, p.name AS pet_name FROM appointments a JOIN pets p ON p.pet_id = a.pet_id WHERE appointment_id = ?', [(int) post('appointment_id')]);
        if ($reason === '') {
            flash('Please give a reason for cancelling.', 'danger');
        } elseif ($a && cancel_appointment((int) $a['appointment_id'], 'admin', $reason)) {
            flash($a['pet_name'] . '\'s appointment was cancelled. The owner sees the reason and can book again.' . email_note());
        } else {
            flash('This appointment can no longer be cancelled.', 'danger');
        }
        redirect($_SERVER['REQUEST_URI']);
    }
    $a = row('SELECT a.*, p.name AS pet_name FROM appointments a JOIN pets p ON p.pet_id = a.pet_id WHERE appointment_id = ?', [(int) post('appointment_id')]);
    $new = post('status');
    try {
        if (!$a) {
            throw new ClinicError('Appointment not found.');
        }
        set_appointment_status((int) $a['appointment_id'], $new);
        flash($a['pet_name'] . '\'s appointment is now ' . $new . '.' . email_note());
    } catch (ClinicError $ex) {
        flash('This appointment cannot be changed to ' . $new . '.', 'danger');
    }
    redirect($_SERVER['REQUEST_URI']);
}

$status = in_array($_GET['status'] ?? '', ['Pending', 'Confirmed', 'Completed', 'Cancelled'], true) ? $_GET['status'] : '';
$vetId = (int) ($_GET['vet'] ?? 0);
$date = valid_date((string) ($_GET['date'] ?? '')) ? $_GET['date'] : '';
$search = trim((string) ($_GET['q'] ?? ''));

$where = ['1 = 1'];
$params = [];
if ($vetId) { $where[] = 'a.vet_id = ?'; $params[] = $vetId; }
if ($date) { $where[] = 'a.appt_date = ?'; $params[] = $date; }
if ($search !== '') { $where[] = '(p.name LIKE ? OR u.full_name LIKE ?)'; $params[] = "%$search%"; $params[] = "%$search%"; }
$list = rows(
    'SELECT a.*, p.name AS pet_name, u.full_name AS owner_name, v.full_name AS vet_name,
            (SELECT COUNT(*) FROM visit_records r WHERE r.appointment_id = a.appointment_id) AS has_record
       FROM appointments a JOIN pets p ON p.pet_id = a.pet_id JOIN users u ON u.user_id = p.owner_id JOIN vets v ON v.vet_id = a.vet_id
      WHERE ' . implode(' AND ', $where) . '
      ORDER BY (a.appt_date < CURDATE()), IF(a.appt_date < CURDATE(), NULL, a.appt_date), a.appt_date DESC, a.slot_time',
    $params
);
$counts = ['' => count($list)];
foreach ($list as $a) { $counts[$a['status']] = ($counts[$a['status']] ?? 0) + 1; }
$shown = $status ? array_filter($list, fn ($a) => $a['status'] === $status) : $list;
$vets = rows('SELECT * FROM vets ORDER BY full_name');
$keep = fn (array $change) => '?' . http_build_query(array_filter(array_merge(['status' => $status, 'vet' => $vetId ?: '', 'date' => $date, 'q' => $search], $change)));

$title = 'Appointments · Little Paws admin';
$layout = 'admin';
$active = 'appointments';
require __DIR__ . '/../includes/header.php';
?>
<div class="mb-4"><h1 class="lp-page-title">Appointments</h1><p class="text-secondary m-0">Confirm, cancel or mark appointments as Completed. Owners see the new status on their dashboard.</p></div>
<div class="lp-card mb-3 d-flex flex-wrap gap-3 justify-content-between align-items-center">
  <div class="d-flex flex-wrap gap-2">
    <?php foreach (['' => 'All', 'Pending' => 'Pending', 'Confirmed' => 'Confirmed', 'Completed' => 'Completed', 'Cancelled' => 'Cancelled'] as $key => $label): ?>
      <a href="<?= e($keep(['status' => $key])) ?>" class="lp-choice<?= $status === $key ? ' is-on' : '' ?>"><?= $label ?> · <?= $counts[$key] ?? 0 ?></a>
    <?php endforeach; ?>
  </div>
  <form class="d-flex flex-wrap gap-2 flex-grow-1 justify-content-xxl-end" method="get">
    <?php if ($status): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
    <input type="search" class="form-control" style="max-width:220px" name="q" value="<?= e($search) ?>" placeholder="Search pet or owner" aria-label="Search pet or owner">
    <select class="form-select" style="max-width:200px" name="vet" aria-label="Filter by vet" onchange="this.form.submit()">
      <option value="">All vets</option>
      <?php foreach ($vets as $v): ?><option value="<?= $v['vet_id'] ?>" <?= (int) $v['vet_id'] === $vetId ? 'selected' : '' ?>><?= e($v['full_name']) ?></option><?php endforeach; ?>
    </select>
    <input type="date" class="form-control" style="max-width:170px" name="date" value="<?= e($date) ?>" aria-label="Filter by date" onchange="this.form.submit()">
    <button type="submit" class="btn btn-soft btn-pill">Filter</button>
    <?php if ($vetId || $date || $search): ?><a href="appointments.php" class="btn btn-link">Clear</a><?php endif; ?>
  </form>
</div>
<section class="lp-card lp-card-lg"><div class="table-responsive"><table class="table lp-table">
  <thead><tr><th>Date and time</th><th>Pet and owner</th><th>Type</th><th>Vet</th><th>Reason for visit</th><th>Status</th><th>Actions</th></tr></thead>
  <tbody>
    <?php foreach ($shown as $a): ?>
      <tr>
        <td class="text-nowrap"><?= fmt_short($a['appt_date']) ?><br><small class="text-secondary"><?= fmt_time($a['slot_time']) ?></small></td>
        <td><strong class="fw-semibold"><?= e($a['pet_name']) ?></strong><br><small class="text-secondary"><?= e($a['owner_name']) ?></small></td>
        <td><?= e(ucfirst($a['appt_type'])) ?></td><td class="text-nowrap"><?= e($a['vet_name']) ?></td>
        <td class="text-secondary" style="max-width:220px"><?= e($a['reason']) ?></td>
        <td><?= status_badge($a['status']) ?><?= cancel_note($a, false) ?></td>
        <td><div class="d-flex flex-wrap gap-1">
          <?php
          $buttons = [];
          if ($a['status'] === 'Pending') { $buttons = [['Confirmed', 'Confirm', 'btn-primary']]; }
          if ($a['status'] === 'Confirmed') { $buttons = [['Completed', 'Mark completed', 'btn-soft-success']]; }
          if ($a['status'] === 'Confirmed'): ?><a class="btn btn-sm btn-pill btn-navy" href="visit.php?id=<?= $a['appointment_id'] ?>">Record visit</a><?php endif;
          foreach ($buttons as [$new, $label, $class]): ?>
            <form method="post">
              <?= csrf_field() ?><input type="hidden" name="appointment_id" value="<?= $a['appointment_id'] ?>"><input type="hidden" name="status" value="<?= $new ?>">
              <button type="submit" class="btn btn-sm btn-pill <?= $class ?>"><?= $label ?></button>
            </form>
          <?php endforeach;
          if (in_array($a['status'], ['Pending', 'Confirmed'], true)): ?>
            <button type="button" class="btn btn-sm btn-pill btn-soft-danger" data-cancel-id="<?= $a['appointment_id'] ?>" data-cancel-note="<?= e($a['pet_name'] . ' (' . $a['owner_name'] . ') with ' . $a['vet_name'] . ', ' . fmt_short($a['appt_date']) . ', ' . fmt_time($a['slot_time']) . '. The owner will see your reason.') ?>">Cancel</button>
          <?php endif;
          if ($a['status'] === 'Completed'): ?><a class="btn btn-sm btn-pill btn-soft" href="visit.php?id=<?= $a['appointment_id'] ?>"><?= $a['has_record'] ? 'View record' : 'Add visit record' ?></a><?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$shown): ?><tr><td colspan="7" class="lp-empty"><i class="bi bi-calendar"></i>No appointments match.</td></tr><?php endif; ?>
  </tbody>
</table></div></section>
<?= cancel_modal(ADMIN_CANCEL_REASONS, 'Cancel this appointment?') ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
