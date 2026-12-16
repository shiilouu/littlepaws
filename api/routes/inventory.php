<?php
// Inventory and pharmacy (FR-11, FR-12, FR-13)

function item_out(array $i): array
{
    $flags = item_flags($i);
    return [
        'item_id' => (int) $i['item_id'], 'name' => $i['name'], 'category' => $i['category'],
        'stock' => (int) $i['stock'], 'low_stock_level' => (int) $i['low_stock_level'], 'expiry_date' => $i['expiry_date'],
        'low_stock' => in_array('Low stock', $flags, true),
        'near_expiry' => in_array('Expires soon', $flags, true) || in_array('Expired', $flags, true),
        'flags' => $flags,
    ];
}

function item_values(array $old = []): array
{
    $b = body();
    $get = fn (string $key) => array_key_exists($key, $b) ? trim((string) $b[$key]) : (string) ($old[$key] ?? '');
    $name = $get('name');
    $category = $get('category');
    $stock = $get('stock') === '' ? '0' : $get('stock');
    $low = $get('low_stock_level') === '' ? '10' : $get('low_stock_level');
    $expiry = $get('expiry_date');
    if ($name === '' || !in_array($category, ['medicine', 'vaccine', 'supply'], true)) {
        fail(400, 'Please give the item name and a category: medicine, vaccine or supply.');
    }
    if (!ctype_digit($stock) || !ctype_digit($low)) {
        fail(400, 'stock and low_stock_level must be whole numbers, 0 or more.');
    }
    if ($expiry !== '' && !valid_date($expiry)) {
        fail(400, 'expiry_date must be YYYY-MM-DD.');
    }
    return [mb_substr($name, 0, 100), $category, (int) $stock, (int) $low, $expiry !== '' ? $expiry : null];
}

// GET /api/v1/inventory-items?category=vaccine&attention=1  -> with low-stock and near-expiry flags
route('GET', '/inventory-items', function () {
    need('admin');
    $items = array_map('item_out', rows('SELECT * FROM inventory_items ORDER BY name'));
    if (in_array($_GET['category'] ?? '', ['medicine', 'vaccine', 'supply'], true)) {
        $items = array_values(array_filter($items, fn ($i) => $i['category'] === $_GET['category']));
    }
    if (!empty($_GET['attention'])) {
        $items = array_values(array_filter($items, fn ($i) => $i['flags']));
    }
    json_out(['data' => $items]);
});

// POST /api/v1/inventory-items  {name, category, stock, low_stock_level, expiry_date}
route('POST', '/inventory-items', function () {
    $user = need('admin');
    $v = item_values();
    q('INSERT INTO inventory_items (name, category, stock, low_stock_level, expiry_date) VALUES (?, ?, ?, ?, ?)', $v);
    global $pdo;
    $id = (int) $pdo->lastInsertId();
    if ($v[2] > 0) {
        q("INSERT INTO stock_movements (item_id, direction, quantity, reason, created_by) VALUES (?, 'in', ?, 'Opening stock', ?)", [$id, $v[2], $user['user_id']]);
    }
    json_out(['data' => item_out(row('SELECT * FROM inventory_items WHERE item_id = ?', [$id]))], 201);
});

// PUT /api/v1/inventory-items/{id}  -> a changed stock count is saved in stock_movements as a correction
route('PUT', '/inventory-items/{id}', function (int $id) {
    $user = need('admin');
    $old = row('SELECT * FROM inventory_items WHERE item_id = ?', [$id]) ?? fail(404, 'Inventory item not found.');
    $v = item_values($old);
    q('UPDATE inventory_items SET name = ?, category = ?, stock = ?, low_stock_level = ?, expiry_date = ? WHERE item_id = ?', [...$v, $id]);
    $diff = $v[2] - (int) $old['stock'];
    if ($diff !== 0) {
        q("INSERT INTO stock_movements (item_id, direction, quantity, reason, created_by) VALUES (?, ?, ?, 'Stock count corrected', ?)",
          [$id, $diff > 0 ? 'in' : 'out', abs($diff), $user['user_id']]);
    }
    json_out(['data' => item_out(row('SELECT * FROM inventory_items WHERE item_id = ?', [$id]))]);
});

// DELETE /api/v1/inventory-items/{id}
route('DELETE', '/inventory-items/{id}', function (int $id) {
    need('admin');
    $item = row('SELECT * FROM inventory_items WHERE item_id = ?', [$id]) ?? fail(404, 'Inventory item not found.');
    q('DELETE FROM inventory_items WHERE item_id = ?', [$id]);
    json_out(['message' => $item['name'] . ' was deleted.']);
});

// POST /api/v1/stock-movements  {item_id, direction: "in" | "out", quantity, reason}
// "in" when supplies arrive; "out" for a sale without a visit or an expired item
route('POST', '/stock-movements', function () {
    $user = need('admin');
    require_fields(['item_id', 'direction', 'quantity']);
    global $pdo;
    $pdo->beginTransaction();
    try {
        $item = move_stock((int) body()['item_id'], field('direction'), (int) body()['quantity'], field('reason'), null, $user['user_id']);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    $m = row('SELECT * FROM stock_movements WHERE movement_id = ?', [(int) $pdo->lastInsertId()]) ?? row('SELECT * FROM stock_movements ORDER BY movement_id DESC LIMIT 1');
    json_out(['data' => movement_out($m), 'item' => item_out(row('SELECT * FROM inventory_items WHERE item_id = ?', [$item['item_id']]))], 201);
});

function movement_out(array $m): array
{
    return ['movement_id' => (int) $m['movement_id'], 'item_id' => (int) $m['item_id'], 'direction' => $m['direction'],
            'quantity' => (int) $m['quantity'], 'reason' => $m['reason'],
            'appointment_id' => $m['appointment_id'] !== null ? (int) $m['appointment_id'] : null, 'created_at' => $m['created_at']];
}

// GET /api/v1/stock-movements?item_id=12  -> stock history of an item
route('GET', '/stock-movements', function () {
    need('admin');
    $itemId = (int) ($_GET['item_id'] ?? 0);
    if ($itemId < 1) {
        fail(400, 'Please give an item_id, e.g. /api/v1/stock-movements?item_id=1');
    }
    row('SELECT item_id FROM inventory_items WHERE item_id = ?', [$itemId]) ?? fail(404, 'Inventory item not found.');
    json_out(['data' => array_map('movement_out', rows('SELECT * FROM stock_movements WHERE item_id = ? ORDER BY movement_id DESC', [$itemId]))]);
});
