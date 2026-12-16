<?php
// Vets (FR-20) and free time slots (FR-05, FR-06)

function vet_out(array $v, bool $admin): array
{
    $out = ['vet_id' => (int) $v['vet_id'], 'full_name' => $v['full_name'], 'specialization' => $v['specialization'], 'is_active' => (bool) $v['is_active']];
    if ($admin) {
        $out['email'] = $v['email'];
    }
    return $out;
}

function vet_values(array $old = []): array
{
    $b = body();
    $get = fn (string $key) => array_key_exists($key, $b) ? trim((string) $b[$key]) : (string) ($old[$key] ?? '');
    $name = $get('full_name');
    $email = strtolower($get('email'));
    if ($name === '') {
        fail(400, 'Please give the vet\'s full_name.');
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        fail(400, 'Please enter a valid email address.');
    }
    $active = array_key_exists('is_active', $b) ? filter_var($b['is_active'], FILTER_VALIDATE_BOOLEAN) : (bool) ($old['is_active'] ?? true);
    $spec = $get('specialization');
    return [mb_substr($name, 0, 100), $spec !== '' ? mb_substr($spec, 0, 100) : null, $email !== '' ? mb_substr($email, 0, 150) : null, $active ? 1 : 0];
}

// GET /api/v1/vets  -> active vets for owners, all vets for admin
route('GET', '/vets', function () {
    $user = need('owner', 'admin');
    $admin = $user['role'] === 'admin';
    $list = rows('SELECT * FROM vets' . ($admin ? '' : ' WHERE is_active = 1') . ' ORDER BY full_name');
    json_out(['data' => array_map(fn ($v) => vet_out($v, $admin), $list)]);
});

// POST /api/v1/vets  {full_name, specialization, email, is_active}
route('POST', '/vets', function () {
    need('admin');
    q('INSERT INTO vets (full_name, specialization, email, is_active) VALUES (?, ?, ?, ?)', vet_values());
    global $pdo;
    json_out(['data' => vet_out(row('SELECT * FROM vets WHERE vet_id = ?', [(int) $pdo->lastInsertId()]), true)], 201);
});

// PUT /api/v1/vets/{id}  -> edit or deactivate (is_active: false)
route('PUT', '/vets/{id}', function (int $id) {
    need('admin');
    $old = row('SELECT * FROM vets WHERE vet_id = ?', [$id]) ?? fail(404, 'Vet not found.');
    q('UPDATE vets SET full_name = ?, specialization = ?, email = ?, is_active = ? WHERE vet_id = ?', [...vet_values($old), $id]);
    json_out(['data' => vet_out(row('SELECT * FROM vets WHERE vet_id = ?', [$id]), true)]);
});

// GET /api/v1/vets/{id}/slots?date=2026-12-01  -> free slots only; taken slots are left out
route('GET', '/vets/{id}/slots', function (int $id) {
    $user = need('owner', 'admin');
    $vet = row('SELECT * FROM vets WHERE vet_id = ?', [$id]);
    if (!$vet || (!$vet['is_active'] && $user['role'] === 'owner')) {
        fail(404, 'Vet not found.');
    }
    $date = (string) ($_GET['date'] ?? today());
    if (!valid_date($date)) {
        fail(400, 'Please give a date as YYYY-MM-DD.');
    }
    $away = vet_away($id, $date);
    json_out(['data' => [
        'vet_id' => $id,
        'date' => $date,
        'free_slots' => $vet['is_active'] ? free_slots($id, $date) : [],
        'vet_away' => $away ? ['from' => $away['start_date'], 'to' => $away['end_date'], 'reason' => $away['reason']] : null,
    ]]);
});
