<?php
$root = '../';
require __DIR__ . '/../includes/init.php';
$me = require_role('admin');

$today = rows(
    "SELECT a.*, p.name AS pet_name, u.full_name AS owner_name, v.full_name AS vet_name
       FROM appointments a JOIN pets p ON p.pet_id = a.pet_id JOIN users u ON u.user_id = p.owner_id JOIN vets v ON v.vet_id = a.vet_id
      WHERE a.appt_date = ? AND a.status <> 'Cancelled' ORDER BY a.slot_time",
    [today()]
);
$pendingCount = (int) row("SELECT COUNT(*) AS n FROM appointments WHERE status = 'Pending' AND appt_date >= ?", [today()])['n'];
$alerts = array_values(array_filter(rows('SELECT * FROM inventory_items ORDER BY name'), fn ($i) => item_flags($i)));
$vaccinesDue = rows(
    'SELECT v.*, p.name AS pet_name, u.full_name AS owner_name FROM vaccinations v
       JOIN pets p ON p.pet_id = v.pet_id JOIN users u ON u.user_id = p.owner_id
      WHERE v.next_due_date BETWEEN ? AND ? ORDER BY v.next_due_date',
    [today(), date('Y-m-d', strtotime('+7 days'))]
);
$pendingEmails = (int) row("SELECT COUNT(*) AS n FROM email_logs WHERE status = 'pending'")['n'];
$next = current(array_filter($today, fn ($a) => $a['status'] !== 'Completed')) ?: null;

$title = 'Dashboard · Little Paws admin';
$layout = 'admin';
$active = 'dashboard';
require __DIR__ . '/../includes/header.php';
?>
<div class="mb-4"><span class="text-secondary"><?= fmt_date(today(), true) ?></span><h1 class="lp-page-title">Good day, <?= e($me['full_name']) ?></h1></div>
<?php if ($pendingEmails): ?>
  <div class="alert alert-warning rounded-4 d-flex flex-wrap justify-content-between align-items-center gap-2"><span><i class="bi bi-envelope-exclamation me-2"></i><?= $pendingEmails ?> email<?= $pendingEmails === 1 ? ' is' : 's are' ?> pending.</span><a href="reminders.php?status=pending" class="fw-semibold">Open Reminders</a></div>
<?php endif; ?>
<div class="row g-3 mb-4">
  <div class="col-md-4"><div class="lp-card"><span class="text-secondary">Today's appointments</span><div class="display-6 fw-semibold"><?= count($today) ?></div>
    <span class="small text-secondary"><?= $next ? 'Next: ' . fmt_time($next['slot_time']) . ' · ' . e($next['pet_name']) : 'No more visits today' ?></span></div></div>
  <div class="col-md-4"><div class="lp-card"><span class="text-secondary">Pending bookings</span><div class="display-6 fw-semibold"><?= $pendingCount ?></div>
    <a href="appointments.php?status=Pending" class="small fw-semibold">Review now <i class="bi bi-arrow-right"></i></a></div></div>
  <div class="col-md-4"><div class="lp-card"><span class="text-secondary">Low-stock or near-expiry</span><div class="display-6 fw-semibold text-flag"><?= count($alerts) ?></div>
    <a href="inventory.php?cat=attention" class="small fw-semibold">Open inventory <i class="bi bi-arrow-right"></i></a></div></div>
</div>
<div class="row g-4">
  <div class="col-xl-7"><section class="lp-card lp-card-lg h-100">
    <div class="d-flex justify-content-between align-items-center mb-3"><h2 class="lp-section-title">Today's schedule</h2><a href="appointments.php?date=<?= today() ?>" class="fw-semibold small">See all</a></div>
    <div class="d-flex flex-column gap-2">
      <?php foreach ($today as $a): ?>
        <div class="d-flex flex-wrap align-items-center gap-3 p-3 rounded-4" style="background:#f6f8fc">
          <strong style="width:80px"><?= fmt_time($a['slot_time']) ?></strong>
          <div class="flex-grow-1"><div class="fw-semibold"><?= e($a['pet_name']) ?> · <?= e(ucfirst($a['appt_type'])) ?></div>
            <small class="text-secondary">Owner: <?= e($a['owner_name']) ?> · <?= e($a['vet_name']) ?></small></div>
          <?= status_badge($a['status']) ?>
          <?php if ($a['status'] === 'Pending'): ?><a href="appointments.php?status=Pending" class="btn btn-sm btn-soft btn-pill">Review</a>
          <?php elseif ($a['status'] === 'Confirmed'): ?><a href="visit.php?id=<?= $a['appointment_id'] ?>" class="btn btn-sm btn-navy btn-pill">Record visit</a>
          <?php else: ?><a href="visit.php?id=<?= $a['appointment_id'] ?>" class="btn btn-sm btn-soft btn-pill">View record</a><?php endif; ?>
        </div>
      <?php endforeach; ?>
      <?php if (!$today): ?><div class="lp-empty"><i class="bi bi-calendar"></i>No appointments today.</div><?php endif; ?>
    </div>
  </section></div>
  <div class="col-xl-5 d-flex flex-column gap-4">
    <section class="lp-card lp-card-lg">
      <div class="d-flex justify-content-between align-items-center mb-3"><h2 class="lp-section-title">Vaccines due in 7 days</h2><a href="reminders.php" class="fw-semibold small">Send reminders</a></div>
      <div class="d-flex flex-column gap-2">
        <?php foreach ($vaccinesDue as $v): ?>
          <a href="pets.php?pet=<?= $v['pet_id'] ?>" class="d-flex justify-content-between gap-3 text-body"><span><span class="fw-medium"><?= e($v['pet_name']) ?></span> · <?= e($v['vaccine_name']) ?><br><small class="text-secondary"><?= e($v['owner_name']) ?></small></span>
            <span class="small fw-semibold text-nowrap">Due <?= fmt_short($v['next_due_date']) ?></span></a>
        <?php endforeach; ?>
        <?php if (!$vaccinesDue): ?><p class="text-secondary m-0">No vaccines due in the next 7 days.</p><?php endif; ?>
      </div>
    </section>
    <section class="lp-card lp-card-lg">
      <div class="d-flex justify-content-between align-items-center mb-3"><h2 class="lp-section-title">Stock alerts</h2><a href="inventory.php" class="fw-semibold small">Inventory</a></div>
      <div class="d-flex flex-column gap-2">
        <?php foreach (array_slice($alerts, 0, 6) as $i): $f = item_flags($i); ?>
          <div class="d-flex justify-content-between gap-3 text-flag"><span class="fw-medium"><?= e($i['name']) ?></span>
            <span class="small fw-semibold text-nowrap"><?= in_array('Low stock', $f, true) ? $i['stock'] . ' left' : 'Expires ' . fmt_date($i['expiry_date']) ?></span></div>
        <?php endforeach; ?>
        <?php if (!$alerts): ?><p class="text-secondary m-0">All items are well stocked.</p><?php endif; ?>
      </div>
    </section>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
