<?php
// Reminders and emails: Send Reminder buttons for tomorrow's appointments (FR-15) and vaccines due
// in the next 7 days (FR-16), plus every email sent through EmailJS (FR-14) and the pending ones to retry.
$root = '../';
require __DIR__ . '/../includes/init.php';
$me = require_role('admin');

if (is_post()) {
    check_csrf();
    set_time_limit(120);   // EmailJS allows 1 email per second, so a batch can take a while
    $action = post('action');
    if ($action === 'remind_appointments') {
        flash('Appointment reminders: ' . count_note(send_appointment_reminders()) . '.');
    } elseif ($action === 'remind_vaccines') {
        flash('Vaccine reminders: ' . count_note(send_vaccine_reminders()) . '.');
    } elseif ($action === 'retry') {
        flash('Retried pending emails: ' . count_note(retry_pending_emails()) . '.');
    }
    redirect('reminders.php');
}

$appointments = reminder_appointments();
$vaccines = reminder_vaccines();
$filter = in_array($_GET['status'] ?? '', ['sent', 'pending', 'failed'], true) ? $_GET['status'] : '';
$logs = rows('SELECT * FROM email_logs' . ($filter ? ' WHERE status = ?' : '') . ' ORDER BY email_id DESC LIMIT 50', $filter ? [$filter] : []);
$counts = array_column(rows('SELECT status, COUNT(*) AS n FROM email_logs GROUP BY status'), 'n', 'status');
$kinds = ['booked' => 'Booking received', 'confirmed' => 'Confirmed', 'cancelled' => 'Cancelled', 'rescheduled' => 'Rescheduled',
          'appointment_reminder' => 'Appointment reminder', 'vaccine_reminder' => 'Vaccine reminder'];

/** Label for whether this owner was already reminded. */
function reminder_label(?string $status): string
{
    if ($status === null) {
        return '<span class="small text-secondary">Not sent yet</span>';
    }
    return '<span class="lp-mail lp-mail-' . e($status) . '">' . ($status === 'sent' ? 'Reminded' : ucfirst($status)) . '</span>';
}

$title = 'Reminders · Little Paws admin';
$layout = 'admin';
$active = 'reminders';
require __DIR__ . '/../includes/header.php';
?>
<div class="mb-4"><h1 class="lp-page-title">Reminders and emails</h1>
  <p class="text-secondary m-0">Reminders are sent only when you click Send Reminder. Check this page at the start of each clinic day.</p></div>

<?php if (!emailjs_ready()): ?>
  <div class="alert alert-warning rounded-4"><strong class="d-block">EmailJS is not set up yet</strong>
    Add the EmailJS keys to the <code>.env</code> file (see README). Until then, emails are saved here as pending and sent when you retry.</div>
<?php endif; ?>

<div class="row g-4 mb-4">
  <div class="col-xl-6"><section class="lp-card lp-card-lg h-100">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
      <div><h2 class="lp-section-title">Tomorrow's appointments</h2><small class="text-secondary"><?= fmt_date(date('Y-m-d', strtotime('+1 day')), true) ?> · Confirmed only</small></div>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="remind_appointments">
        <button type="submit" class="btn btn-primary btn-pill" <?= $appointments ? '' : 'disabled' ?>><i class="bi bi-send me-1"></i>Send Reminder</button></form>
    </div>
    <div class="d-flex flex-column gap-2">
      <?php foreach ($appointments as $a): ?>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 p-3 rounded-4" style="background:#f6f8fc">
          <span><strong><?= fmt_time($a['slot_time']) ?> · <?= e($a['pet_name']) ?></strong><br><small class="text-secondary"><?= e($a['owner_name']) ?> · <?= e($a['owner_email']) ?> · <?= e($a['vet_name']) ?></small></span>
          <?= reminder_label($a['reminder_status']) ?>
        </div>
      <?php endforeach; ?>
      <?php if (!$appointments): ?><div class="lp-empty"><i class="bi bi-calendar-check"></i>No Confirmed appointments tomorrow.</div><?php endif; ?>
    </div>
  </section></div>

  <div class="col-xl-6"><section class="lp-card lp-card-lg h-100">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
      <div><h2 class="lp-section-title">Vaccines due in 7 days</h2><small class="text-secondary">Until <?= fmt_date(date('Y-m-d', strtotime('+7 days'))) ?></small></div>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="remind_vaccines">
        <button type="submit" class="btn btn-primary btn-pill" <?= $vaccines ? '' : 'disabled' ?>><i class="bi bi-send me-1"></i>Send Reminder</button></form>
    </div>
    <div class="d-flex flex-column gap-2">
      <?php foreach ($vaccines as $v): ?>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 p-3 rounded-4" style="background:#f6f8fc">
          <span><strong><?= e($v['pet_name']) ?> · <?= e($v['vaccine_name']) ?></strong><br><small class="text-secondary">Due <?= fmt_short($v['next_due_date']) ?> · <?= e($v['owner_name']) ?> · <?= e($v['owner_email']) ?></small></span>
          <?= reminder_label($v['reminder_status']) ?>
        </div>
      <?php endforeach; ?>
      <?php if (!$vaccines): ?><div class="lp-empty"><i class="bi bi-eyedropper"></i>No vaccines due in the next 7 days.</div><?php endif; ?>
    </div>
  </section></div>
</div>

<section class="lp-card lp-card-lg">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
    <h2 class="lp-section-title">Emails sent through EmailJS</h2>
    <div class="d-flex flex-wrap gap-2 align-items-center">
      <?php foreach (['' => 'All', 'sent' => 'Sent', 'pending' => 'Pending', 'failed' => 'Failed'] as $key => $label): ?>
        <a href="?status=<?= $key ?>" class="lp-choice<?= $filter === $key ? ' is-on' : '' ?>"><?= $label ?><?= $key ? ' · ' . (int) ($counts[$key] ?? 0) : '' ?></a>
      <?php endforeach; ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="retry">
        <button type="submit" class="btn btn-soft btn-pill" <?= empty($counts['pending']) ? 'disabled' : '' ?>><i class="bi bi-arrow-repeat me-1"></i>Retry pending</button></form>
    </div>
  </div>
  <div class="table-responsive"><table class="table lp-table">
    <thead><tr><th>Date</th><th>Email</th><th>To</th><th>CC (vet)</th><th>Status</th></tr></thead>
    <tbody>
      <?php foreach ($logs as $l): ?>
        <tr>
          <td class="text-nowrap"><?= date('M j, g:i A', strtotime($l['created_at'])) ?></td>
          <td><strong class="fw-semibold"><?= e($kinds[$l['kind']]) ?></strong><br><small class="text-secondary"><?= e($l['subject']) ?></small></td>
          <td><?= e($l['to_name']) ?><br><small class="text-secondary"><?= e($l['to_email']) ?></small></td>
          <td class="small text-secondary"><?= e($l['cc_email'] ?: '—') ?></td>
          <td><span class="lp-mail lp-mail-<?= e($l['status']) ?>"><?= ucfirst($l['status']) ?></span>
            <?php if ($l['status'] !== 'sent' && $l['last_error']): ?><small class="d-block text-secondary mt-1" style="max-width:260px">Try <?= (int) $l['attempts'] ?> of <?= EMAIL_MAX_TRIES ?>: <?= e($l['last_error']) ?></small><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$logs): ?><tr><td colspan="5" class="lp-empty"><i class="bi bi-envelope"></i>No emails yet.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
