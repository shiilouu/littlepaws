<?php
//(FR-05, FR-06)
$root = '../';
require __DIR__ . '/../includes/init.php';
$me = require_role('owner');

$pets = rows('SELECT * FROM pets WHERE owner_id = ? ORDER BY pet_id', [$me['user_id']]);
$vets = rows('SELECT * FROM vets WHERE is_active = 1 ORDER BY full_name');

$src = is_post() ? $_POST : $_GET;
$petIds = array_map(fn ($p) => (int) $p['pet_id'], $pets);
$vetIds = array_map(fn ($v) => (int) $v['vet_id'], $vets);
$petId = in_array((int) ($src['pet'] ?? 0), $petIds, true) ? (int) $src['pet'] : ($petIds[0] ?? 0);
$vetId = in_array((int) ($src['vet'] ?? 0), $vetIds, true) ? (int) $src['vet'] : ($vetIds[0] ?? 0);
$type = in_array($src['type'] ?? '', APPT_TYPES, true) ? $src['type'] : 'checkup';
$date = valid_date((string) ($src['date'] ?? '')) && $src['date'] >= today() ? $src['date'] : today();
$reason = trim((string) ($src['reason'] ?? ''));
$slot = (string) ($src['slot_time'] ?? '');
$error = '';

if (is_post()) {
    check_csrf();
    if (!$petId) {
        $error = 'Please add a pet first.';
    } elseif (!$vetId) {
        $error = 'Please pick a vet.';
    } elseif ($reason === '') {
        $error = 'Please enter the reason for the visit.';
    } else {
        // Lock this vet while checking the slot, so two owners cannot book the same slot at once
        $pdo->beginTransaction();
        q('SELECT vet_id FROM vets WHERE vet_id = ? FOR UPDATE', [$vetId]);
        if (!in_array($slot, free_slots($vetId, $date), true)) {
            $pdo->rollBack();
            $error = $slot === '' ? 'Please pick a time slot.' : 'Sorry, that time slot was just taken. Please pick another one.';
        } else {
            q('INSERT INTO appointments (pet_id, vet_id, appt_type, reason, appt_date, slot_time) VALUES (?, ?, ?, ?, ?, ?)',
              [$petId, $vetId, $type, mb_substr($reason, 0, 255), $date, $slot . ':00']);
            $id = (int) $pdo->lastInsertId();
            $pdo->commit();
            flash('Booked! Your appointment is Pending until the clinic confirms it.');
            redirect('appointment.php?id=' . $id);
        }
    }
}

$slots = $vetId ? free_slots($vetId, $date) : [];
$pet = current(array_filter($pets, fn ($p) => (int) $p['pet_id'] === $petId)) ?: null;
$vet = current(array_filter($vets, fn ($v) => (int) $v['vet_id'] === $vetId)) ?: null;

$title = 'Book appointment · Little Paws';
$layout = 'owner';
$active = 'book';
require __DIR__ . '/../includes/header.php';
?>
<div class="mb-4"><h1 class="lp-page-title">Book an appointment</h1><p class="text-secondary m-0">Pick your pet, the type of visit, a vet and a free time slot.</p></div>

<?php if (!$pets): ?>
  <div class="lp-card lp-empty"><i class="bi bi-heart"></i>You have no pets yet. <a href="pets.php?add=1" class="fw-semibold">Add a pet first</a>.</div>
<?php else: ?>
<form method="post" class="row g-4 align-items-start">
  <?= csrf_field() ?>
  <div class="col-lg-8"><div class="lp-card lp-card-lg d-flex flex-column gap-4">
    <?php if ($error): ?><div class="alert alert-danger m-0" role="alert"><?= e($error) ?></div><?php endif; ?>

    <fieldset><legend class="lp-step-title">1. Pet</legend><div class="d-flex flex-wrap gap-2">
      <?php foreach ($pets as $p): ?>
        <input type="radio" class="btn-check js-reload" name="pet" id="pet<?= $p['pet_id'] ?>" value="<?= $p['pet_id'] ?>" data-keep <?= (int) $p['pet_id'] === $petId ? 'checked' : '' ?>>
        <label class="lp-choice" for="pet<?= $p['pet_id'] ?>"><span class="lp-dot"><?= e(substr($p['name'], 0, 1)) ?></span><?= e($p['name']) ?></label>
      <?php endforeach; ?>
    </div></fieldset>

    <fieldset><legend class="lp-step-title">2. Appointment type</legend><div class="row g-2">
      <?php foreach (APPT_TYPES as $t): ?>
        <div class="col-6 col-md-3"><input type="radio" class="btn-check js-reload" name="type" id="type-<?= $t ?>" value="<?= $t ?>" data-keep <?= $t === $type ? 'checked' : '' ?>>
        <label class="lp-choice lp-choice-box" for="type-<?= $t ?>"><?= ucfirst($t) ?></label></div>
      <?php endforeach; ?>
    </div></fieldset>

    <fieldset><legend class="lp-step-title">3. Vet</legend><div class="row g-2">
      <?php foreach ($vets as $v): ?>
        <div class="col-md-4"><input type="radio" class="btn-check js-reload" name="vet" id="vet<?= $v['vet_id'] ?>" value="<?= $v['vet_id'] ?>" data-keep <?= (int) $v['vet_id'] === $vetId ? 'checked' : '' ?>>
        <label class="lp-choice lp-choice-vet" for="vet<?= $v['vet_id'] ?>"><strong><?= e($v['full_name']) ?></strong><small><?= e($v['specialization'] ?: 'Veterinarian') ?></small></label></div>
      <?php endforeach; ?>
    </div></fieldset>

    <div><label class="lp-step-title d-block" for="date">4. Date</label>
      <input type="date" class="form-control js-reload" style="max-width:240px" id="date" name="date" value="<?= e($date) ?>" min="<?= today() ?>" data-keep required></div>

    <fieldset><legend class="lp-step-title">5. Time slot</legend><div class="row g-2">
      <?php foreach ($slots as $s): ?>
        <div class="col-6 col-sm-4 col-md-3"><input type="radio" class="btn-check" name="slot_time" id="slot<?= str_replace(':', '', $s) ?>" value="<?= $s ?>" <?= $s === $slot ? 'checked' : '' ?> required>
        <label class="lp-choice lp-choice-box" for="slot<?= str_replace(':', '', $s) ?>"><?= fmt_time($s) ?></label></div>
      <?php endforeach; ?>
      <?php if (!$slots): ?><p class="text-secondary small m-0">No free slots on this date. Please pick another date or vet.</p><?php endif; ?>
    </div><p class="small text-secondary mt-2 mb-0">Only free slots are shown. Each slot holds one appointment.</p></fieldset>

    <div><label class="lp-step-title d-block" for="reason">6. Reason for visit</label>
      <textarea class="form-control" id="reason" name="reason" rows="3" maxlength="255" placeholder="Tell the vet what is going on, e.g. not eating since yesterday" data-keep required><?= e($reason) ?></textarea></div>
  </div></div>

  <div class="col-lg-4"><aside class="lp-card lp-card-lg lp-card-navy d-flex flex-column gap-3 position-sticky" style="top:24px">
    <h2 class="h5 m-0">Booking summary</h2>
    <dl class="m-0 d-flex flex-column gap-2">
      <?php foreach (['Pet' => $pet['name'] ?? '—', 'Type' => ucfirst($type), 'Vet' => $vet['full_name'] ?? '—', 'Date' => fmt_short($date)] as $label => $value): ?>
        <div class="d-flex justify-content-between gap-3"><dt class="fw-normal" style="color:#a8b5cc"><?= $label ?></dt><dd class="m-0 fw-medium text-end"><?= e($value) ?></dd></div>
      <?php endforeach; ?>
    </dl>
    <hr class="my-1 opacity-25">
    <p class="small m-0 d-flex gap-2" style="color:#c8d3e6"><i class="bi bi-info-circle" style="color:#7fb0f0"></i>Your booking starts as Pending until the clinic confirms it. You can follow its status on your dashboard.</p>
    <button type="submit" class="btn btn-primary btn-pill py-3">Confirm booking</button>
  </aside></div>
</form>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
