<?php
// Visit records (FR-09, FR-13, FR-17) and vaccinations (FR-10, FR-17)

function record_out(array $r): array
{
    return [
        'record_id' => (int) $r['record_id'],
        'appointment_id' => (int) $r['appointment_id'],
        'appt_date' => $r['appt_date'] ?? null,
        'appt_type' => $r['appt_type'] ?? null,
        'vet_name' => $r['vet_name'] ?? null,
        'diagnosis' => $r['diagnosis'],
        'treatment' => $r['treatment'],
        'prescription' => $r['prescription'],
        'medicines_given' => $r['medicines_given'],
        'created_at' => $r['created_at'],
    ];
}

function vaccine_out(array $v): array
{
    $due = $v['next_due_date'];
    $label = $due === null ? 'No next dose' : ($due < today() ? 'Overdue' : ($due <= date('Y-m-d', strtotime('+30 days')) ? 'Due soon' : 'Up to date'));
    return ['vaccination_id' => (int) $v['vaccination_id'], 'pet_id' => (int) $v['pet_id'], 'vaccine_name' => $v['vaccine_name'],
            'date_given' => $v['date_given'], 'next_due_date' => $due, 'due_status' => $label];
}

// POST /api/v1/appointments/{id}/visit-records
// {diagnosis, treatment, prescription, medicines: [{item_id, quantity}], mark_completed: true}
// The medicines are deducted from stock and saved in stock_movements.
route('POST', '/appointments/{id}/visit-records', function (int $id) {
    $user = need('admin');
    $medicines = [];
    foreach ((array) (body()['medicines'] ?? []) as $m) {
        $itemId = (int) ($m['item_id'] ?? 0);
        if ($itemId < 1) {
            fail(400, 'Each medicine needs an item_id and a quantity.');
        }
        $medicines[$itemId] = ($medicines[$itemId] ?? 0) + (int) ($m['quantity'] ?? 0);
    }
    $mark = filter_var(body()['mark_completed'] ?? true, FILTER_VALIDATE_BOOLEAN);
    $recordId = record_visit($id, field('diagnosis', 5000), field('treatment', 5000), field('prescription', 5000), $medicines, $mark, $user['user_id']);
    json_out(['data' => record_out(row('SELECT * FROM visit_records WHERE record_id = ?', [$recordId]))], 201);
});

// GET /api/v1/pets/{id}/visit-records
route('GET', '/pets/{id}/visit-records', function (int $id) {
    $user = need('owner', 'admin');
    pet_for($user, $id);
    $list = rows(
        'SELECT r.*, a.appt_date, a.appt_type, v.full_name AS vet_name FROM visit_records r
           JOIN appointments a ON a.appointment_id = r.appointment_id JOIN vets v ON v.vet_id = a.vet_id
          WHERE a.pet_id = ? ORDER BY a.appt_date DESC',
        [$id]
    );
    json_out(['data' => array_map('record_out', $list)]);
});

// POST /api/v1/pets/{id}/vaccinations  {vaccine_name, date_given, next_due_date}
route('POST', '/pets/{id}/vaccinations', function (int $id) {
    need('admin');
    pet_for(['role' => 'admin', 'user_id' => 0], $id);
    $error = add_vaccine($id, field('vaccine_name', 100), field('date_given'), field('next_due_date'));
    if ($error) {
        fail(400, $error);
    }
    global $pdo;
    json_out(['data' => vaccine_out(row('SELECT * FROM vaccinations WHERE vaccination_id = ?', [(int) $pdo->lastInsertId()]))], 201);
});

// GET /api/v1/pets/{id}/vaccinations  -> the pet's vaccination tracker
route('GET', '/pets/{id}/vaccinations', function (int $id) {
    $user = need('owner', 'admin');
    pet_for($user, $id);
    $list = rows('SELECT * FROM vaccinations WHERE pet_id = ? ORDER BY next_due_date IS NULL, next_due_date', [$id]);
    json_out(['data' => array_map('vaccine_out', $list)]);
});
