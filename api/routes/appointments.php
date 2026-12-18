<?php
// Appointments (FR-05 to FR-08, FR-14, FR-18, FR-19)

const APPT_SELECT = 'SELECT a.*, p.name AS pet_name, p.owner_id, u.full_name AS owner_name, v.full_name AS vet_name
                       FROM appointments a JOIN pets p ON p.pet_id = a.pet_id JOIN users u ON u.user_id = p.owner_id JOIN vets v ON v.vet_id = a.vet_id';

function appt_out(array $a): array
{
    return [
        'appointment_id' => (int) $a['appointment_id'],
        'pet_id' => (int) $a['pet_id'],
        'pet_name' => $a['pet_name'],
        'owner_name' => $a['owner_name'],
        'vet_id' => (int) $a['vet_id'],
        'vet_name' => $a['vet_name'],
        'appt_type' => $a['appt_type'],
        'reason' => $a['reason'],
        'appt_date' => $a['appt_date'],
        'slot_time' => substr($a['slot_time'], 0, 5),
        'status' => $a['status'],
        'cancel_reason' => $a['cancel_reason'],
        'cancelled_by' => $a['cancelled_by'],
        'created_at' => $a['created_at'],
    ];
}

/** An appointment the user may see: owners only their own pets' appointments. */
function appt_for(array $user, int $id): array
{
    $a = row(APPT_SELECT . ' WHERE a.appointment_id = ?', [$id]);
    if (!$a || ($user['role'] === 'owner' && (int) $a['owner_id'] !== $user['user_id'])) {
        fail(404, 'Appointment not found.');
    }
    return $a;
}

/** The appointment as JSON, with the result of the email that was just sent (if any). */
function appt_reply(int $id, int $status = 200): never
{
    $out = ['data' => appt_out(row(APPT_SELECT . ' WHERE a.appointment_id = ?', [$id]))];
    if (last_email_status() !== '') {
        $out['email'] = last_email_status();   // sent, or pending when EmailJS failed (it will be retried)
    }
    json_out($out, $status);
}

// GET /api/v1/appointments?status=Pending&date=2026-12-01&vet_id=1
route('GET', '/appointments', function () {
    $user = need('owner', 'admin');
    $where = ['1 = 1'];
    $params = [];
    if ($user['role'] === 'owner') {
        $where[] = 'p.owner_id = ?';
        $params[] = $user['user_id'];
    }
    if (in_array($_GET['status'] ?? '', ['Pending', 'Confirmed', 'Completed', 'Cancelled'], true)) {
        $where[] = 'a.status = ?';
        $params[] = $_GET['status'];
    }
    if (valid_date((string) ($_GET['date'] ?? ''))) {
        $where[] = 'a.appt_date = ?';
        $params[] = $_GET['date'];
    }
    if (!empty($_GET['vet_id'])) {
        $where[] = 'a.vet_id = ?';
        $params[] = (int) $_GET['vet_id'];
    }
    $list = rows(APPT_SELECT . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY a.appt_date DESC, a.slot_time', $params);
    json_out(['data' => array_map('appt_out', $list)]);
});

// POST /api/v1/appointments  {pet_id, vet_id, appt_type, reason, appt_date, slot_time}
// 409 if the slot is taken. Sends the EmailJS booking email.
route('POST', '/appointments', function () {
    $user = need('owner');
    require_fields(['pet_id', 'vet_id', 'appt_type', 'reason', 'appt_date', 'slot_time']);
    $pet = pet_for($user, (int) body()['pet_id']);
    $id = book_appointment((int) $pet['pet_id'], (int) body()['vet_id'], field('appt_type'), field('reason'), field('appt_date'), substr(field('slot_time'), 0, 5));
    appt_reply($id, 201);
});

// GET /api/v1/appointments/{id}  -> one appointment and its visit record
route('GET', '/appointments/{id}', function (int $id) {
    $user = need('owner', 'admin');
    $a = appt_for($user, $id);
    $record = row('SELECT * FROM visit_records WHERE appointment_id = ?', [$id]);
    json_out(['data' => appt_out($a) + ['visit_record' => $record ? record_out($record) : null]]);
});

// PATCH /api/v1/appointments/{id}  {appt_date, slot_time}  -> reschedule; status returns to Pending; 409 if taken
route('PATCH', '/appointments/{id}', function (int $id) {
    $user = need('owner');
    appt_for($user, $id);
    require_fields(['appt_date', 'slot_time']);
    reschedule_appointment($id, field('appt_date'), substr(field('slot_time'), 0, 5));
    appt_reply($id);
});

// PATCH /api/v1/appointments/{id}/status  {status, cancel_reason}
// Admin: Confirmed, Completed or Cancelled. Owner: Cancelled (own only). Sends the EmailJS status email.
route('PATCH', '/appointments/{id}/status', function (int $id) {
    $user = need('owner', 'admin');
    appt_for($user, $id);
    $new = field('status');
    if ($new === 'Cancelled') {
        $reason = field('cancel_reason');
        if ($reason === '') {
            fail(400, 'Please give a cancel_reason.');
        }
        if (!cancel_appointment($id, $user['role'], $reason)) {
            fail(400, 'Only Pending or Confirmed appointments can be cancelled.');
        }
    } elseif ($user['role'] !== 'admin') {
        fail(403, 'Pet owners can only cancel. The clinic confirms and completes appointments.');
    } else {
        set_appointment_status($id, $new);
    }
    appt_reply($id);
});
