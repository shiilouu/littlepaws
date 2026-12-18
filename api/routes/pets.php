<?php
// Pets (FR-03) and breeds from TheDogAPI / TheCatAPI (FR-04)

function pet_out(array $p): array
{
    return [
        'pet_id' => (int) $p['pet_id'],
        'owner_id' => (int) $p['owner_id'],
        'owner_name' => $p['owner_name'] ?? null,
        'name' => $p['name'],
        'species' => $p['species'],
        'breed' => $p['breed'],
        'age' => $p['age'] !== null ? (int) $p['age'] : null,
        'weight_kg' => $p['weight_kg'] !== null ? (float) $p['weight_kg'] : null,
        'photo' => $p['photo'],
    ];
}

/** Checks the pet fields; $old fills in what the request leaves out (for PUT). */
function pet_values(array $old = []): array
{
    $b = body();
    $get = fn (string $key) => array_key_exists($key, $b) ? trim((string) $b[$key]) : (string) ($old[$key] ?? '');
    $name = $get('name');
    $species = $get('species');
    $age = $get('age');
    $weight = $get('weight_kg');
    if ($name === '' || !in_array($species, ['dog', 'cat', 'other'], true)) {
        fail(400, 'Please give the pet\'s name and a species: dog, cat or other.');
    }
    if ($age !== '' && (!ctype_digit($age) || (int) $age > 40)) {
        fail(400, 'Please enter a valid age in years.');
    }
    if ($weight !== '' && (!is_numeric($weight) || $weight < 0 || $weight > 150)) {
        fail(400, 'Please enter a valid weight in kg.');
    }
    try {
        $photo = save_photo('photo');
    } catch (RuntimeException $e) {
        fail(400, $e->getMessage());
    }
    $photoUrl = trim((string) ($b['photo_url'] ?? ''));
    if ($photo === null && $photoUrl !== '') {
        if (!is_breed_photo_url($photoUrl)) {
            fail(400, 'photo_url must be a sample photo link from TheDogAPI or TheCatAPI.');
        }
        $photo = mb_substr($photoUrl, 0, 255);
    }
    $breed = $get('breed');
    return [
        'name' => mb_substr($name, 0, 50), 'species' => $species, 'breed' => $breed !== '' ? mb_substr($breed, 0, 100) : null,
        'age' => $age !== '' ? (int) $age : null, 'weight_kg' => $weight !== '' ? round((float) $weight, 2) : null,
        'photo' => $photo ?? ($old['photo'] ?? null),
    ];
}

// GET /api/v1/pets  -> own pets for owners, all pets for admin
route('GET', '/pets', function () {
    $user = need('owner', 'admin');
    $sql = 'SELECT p.*, u.full_name AS owner_name FROM pets p JOIN users u ON u.user_id = p.owner_id';
    $list = $user['role'] === 'owner'
        ? rows($sql . ' WHERE p.owner_id = ? ORDER BY p.pet_id', [$user['user_id']])
        : rows($sql . ' ORDER BY p.name');
    json_out(['data' => array_map('pet_out', $list)]);
});

// POST /api/v1/pets  {name, species, breed, age, weight_kg} + optional photo file or photo_url
route('POST', '/pets', function () {
    $user = need('owner');
    $v = pet_values();
    q('INSERT INTO pets (owner_id, name, species, breed, age, weight_kg, photo) VALUES (?, ?, ?, ?, ?, ?, ?)',
      [$user['user_id'], $v['name'], $v['species'], $v['breed'], $v['age'], $v['weight_kg'], $v['photo']]);
    global $pdo;
    json_out(['data' => pet_out(row('SELECT * FROM pets WHERE pet_id = ?', [(int) $pdo->lastInsertId()]))], 201);
});

// PUT /api/v1/pets/{id}  (for a new photo, send multipart POST with _method=PUT)
route('PUT', '/pets/{id}', function (int $id) {
    $user = need('owner');
    $old = pet_for($user, $id);
    $v = pet_values($old);
    q('UPDATE pets SET name = ?, species = ?, breed = ?, age = ?, weight_kg = ?, photo = ? WHERE pet_id = ?',
      [$v['name'], $v['species'], $v['breed'], $v['age'], $v['weight_kg'], $v['photo'], $id]);
    if ($v['photo'] !== $old['photo'] && $old['photo'] && str_starts_with($old['photo'], 'uploads/pets/pet_')) {
        @unlink(__DIR__ . '/../../' . $old['photo']);
    }
    json_out(['data' => pet_out(row('SELECT * FROM pets WHERE pet_id = ?', [$id]))]);
});

// DELETE /api/v1/pets/{id}  -> also removes the pet's appointments and records
route('DELETE', '/pets/{id}', function (int $id) {
    $user = need('owner');
    $pet = pet_for($user, $id);
    q('DELETE FROM pets WHERE pet_id = ?', [$id]);
    if ($pet['photo'] && str_starts_with($pet['photo'], 'uploads/pets/pet_')) {
        @unlink(__DIR__ . '/../../' . $pet['photo']);
    }
    json_out(['message' => $pet['name'] . ' was deleted.']);
});

// GET /api/v1/breeds?species=dog  -> breed list from TheDogAPI / TheCatAPI, or breed_cache when the API is down
// GET /api/v1/breeds?species=dog&breed_id=12  -> one breed with its sample photo
route('GET', '/breeds', function () {
    need('owner', 'admin');
    $species = (string) ($_GET['species'] ?? '');
    if (isset($_GET['breed_id'])) {
        $id = (int) $_GET['breed_id'];
        $url = breed_photo($id);
        $b = row('SELECT breed_cache_id AS breed_id, species, name, temperament, life_span FROM breed_cache WHERE breed_cache_id = ?', [$id]);
        json_out(['data' => ['breed_id' => $id] + $b + ['image_url' => $url]]);
    }
    $result = breeds_for($species);
    $data = array_map(fn ($b) => ['breed_id' => $b['breed_id'] !== null ? (int) $b['breed_id'] : null] + $b, $result['breeds']);
    json_out(['data' => $data, 'meta' => ['species' => $species, 'source' => $result['source'], 'count' => count($data)]]);
});
