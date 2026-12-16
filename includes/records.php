<?php
// Shared views for a pet's visit history and vaccination tracker (owner and admin pages).

function visit_history(int $petId): string
{
    $visits = rows(
        'SELECT r.*, a.appt_date, a.appt_type, a.reason, v.full_name AS vet_name
           FROM visit_records r
           JOIN appointments a ON a.appointment_id = r.appointment_id
           JOIN vets v ON v.vet_id = a.vet_id
          WHERE a.pet_id = ? ORDER BY a.appt_date DESC, a.slot_time DESC',
        [$petId]
    );
    if (!$visits) {
        return '<div class="lp-empty"><i class="bi bi-journal-medical"></i>No visit records yet.</div>';
    }
    $html = '<div class="lp-timeline">';
    foreach ($visits as $r) {
        $boxes = '';
        foreach (['Diagnosis' => $r['diagnosis'], 'Treatment' => $r['treatment'], 'Prescription' => $r['prescription'], 'Medicines given' => $r['medicines_given']] as $label => $value) {
            $boxes .= '<div class="col-sm-6"><div class="lp-stat h-100">' . $label . '<strong class="fw-medium">' . e($value ?: '—') . '</strong></div></div>';
        }
        $html .= '<div class="lp-tl-item"><div class="lp-tl-rail"><span class="lp-tl-dot"></span><span class="lp-tl-line"></span></div><div class="lp-tl-body">'
            . '<div class="d-flex flex-wrap justify-content-between gap-2 mb-2"><strong>' . e(ucfirst($r['appt_type'])) . ' · ' . fmt_date($r['appt_date']) . '</strong>'
            . '<span class="small text-secondary">' . e($r['vet_name']) . '</span></div>'
            . '<p class="small text-secondary mb-2">Reason: ' . e($r['reason']) . '</p><div class="row g-2">' . $boxes . '</div></div></div>';
    }
    return $html . '</div>';
}

function vaccine_list(int $petId): string
{
    $list = rows('SELECT * FROM vaccinations WHERE pet_id = ? ORDER BY next_due_date IS NULL, next_due_date', [$petId]);
    if (!$list) {
        return '<div class="lp-empty"><i class="bi bi-eyedropper"></i>No vaccines recorded yet.</div>';
    }
    $html = '<div class="d-flex flex-column gap-2">';
    foreach ($list as $v) {
        $html .= '<div class="d-flex justify-content-between align-items-center gap-3 p-3 rounded-4" style="background:#f6f8fc">'
            . '<div><strong class="d-block">' . e($v['vaccine_name']) . '</strong><small class="text-secondary">Given ' . fmt_date($v['date_given'])
            . ($v['next_due_date'] ? ' · Next due ' . fmt_date($v['next_due_date']) : '') . '</small></div>' . vaccine_badge($v['next_due_date']) . '</div>';
    }
    return $html . '</div>';
}

/** Admin form to record a vaccine (FR-10). Handled by save_vaccine(). */
function vaccine_form(int $petId): string
{
    return '<form method="post" class="mt-4">' . csrf_field() . '<input type="hidden" name="action" value="vaccine"><input type="hidden" name="pet_id" value="' . $petId . '">'
        . '<h3 class="h6 fw-semibold">Add a vaccine</h3>'
        . '<div class="mb-2"><label class="form-label" for="vac-name">Vaccine name</label><input class="form-control" id="vac-name" name="vaccine_name" list="vac-names" maxlength="100" placeholder="e.g. Anti-rabies" required>'
        . '<datalist id="vac-names"><option value="Anti-rabies"><option value="4-in-1 (cat)"><option value="5-in-1 (dog)"><option value="Kennel cough"></datalist></div>'
        . '<div class="row g-2 mb-3"><div class="col-6"><label class="form-label" for="vac-given">Date given</label><input type="date" class="form-control" id="vac-given" name="date_given" value="' . today() . '" max="' . today() . '" required></div>'
        . '<div class="col-6"><label class="form-label" for="vac-next">Next due date</label><input type="date" class="form-control" id="vac-next" name="next_due_date"></div></div>'
        . '<button type="submit" class="btn btn-soft btn-pill w-100">Save vaccine</button></form>';
}

/** Saves the vaccine form. Returns an error message, or '' when saved. */
function save_vaccine(int $petId): string
{
    return add_vaccine($petId, post('vaccine_name'), post('date_given'), post('next_due_date'));
}

/** All appointments of a pet, newest first, with the cancel reason for cancelled ones. */
function appointment_history(int $petId, bool $forOwner): string
{
    $list = rows(
        'SELECT a.*, v.full_name AS vet_name FROM appointments a JOIN vets v ON v.vet_id = a.vet_id
          WHERE a.pet_id = ? ORDER BY a.appt_date DESC, a.slot_time DESC',
        [$petId]
    );
    if (!$list) {
        return '<div class="lp-empty"><i class="bi bi-calendar"></i>No appointments yet.</div>';
    }
    $html = '<div class="table-responsive"><table class="table lp-table"><thead><tr><th>Date and time</th><th>Type</th><th>Vet</th><th>Status</th><th></th></tr></thead><tbody>';
    foreach ($list as $a) {
        if ($forOwner) {
            $action = $a['status'] === 'Cancelled'
                ? '<a class="btn btn-sm btn-soft btn-pill text-nowrap" href="' . e(rebook_url($a)) . '"><i class="bi bi-arrow-repeat me-1"></i>Book again</a>'
                : '<a class="fw-medium" href="appointment.php?id=' . $a['appointment_id'] . '">View</a>';
        } else {
            $action = '<a class="fw-medium" href="visit.php?id=' . $a['appointment_id'] . '">Open</a>';
        }
        $html .= '<tr><td class="text-nowrap">' . fmt_short($a['appt_date']) . '<br><small class="text-secondary">' . fmt_time($a['slot_time']) . '</small></td>'
            . '<td>' . e(ucfirst($a['appt_type'])) . '</td><td class="text-nowrap">' . e($a['vet_name']) . '</td>'
            . '<td>' . status_badge($a['status']) . cancel_note($a, $forOwner) . '</td><td class="text-end">' . $action . '</td></tr>';
    }
    return $html . '</tbody></table></div>';
}
