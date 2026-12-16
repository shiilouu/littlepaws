<?php
// (FR-07, FR-18)
$root = '../';
require __DIR__ . '/../includes/init.php';
$me = require_role('owner');

$id = (int) ($_GET['id'] ?? 0);
$load = fn () => row(
    'SELECT a.*, p.name AS pet_name, p.owner_id, v.full_name AS vet_name
       FROM appointments a JOIN pets p ON p.pet_id = a.pet_id JOIN vets v ON v.vet_id = a.vet_id
      WHERE a.appointment_id = ? AND p.owner_id = ?',
    [$id, $me['user_id']]
);
$a = $load();
if (!$a) {
    flash('Appointment not found.', 'danger');
    redirect('dashboard.php');
}
$open = in_array($a['status'], ['Pending', 'Confirmed'], true);
$error = '';

if (is_post() && $open) {
    check_csrf();
    if (post('action') === 'cancel') {
        $reason = posted_cancel_reason();
        if ($reason === '') {
            flash('Please give a reason for cancelling.', 'danger');
        } elseif (cancel_appointment($id, 'owner', $reason)) {
            flash('Appointment cancelled. You can book again anytime.');
        }
        redirect('appointment.php?id=' . $id);
    }
    if (post('action') === 'reschedule') {
        try {
            // A rescheduled appointment goes back to Pending (FR-07)
            reschedule_appointment($id, post('date'), post('slot_time'));
            flash('Rescheduled. Your appointment is Pending until the clinic confirms it.');
            redirect('appointment.php?id=' . $id);
        } catch (ClinicError $ex) {
            $error = $ex->getMessage();
        }
    }
}

$record = row('SELECT * FROM visit_records WHERE appointment_id = ?', [$id]);
$showReschedule = $open && (isset($_GET['date']) || $error);
$newDate = valid_date((string) ($_GET['date'] ?? post('date'))) ? (string) ($_GET['date'] ?? post('date')) : $a['appt_date'];
$newSlots = $showReschedule ? free_slots((int) $a['vet_id'], $newDate, $id) : [];
$notes = [
    'Pending' => 'Waiting for the clinic to confirm. Check back here for the status.',
    'Confirmed' => 'Confirmed by the clinic. Please arrive a few minutes early.',
    'Completed' => 'This visit is done. See the visit record for the details.',
    'Cancelled' => 'This appointment was cancelled. You can book a new one anytime.',
];

$title = 'Appointment · Little Paws';
$layout = 'owner';
$active = 'dashboard';
require __DIR__ . '/../includes/header.php';
?>
<a href="dashboard.php" class="d-inline-flex align-items-center gap-2 mb-3 fw-medium"><i class="bi bi-arrow-left"></i>Back to my appointments</a>
<div class="row g-4">
  <div class="col-lg-7"><div class="lp-card lp-card-lg">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
      <div><span class="text-secondary small">Appointment #<?= $a['appointment_id'] ?></span><h1 class="h2 mt-1 mb-0"><?= e($a['pet_name']) ?> · <?= e(ucfirst($a['appt_type'])) ?></h1></div>
      <?= status_badge($a['status']) ?>
    </div>
    <p class="text-secondary"><?= e($notes[$a['status']]) ?></p>
    <div class="row g-2 mb-3">
      <?php foreach (['Date' => fmt_date($a['appt_date'], true), 'Time' => fmt_time($a['slot_time']), 'Vet' => $a['vet_name'], 'Type' => ucfirst($a['appt_type'])] as $label => $value): ?>
        <div class="col-sm-6"><div class="lp-stat"><?= $label ?><strong><?= e($value) ?></strong></div></div>
      <?php endforeach; ?>
    </div>
    <div class="lp-stat mb-4">Reason for visit<strong class="fw-medium"><?= e($a['reason']) ?></strong></div>
    <?php if ($open): ?>
      <div class="d-flex flex-wrap gap-2">
        <a href="?id=<?= $id ?>&date=<?= e($a['appt_date']) ?>#reschedule" class="btn btn-primary btn-pill"><i class="bi bi-calendar-event me-1"></i>Reschedule</a>
        <button type="button" class="btn btn-soft-danger btn-pill" data-cancel-id="<?= $id ?>">Cancel appointment</button>
      </div>
      <?= cancel_modal(OWNER_CANCEL_REASONS, 'Cancel this appointment?', 'The time slot will be given to other pet owners.', '?id=' . $id . '&date=' . $a['appt_date'] . '#reschedule') ?>
    <?php elseif ($a['status'] === 'Cancelled'): ?>
      <div class="alert <?= $a['cancelled_by'] === 'admin' ? 'alert-warning' : 'alert-secondary' ?> rounded-4">
        <strong class="d-block"><?= $a['cancelled_by'] === 'admin' ? 'The clinic cancelled this appointment' : 'You cancelled this appointment' ?></strong>
        <?= e($a['cancel_reason'] ?: 'No reason given.') ?>
      </div>
      <a href="<?= e(rebook_url($a)) ?>" class="btn btn-primary btn-pill"><i class="bi bi-arrow-repeat me-1"></i>Book again</a>
      <span class="small text-secondary ms-2">Same pet, vet and reason. Just pick a new date and time.</span>
    <?php endif; ?>
  </div></div>

  <div class="col-lg-5">
    <?php if ($showReschedule): ?>
      <form method="post" class="lp-card lp-card-lg mb-4" id="reschedule">
        <?= csrf_field() ?><input type="hidden" name="action" value="reschedule">
        <h2 class="h5">Reschedule</h2>
        <p class="small text-secondary">Pick a new date and time with <?= e($a['vet_name']) ?>. The appointment goes back to Pending until the clinic confirms it again.</p>
        <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
        <label class="form-label" for="date">New date</label>
        <input type="hidden" name="id" value="<?= $id ?>" data-keep>
        <input type="date" class="form-control mb-3 js-reload" id="date" name="date" value="<?= e($newDate) ?>" min="<?= today() ?>" data-keep required>
        <div class="form-label">Free time slots</div>
        <div class="row g-2 mb-3">
          <?php foreach ($newSlots as $s): ?>
            <div class="col-4"><input type="radio" class="btn-check" name="slot_time" id="ns<?= str_replace(':', '', $s) ?>" value="<?= $s ?>" required>
            <label class="lp-choice lp-choice-box" for="ns<?= str_replace(':', '', $s) ?>"><?= fmt_time($s) ?></label></div>
          <?php endforeach; ?>
          <?php if (!$newSlots): $away = vet_away((int) $a['vet_id'], $newDate); ?>
            <p class="small <?= $away ? 'text-flag fw-semibold' : 'text-secondary' ?> m-0"><?= $away ? e($a['vet_name']) . ' is not available on this date' . ($away['reason'] ? ' (' . e($away['reason']) . ')' : '') . '. Please pick another date.' : 'No free slots on this date. Please pick another date.' ?></p>
          <?php endif; ?>
        </div>
        <button type="submit" class="btn btn-primary btn-pill w-100 py-2">Save new time</button>
      </form>
    <?php endif; ?>

    <?php if ($record): ?>
      <div class="lp-card lp-card-lg">
        <h2 class="h5 mb-3">Visit record</h2>
        <div class="row g-2">
          <?php foreach (['Diagnosis' => $record['diagnosis'], 'Treatment' => $record['treatment'], 'Prescription' => $record['prescription'], 'Medicines given' => $record['medicines_given']] as $label => $value): ?>
            <div class="col-sm-6"><div class="lp-stat h-100"><?= $label ?><strong class="fw-medium"><?= e($value ?: '—') ?></strong></div></div>
          <?php endforeach; ?>
        </div>
        <a href="records.php?pet=<?= $a['pet_id'] ?>" class="d-inline-block fw-semibold mt-3">See all records of <?= e($a['pet_name']) ?> <i class="bi bi-arrow-right"></i></a>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
