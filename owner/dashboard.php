<?php
// (FR-18)
$root = '../';
require __DIR__ . '/../includes/init.php';
$me = require_role('owner');

$appointments = rows(
    'SELECT a.*, p.name AS pet_name, v.full_name AS vet_name
       FROM appointments a JOIN pets p ON p.pet_id = a.pet_id JOIN vets v ON v.vet_id = a.vet_id
      WHERE p.owner_id = ? ORDER BY a.appt_date DESC, a.slot_time DESC',
    [$me['user_id']]
);
$pets = rows('SELECT * FROM pets WHERE owner_id = ? ORDER BY pet_id', [$me['user_id']]);
$nextVaccine = row(
    'SELECT v.*, p.name AS pet_name FROM vaccinations v JOIN pets p ON p.pet_id = v.pet_id
      WHERE p.owner_id = ? AND v.next_due_date IS NOT NULL ORDER BY v.next_due_date LIMIT 1',
    [$me['user_id']]
);

$isUpcoming = fn ($a) => $a['appt_date'] >= today() && in_array($a['status'], ['Pending', 'Confirmed'], true);
$upcoming = array_reverse(array_values(array_filter($appointments, $isUpcoming)));
$next = $upcoming[0] ?? null;

// A cancelled appointment still needs the owner only if its time has not passed
// and the owner has not booked the same pet and type again after it
$stillOpen = function ($c) use ($appointments) {
    if (strtotime($c['appt_date'] . ' ' . $c['slot_time']) <= time()) {
        return false;
    }
    foreach ($appointments as $b) {
        if ($b['pet_id'] === $c['pet_id'] && $b['appt_type'] === $c['appt_type']
            && $b['status'] !== 'Cancelled' && (int) $b['appointment_id'] > (int) $c['appointment_id']) {
            return false;
        }
    }
    return true;
};

// Appointments the clinic cancelled that the owner has not booked again yet
$clinicCancelled = array_values(array_filter($appointments, fn ($a) => $a['status'] === 'Cancelled' && $a['cancelled_by'] === 'admin' && $stillOpen($a)));

// Status line for each pet card: next booking, or the latest booking if it was cancelled
$petStatus = [];
foreach (array_reverse($appointments) as $a) {
    if ($a['appt_date'] >= today() && in_array($a['status'], ['Pending', 'Confirmed'], true) && !isset($petStatus[$a['pet_id']])) {
        $petStatus[$a['pet_id']] = ['next', $a];
    }
}
foreach ($appointments as $a) {
    if (!isset($petStatus[$a['pet_id']]) && $a['status'] === 'Cancelled' && $stillOpen($a)) {
        $petStatus[$a['pet_id']] = ['cancelled', $a];
    }
}

$filter = in_array($_GET['filter'] ?? '', ['upcoming', 'past'], true) ? $_GET['filter'] : 'all';
$shown = array_filter($appointments, fn ($a) => $filter === 'all' || ($filter === 'upcoming') === $isUpcoming($a));

$title = 'Dashboard · Little Paws';
$layout = 'owner';
$active = 'dashboard';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
  <div><h1 class="lp-page-title">Hi, <?= e(explode(' ', $me['full_name'])[0]) ?></h1><p class="text-secondary m-0">Here is what is coming up for your pets.</p></div>
  <a href="book.php" class="btn btn-primary btn-pill py-2"><i class="bi bi-plus-lg me-1"></i>Book appointment</a>
</div>

<?php foreach ($clinicCancelled as $c): ?>
  <div class="alert alert-warning rounded-4 d-flex flex-wrap align-items-center gap-3">
    <i class="bi bi-exclamation-triangle fs-4"></i>
    <div class="flex-grow-1"><strong><?= e($c['pet_name']) ?>'s <?= e($c['appt_type']) ?> on <?= fmt_short($c['appt_date']) ?>, <?= fmt_time($c['slot_time']) ?> was cancelled by the clinic.</strong>
      <div class="small"><?= e($c['cancel_reason'] ?: 'No reason given.') ?></div></div>
    <a href="<?= e(rebook_url($c)) ?>" class="btn btn-sm btn-dark btn-pill"><i class="bi bi-arrow-repeat me-1"></i>Book again</a>
  </div>
<?php endforeach; ?>

<div class="row g-3 mb-4">
  <div class="col-lg-8"><div class="lp-card lp-card-lg lp-card-blue h-100">
    <?php if ($next): ?>
      <div class="d-flex flex-wrap gap-4 align-items-center">
        <span class="lp-avatar lp-avatar-lg" style="background:rgba(255,255,255,.18);color:#fff"><i class="bi bi-calendar-heart"></i></span>
        <div class="d-flex flex-column gap-2 flex-grow-1">
          <div class="d-flex align-items-center gap-2"><span style="color:#cfe0fb">Next appointment</span><span class="lp-status bg-white <?= $next['status'] === 'Confirmed' ? 'text-primary' : 'text-secondary' ?>"><?= e($next['status']) ?></span></div>
          <strong class="fs-3 fw-semibold"><?= e($next['pet_name']) ?> · <?= e(ucfirst($next['appt_type'])) ?></strong>
          <span style="color:#dbe7fb"><?= fmt_short($next['appt_date']) ?> · <?= fmt_time($next['slot_time']) ?> · <?= e($next['vet_name']) ?></span>
          <div><a href="appointment.php?id=<?= $next['appointment_id'] ?>" class="btn btn-light btn-pill text-primary fw-semibold mt-1">View or reschedule</a></div>
        </div>
      </div>
    <?php else: ?>
      <div class="d-flex flex-column gap-2"><span style="color:#cfe0fb">Next appointment</span><strong class="fs-3 fw-semibold">Nothing booked yet</strong>
        <div><a href="book.php" class="btn btn-light btn-pill text-primary fw-semibold mt-2">Book an appointment</a></div></div>
    <?php endif; ?>
  </div></div>
  <div class="col-lg-4"><div class="lp-card lp-card-lg h-100 d-flex flex-column gap-2">
    <span class="lp-feature-icon lp-tone-lavender"><i class="bi bi-eyedropper"></i></span>
    <span class="text-secondary small">Next vaccine due</span>
    <?php if ($nextVaccine): $late = $nextVaccine['next_due_date'] < today(); ?>
      <strong class="fs-5"><?= e($nextVaccine['pet_name']) ?> · <?= e($nextVaccine['vaccine_name']) ?></strong>
      <span class="<?= $late ? 'text-flag fw-semibold' : 'text-secondary' ?>"><?= $late ? 'Overdue since ' : 'Due ' ?><?= fmt_date($nextVaccine['next_due_date']) ?></span>
      <a href="book.php?type=vaccination&pet=<?= $nextVaccine['pet_id'] ?>" class="fw-semibold mt-auto">Book a vaccination <i class="bi bi-arrow-right"></i></a>
    <?php else: ?>
      <strong class="fs-5">No vaccines on record yet</strong>
    <?php endif; ?>
  </div></div>
</div>

<section class="lp-card lp-card-lg mb-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
    <h2 class="lp-section-title">My appointments</h2>
    <div class="lp-segment" style="min-width:280px">
      <?php foreach (['all' => 'All', 'upcoming' => 'Upcoming', 'past' => 'Past'] as $key => $label): ?>
        <a href="?filter=<?= $key ?>" class="btn flex-fill rounded-pill <?= $filter === $key ? 'bg-white fw-semibold shadow-sm' : 'text-secondary' ?>"><?= $label ?></a>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="table-responsive"><table class="table lp-table">
    <thead><tr><th>Pet</th><th>Type</th><th>Vet</th><th>Date and time</th><th>Status</th><th></th></tr></thead>
    <tbody>
      <?php foreach ($shown as $a): ?>
        <tr>
          <td class="fw-medium"><?= e($a['pet_name']) ?></td><td><?= e(ucfirst($a['appt_type'])) ?></td><td><?= e($a['vet_name']) ?></td>
          <td><?= fmt_short($a['appt_date']) ?>, <?= fmt_time($a['slot_time']) ?></td><td><?= status_badge($a['status']) ?><?= cancel_note($a, true) ?></td>
          <td class="text-end text-nowrap"><?php if ($a['status'] === 'Cancelled'): ?><a class="fw-medium me-3" href="<?= e(rebook_url($a)) ?>">Book again</a><?php endif; ?><a class="fw-medium" href="appointment.php?id=<?= $a['appointment_id'] ?>">View</a></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$shown): ?><tr><td colspan="6" class="lp-empty"><i class="bi bi-calendar"></i>No appointments here yet.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>

<section>
  <div class="d-flex justify-content-between align-items-center mb-3"><h2 class="lp-section-title">My pets</h2><a href="pets.php" class="fw-semibold">Manage pets <i class="bi bi-arrow-right"></i></a></div>
  <div class="row g-3">
    <?php foreach ($pets as $p): ?>
      <div class="col-sm-6 col-lg-3"><a href="records.php?pet=<?= $p['pet_id'] ?>" class="lp-card p-3 d-flex align-items-center gap-3 text-body h-100">
        <?= pet_avatar($p) ?><span class="d-flex flex-column"><strong class="fs-5 fw-semibold"><?= e($p['name']) ?></strong><small class="text-secondary"><?= e(pet_meta($p)) ?></small>
          <?php if (isset($petStatus[$p['pet_id']])): [$kind, $s] = $petStatus[$p['pet_id']]; ?>
            <small class="<?= $kind === 'cancelled' ? 'text-flag fw-semibold' : 'text-primary' ?> mt-1"><?= $kind === 'cancelled' ? 'Cancelled: ' : 'Next: ' ?><?= fmt_short($s['appt_date']) ?>, <?= fmt_time($s['slot_time']) ?></small>
          <?php endif; ?></span></a></div>
    <?php endforeach; ?>
    <div class="col-sm-6 col-lg-3"><a href="pets.php?add=1" class="d-flex align-items-center justify-content-center gap-2 h-100 p-3 fw-semibold rounded-4" style="border:2px dashed #c9d6ec;min-height:88px"><i class="bi bi-plus-lg"></i>Add a pet</a></div>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
