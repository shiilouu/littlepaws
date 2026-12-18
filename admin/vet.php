<?php
// One vet's schedule, days off and pets (FR-20).
// For the secretary: when a vet is away, mark the dates, see every affected pet and owner,
// cancel those appointments with a reason, and get the owners' emails to inform them.
$root = '../';
require __DIR__ . '/../includes/init.php';
$me = require_role('admin');

$id = (int) ($_GET['id'] ?? 0);
$vet = row('SELECT * FROM vets WHERE vet_id = ?', [$id]);
if (!$vet) {
    flash('Vet not found.', 'danger');
    redirect('vets.php');
}
$from = valid_date((string) ($_GET['from'] ?? '')) ? $_GET['from'] : today();
$to = valid_date((string) ($_GET['to'] ?? '')) ? $_GET['to'] : date('Y-m-d', strtotime('+14 days'));
if ($to < $from) {
    $to = $from;
}
$error = '';

if (is_post()) {
    check_csrf();
    $action = post('action');

    // Mark the vet as not available for a date range
    if ($action === 'away') {
        $start = post('start_date');
        $end = post('end_date') ?: $start;
        $why = mb_substr(post('away_reason'), 0, 255);
        if (!valid_date($start) || !valid_date($end) || $end < $start) {
            $error = 'Please pick a valid start and end date.';
        } elseif ($end < today()) {
            $error = 'These dates have already passed.';
        } else {
            q('INSERT INTO vet_unavailability (vet_id, start_date, end_date, reason) VALUES (?, ?, ?, ?)', [$id, $start, $end, $why ?: null]);
            $cancelled = 0;
            if (!empty($_POST['cancel_affected'])) {
                $note = $vet['full_name'] . ' is not available on this date' . ($why ? " ($why)" : '');
                $affected = rows("SELECT appointment_id FROM appointments WHERE vet_id = ? AND appt_date BETWEEN ? AND ? AND status IN ('Pending', 'Confirmed')", [$id, $start, $end]);
                foreach ($affected as $a) {
                    $cancelled += cancel_appointment((int) $a['appointment_id'], 'admin', $note) ? 1 : 0;
                }
            }
            flash($vet['full_name'] . ' is marked as not available' . ($cancelled ? ", and $cancelled appointment" . ($cancelled === 1 ? ' was' : 's were') . ' cancelled. ' . (emailjs_ready() ? 'Each owner was emailed through EmailJS (see Reminders for the status).' : 'EmailJS is not set up yet, so inform the owners below.') : '. No booking is allowed on these dates.'));
            redirect('vet.php?id=' . $id . '&from=' . $start . '&to=' . $end);
        }
    }

    if ($action === 'remove_away') {
        q('DELETE FROM vet_unavailability WHERE unavailability_id = ? AND vet_id = ?', [(int) post('unavailability_id'), $id]);
        flash('Days off removed. Owners can book these dates again.');
        redirect($_SERVER['REQUEST_URI']);
    }

    // Cancel one appointment from the schedule
    if ($action === 'cancel') {
        $reason = posted_cancel_reason();
        if ($reason === '') {
            flash('Please give a reason for cancelling.', 'danger');
        } elseif (cancel_appointment((int) post('appointment_id'), 'admin', $reason)) {
            flash('Appointment cancelled. The owner sees the reason and can book again.' . email_note());
        }
        redirect($_SERVER['REQUEST_URI']);
    }
}

$periods = rows('SELECT * FROM vet_unavailability WHERE vet_id = ? AND end_date >= ? ORDER BY start_date', [$id, today()]);
$schedule = rows(
    'SELECT a.*, p.name AS pet_name, p.species, u.full_name AS owner_name, u.email AS owner_email
       FROM appointments a JOIN pets p ON p.pet_id = a.pet_id JOIN users u ON u.user_id = p.owner_id
      WHERE a.vet_id = ? AND a.appt_date BETWEEN ? AND ? ORDER BY a.appt_date, a.slot_time',
    [$id, $from, $to]
);
// Owners to inform: everyone with an appointment in this range that is still on, or was just cancelled by the clinic
$toInform = [];
foreach ($schedule as $a) {
    if (in_array($a['status'], ['Pending', 'Confirmed'], true) || ($a['status'] === 'Cancelled' && $a['cancelled_by'] === 'admin')) {
        $toInform[$a['owner_email']] = $a['owner_name'];
    }
}
$mailto = 'mailto:?' . str_replace('+', '%20', http_build_query(array_filter([
    'bcc' => implode(',', array_keys($toInform)),
    'cc' => $vet['email'],
    'subject' => 'Little Paws: update on your appointment with ' . $vet['full_name'],
])));
$pets = rows(
    "SELECT p.pet_id, p.name, p.species, p.breed, p.age, p.weight_kg, p.photo, u.full_name AS owner_name, u.email AS owner_email,
            SUM(a.status = 'Completed') AS visits,
            MAX(CASE WHEN a.status = 'Completed' THEN a.appt_date END) AS last_visit,
            MIN(CASE WHEN a.status IN ('Pending', 'Confirmed') AND a.appt_date >= ? THEN a.appt_date END) AS next_date
       FROM appointments a JOIN pets p ON p.pet_id = a.pet_id JOIN users u ON u.user_id = p.owner_id
      WHERE a.vet_id = ? GROUP BY p.pet_id ORDER BY p.name",
    [today(), $id]
);
$awayDates = fn (string $date) => current(array_filter($periods, fn ($pd) => $date >= $pd['start_date'] && $date <= $pd['end_date'])) ?: null;

$title = $vet['full_name'] . ' · Little Paws admin';
$layout = 'admin';
$active = 'vets';
require __DIR__ . '/../includes/header.php';
?>
<a href="vets.php" class="d-inline-flex align-items-center gap-2 mb-3 fw-medium"><i class="bi bi-arrow-left"></i>Back to vets</a>
<div class="lp-card lp-card-lg mb-4 d-flex flex-wrap align-items-center gap-3">
  <span class="lp-avatar lp-avatar-lg lp-tone-blue"><i class="bi bi-person-badge"></i></span>
  <div class="flex-grow-1">
    <h1 class="h3 m-0"><?= e($vet['full_name']) ?></h1>
    <span class="text-secondary"><?= e($vet['specialization'] ?: 'Veterinarian') ?><?= $vet['email'] ? ' · ' . e($vet['email']) : ' · No email yet' ?></span>
  </div>
  <?= $vet['is_active'] ? '<span class="lp-chip lp-chip-green">Active</span>' : '<span class="lp-chip lp-chip-gray">Inactive</span>' ?>
</div>
<?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>

<div class="row g-4 mb-4">
  <div class="col-xxl-8"><section class="lp-card lp-card-lg h-100">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3">
      <div><h2 class="lp-section-title">Schedule</h2><p class="small text-secondary m-0">Appointments with <?= e($vet['full_name']) ?> from <?= fmt_date($from) ?> to <?= fmt_date($to) ?>.</p></div>
      <form method="get" class="d-flex flex-wrap gap-2 align-items-end">
        <input type="hidden" name="id" value="<?= $id ?>">
        <div><label class="form-label small mb-1" for="from">From</label><input type="date" class="form-control" id="from" name="from" value="<?= e($from) ?>"></div>
        <div><label class="form-label small mb-1" for="to">To</label><input type="date" class="form-control" id="to" name="to" value="<?= e($to) ?>"></div>
        <button type="submit" class="btn btn-soft btn-pill">Show</button>
      </form>
    </div>
    <div class="table-responsive"><table class="table lp-table">
      <thead><tr><th>Date and time</th><th>Pet</th><th>Owner</th><th>Type</th><th>Status</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($schedule as $a): $away = $awayDates($a['appt_date']); ?>
          <tr>
            <td class="text-nowrap"><?= fmt_short($a['appt_date']) ?><br><small class="<?= $away ? 'text-flag fw-semibold' : 'text-secondary' ?>"><?= fmt_time($a['slot_time']) ?><?= $away ? ' · Vet away' : '' ?></small></td>
            <td class="fw-semibold"><?= e($a['pet_name']) ?><br><small class="text-secondary fw-normal"><?= e(ucfirst($a['species'])) ?></small></td>
            <td><?= e($a['owner_name']) ?><br><small class="text-secondary"><?= e($a['owner_email']) ?></small></td>
            <td><?= e(ucfirst($a['appt_type'])) ?></td>
            <td><?= status_badge($a['status']) ?><?= cancel_note($a, false) ?></td>
            <td class="text-end">
              <?php if (in_array($a['status'], ['Pending', 'Confirmed'], true)): ?>
                <button type="button" class="btn btn-sm btn-soft-danger btn-pill" data-cancel-id="<?= $a['appointment_id'] ?>" data-cancel-note="<?= e($a['pet_name'] . ' (' . $a['owner_name'] . '), ' . fmt_short($a['appt_date']) . ', ' . fmt_time($a['slot_time']) . '. The owner will see your reason.') ?>">Cancel</button>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$schedule): ?><tr><td colspan="6" class="lp-empty"><i class="bi bi-calendar"></i>No appointments in these dates.</td></tr><?php endif; ?>
      </tbody>
    </table></div>

    <?php if ($toInform): ?>
      <div class="p-3 rounded-4 mt-2" style="background:#f6f8fc">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
          <strong>Owners to inform (<?= count($toInform) ?>)</strong>
          <div class="d-flex gap-2">
            <button type="button" class="btn btn-sm btn-soft btn-pill" onclick="navigator.clipboard.writeText(document.getElementById('owner-emails').value); this.textContent = 'Copied';">Copy emails</button>
            <a href="<?= e($mailto) ?>" class="btn btn-sm btn-primary btn-pill"><i class="bi bi-envelope me-1"></i>Write email</a>
          </div>
        </div>
        <textarea class="form-control form-control-sm" id="owner-emails" rows="2" readonly aria-label="Owner emails"><?= e(implode(', ', array_keys($toInform))) ?></textarea>
        <p class="small text-secondary mt-2 mb-0">"Write email" opens your email app with the owners in BCC<?= $vet['email'] ? ' and the vet in CC' : '' ?>. Once EmailJS is added, the system will send these emails itself.</p>
      </div>
    <?php endif; ?>
  </section></div>

  <div class="col-xxl-4"><section class="lp-card lp-card-lg h-100">
    <h2 class="lp-section-title mb-1">Days off</h2>
    <p class="small text-secondary">Owners cannot book <?= e($vet['full_name']) ?> on these dates.</p>
    <form method="post" class="mb-4">
      <?= csrf_field() ?><input type="hidden" name="action" value="away">
      <div class="row g-2 mb-2">
        <div class="col-6"><label class="form-label" for="start_date">From</label><input type="date" class="form-control" id="start_date" name="start_date" min="<?= today() ?>" required></div>
        <div class="col-6"><label class="form-label" for="end_date">To</label><input type="date" class="form-control" id="end_date" name="end_date" min="<?= today() ?>"></div>
      </div>
      <div class="mb-2"><label class="form-label" for="away_reason">Reason</label><input class="form-control" id="away_reason" name="away_reason" list="away-reasons" maxlength="255" placeholder="e.g. Vacation">
        <datalist id="away-reasons"><option value="Vacation"><option value="Sick leave"><option value="Seminar"><option value="Emergency"></datalist></div>
      <div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="cancel_affected" name="cancel_affected" value="1" checked>
        <label class="form-check-label small" for="cancel_affected">Also cancel the appointments on these dates (owners will see the reason and can book again)</label></div>
      <button type="submit" class="btn btn-primary btn-pill w-100">Mark as not available</button>
    </form>
    <div class="d-flex flex-column gap-2">
      <?php foreach ($periods as $pd): ?>
        <div class="d-flex justify-content-between align-items-center gap-2 p-3 rounded-4" style="background:#f6f8fc">
          <span><strong class="d-block"><?= fmt_short($pd['start_date']) ?><?= $pd['end_date'] !== $pd['start_date'] ? ' to ' . fmt_short($pd['end_date']) : '' ?></strong><small class="text-secondary"><?= e($pd['reason'] ?: 'Not available') ?></small></span>
          <span class="d-flex gap-1">
            <a href="?id=<?= $id ?>&from=<?= $pd['start_date'] ?>&to=<?= $pd['end_date'] ?>" class="btn btn-sm btn-soft btn-pill">View</a>
            <form method="post" data-confirm="Remove these days off? Owners will be able to book these dates again." data-confirm-yes="Remove">
              <?= csrf_field() ?><input type="hidden" name="action" value="remove_away"><input type="hidden" name="unavailability_id" value="<?= $pd['unavailability_id'] ?>">
              <button type="submit" class="btn btn-sm btn-soft-danger btn-pill" aria-label="Remove days off"><i class="bi bi-trash"></i></button>
            </form>
          </span>
        </div>
      <?php endforeach; ?>
      <?php if (!$periods): ?><p class="small text-secondary m-0">No days off planned.</p><?php endif; ?>
    </div>
  </section></div>
</div>

<section class="lp-card lp-card-lg">
  <h2 class="lp-section-title mb-1">Pets under <?= e($vet['full_name']) ?></h2>
  <p class="small text-secondary">Every pet that has booked with this vet.</p>
  <div class="table-responsive"><table class="table lp-table">
    <thead><tr><th>Pet</th><th>Owner</th><th>Visits done</th><th>Last visit</th><th>Next appointment</th><th></th></tr></thead>
    <tbody>
      <?php foreach ($pets as $p): ?>
        <tr>
          <td><div class="d-flex align-items-center gap-2"><?= pet_avatar($p, 'sm') ?><span><strong><?= e($p['name']) ?></strong><br><small class="text-secondary"><?= e(pet_meta($p)) ?></small></span></div></td>
          <td><?= e($p['owner_name']) ?><br><small class="text-secondary"><?= e($p['owner_email']) ?></small></td>
          <td><?= (int) $p['visits'] ?></td>
          <td class="text-nowrap"><?= $p['last_visit'] ? fmt_date($p['last_visit']) : '—' ?></td>
          <td class="text-nowrap"><?= $p['next_date'] ? fmt_date($p['next_date']) : '—' ?></td>
          <td class="text-end"><a href="pets.php?pet=<?= $p['pet_id'] ?>" class="fw-medium">Records</a></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$pets): ?><tr><td colspan="6" class="lp-empty"><i class="bi bi-heart"></i>No pets have booked with this vet yet.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>
<?= cancel_modal(ADMIN_CANCEL_REASONS, 'Cancel this appointment?') ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
