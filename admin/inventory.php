<?php
// Inventory and pharmacy: add, edit, delete items and add stock (FR-11). Red = low stock or near expiry (FR-12).
$root = '../';
require __DIR__ . '/../includes/init.php';
$me = require_role('admin');

$error = '';
$form = ['item_id' => 0, 'name' => '', 'category' => 'medicine', 'stock' => 0, 'low_stock_level' => 10, 'expiry_date' => ''];
if (isset($_GET['edit'])) {
    $form = row('SELECT * FROM inventory_items WHERE item_id = ?', [(int) $_GET['edit']]) ?? $form;
}

if (is_post()) {
    check_csrf();
    $id = (int) post('item_id');
    $action = post('action');

    if ($action === 'delete') {
        $item = row('SELECT name FROM inventory_items WHERE item_id = ?', [$id]);
        q('DELETE FROM inventory_items WHERE item_id = ?', [$id]);
        flash(($item['name'] ?? 'Item') . ' was deleted.');
        redirect('inventory.php');
    }

    // Stock in (delivery) or out (sold without a visit, expired, damaged). Saved in stock_movements (FR-11).
    if ($action === 'move_stock') {
        $moves = ['delivery' => ['in', 'New delivery'], 'sold' => ['out', 'Sold without a visit'], 'expired' => ['out', 'Expired'], 'damaged' => ['out', 'Damaged or lost']];
        [$direction, $why] = $moves[post('move')] ?? $moves['delivery'];
        try {
            $item = move_stock($id, $direction, (int) post('qty'), $why, null, $me['user_id']);
            flash(($direction === 'in' ? 'Added ' : 'Removed ') . (int) post('qty') . ($direction === 'in' ? ' to ' : ' from ') . $item['name'] . '. Now ' . $item['stock'] . ' in stock.');
        } catch (ClinicError $ex) {
            flash($ex->getMessage(), 'danger');
        }
        redirect($_SERVER['REQUEST_URI']);
    }

    // Add or edit an item
    $form = ['item_id' => $id, 'name' => post('name'), 'category' => post('category'), 'stock' => post('stock'),
             'low_stock_level' => post('low_stock_level'), 'expiry_date' => post('expiry_date')];
    if ($form['name'] === '' || !in_array($form['category'], ['medicine', 'vaccine', 'supply'], true)) {
        $error = 'Please enter the item name and category.';
    } elseif (!ctype_digit((string) $form['stock']) || !ctype_digit((string) $form['low_stock_level'])) {
        $error = 'Stock and low-stock level must be whole numbers, 0 or more.';
    } elseif ($form['expiry_date'] !== '' && !valid_date($form['expiry_date'])) {
        $error = 'Please enter a valid expiry date.';
    } else {
        $values = [mb_substr($form['name'], 0, 100), $form['category'], (int) $form['stock'], (int) $form['low_stock_level'], $form['expiry_date'] ?: null];
        // A changed stock count is saved in stock_movements as a correction, so the history stays complete
        $before = $id ? (int) (row('SELECT stock FROM inventory_items WHERE item_id = ?', [$id])['stock'] ?? 0) : 0;
        if ($id) {
            q('UPDATE inventory_items SET name = ?, category = ?, stock = ?, low_stock_level = ?, expiry_date = ? WHERE item_id = ?', [...$values, $id]);
            flash('Item updated.');
        } else {
            q('INSERT INTO inventory_items (name, category, stock, low_stock_level, expiry_date) VALUES (?, ?, ?, ?, ?)', $values);
            $id = (int) $pdo->lastInsertId();
            flash('Item added.');
        }
        $diff = (int) $form['stock'] - $before;
        if ($diff !== 0) {
            q('INSERT INTO stock_movements (item_id, direction, quantity, reason, created_by) VALUES (?, ?, ?, ?, ?)',
              [$id, $diff > 0 ? 'in' : 'out', abs($diff), $before === 0 && !(int) post('item_id') ? 'Opening stock' : 'Stock count corrected', $me['user_id']]);
        }
        redirect('inventory.php');
    }
}

$cat = in_array($_GET['cat'] ?? '', ['medicine', 'vaccine', 'supply', 'attention'], true) ? $_GET['cat'] : '';
$items = rows('SELECT * FROM inventory_items ORDER BY name');
// Stock history of one item (FR-11)
$historyItem = isset($_GET['history']) ? row('SELECT * FROM inventory_items WHERE item_id = ?', [(int) $_GET['history']]) : null;
$history = $historyItem ? rows(
    'SELECT m.*, u.full_name AS by_name FROM stock_movements m LEFT JOIN users u ON u.user_id = m.created_by
      WHERE m.item_id = ? ORDER BY m.movement_id DESC LIMIT 50', [$historyItem['item_id']]) : [];
$attention = count(array_filter($items, fn ($i) => item_flags($i)));
$shown = array_filter($items, fn ($i) => $cat === '' || ($cat === 'attention' ? (bool) item_flags($i) : $i['category'] === $cat));

$title = 'Inventory · Little Paws admin';
$layout = 'admin';
$active = 'inventory';
require __DIR__ . '/../includes/header.php';
?>
<div class="mb-4"><h1 class="lp-page-title">Inventory and pharmacy</h1><p class="text-secondary m-0">Medicines, vaccines and supplies. Items in red are low on stock, expiring within 30 days, or expired.</p></div>
<div class="d-flex flex-wrap gap-2 mb-3">
  <?php foreach (['' => 'All', 'medicine' => 'Medicines', 'vaccine' => 'Vaccines', 'supply' => 'Supplies'] as $key => $label): ?>
    <a href="?cat=<?= $key ?>" class="lp-choice<?= $cat === $key ? ' is-on' : '' ?>"><?= $label ?></a>
  <?php endforeach; ?>
  <a href="?cat=attention" class="lp-choice<?= $cat === 'attention' ? ' is-on' : '' ?>"><i class="bi bi-exclamation-circle <?= $cat === 'attention' ? '' : 'text-flag' ?>"></i>Needs attention · <?= $attention ?></a>
</div>
<form method="post" class="lp-card lp-card-lg mb-4">
  <?= csrf_field() ?><input type="hidden" name="item_id" value="<?= (int) $form['item_id'] ?>">
  <h2 class="h5 mb-3"><?= $form['item_id'] ? 'Edit ' . e($form['name']) : 'Add item' ?></h2>
  <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
  <div class="row g-3 align-items-end">
    <div class="col-md-6 col-xl-3"><label class="form-label" for="name">Item name</label><input class="form-control" id="name" name="name" value="<?= e($form['name']) ?>" maxlength="100" required></div>
    <div class="col-md-6 col-xl-2"><label class="form-label" for="category">Category</label><select class="form-select" id="category" name="category">
      <?php foreach (['medicine' => 'Medicine', 'vaccine' => 'Vaccine', 'supply' => 'Supply'] as $val => $label): ?><option value="<?= $val ?>" <?= $form['category'] === $val ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?>
    </select></div>
    <div class="col-6 col-md-3 col-xl-1"><label class="form-label" for="stock">In stock</label><input type="number" min="0" class="form-control" id="stock" name="stock" value="<?= e($form['stock']) ?>" required></div>
    <div class="col-6 col-md-3 col-xl-2"><label class="form-label" for="low_stock_level">Low-stock level</label><input type="number" min="0" class="form-control" id="low_stock_level" name="low_stock_level" value="<?= e($form['low_stock_level']) ?>" required></div>
    <div class="col-md-6 col-xl-2"><label class="form-label" for="expiry_date">Expiry (optional)</label><input type="date" class="form-control" id="expiry_date" name="expiry_date" value="<?= e($form['expiry_date']) ?>"></div>
    <div class="col-md-6 col-xl-2 d-flex gap-2"><button type="submit" class="btn btn-primary btn-pill flex-fill py-2">Save item</button><?php if ($form['item_id']): ?><a href="inventory.php" class="btn btn-light btn-pill py-2">Cancel</a><?php endif; ?></div>
  </div>
</form>
<section class="lp-card lp-card-lg"><div class="table-responsive"><table class="table lp-table">
    <thead><tr><th>Item</th><th>Category</th><th>In stock</th><th>Low-stock level</th><th>Expiry</th><th>Stock in or out</th><th class="text-end">Actions</th></tr></thead>
    <tbody>
      <?php foreach ($shown as $i): $flags = item_flags($i); ?>
        <tr class="<?= $flags ? 'lp-flag' : '' ?>">
          <td><span class="lp-item-name"><?= e($i['name']) ?></span><?= $flags ? '<br><small class="fw-semibold">' . e(implode(' · ', $flags)) . '</small>' : '' ?></td>
          <td><?= e(ucfirst($i['category'])) ?></td><td class="fw-semibold"><?= $i['stock'] ?></td><td><?= $i['low_stock_level'] ?></td>
          <td class="text-nowrap"><?= $i['expiry_date'] ? fmt_date($i['expiry_date']) : '—' ?></td>
          <td><form method="post" class="d-flex gap-1" style="min-width:260px"><?= csrf_field() ?><input type="hidden" name="action" value="move_stock"><input type="hidden" name="item_id" value="<?= $i['item_id'] ?>">
            <select class="form-select form-select-sm" name="move" aria-label="Kind of stock change for <?= e($i['name']) ?>" style="width:120px">
              <option value="delivery">Delivery (+)</option><option value="sold">Sold (−)</option><option value="expired">Expired (−)</option><option value="damaged">Damaged (−)</option>
            </select>
            <input type="number" min="1" class="form-control form-control-sm" name="qty" placeholder="Qty" aria-label="Quantity for <?= e($i['name']) ?>" required style="width:70px">
            <button type="submit" class="btn btn-sm btn-primary btn-pill">Save</button></form></td>
          <td class="text-end text-nowrap">
            <a href="?history=<?= $i['item_id'] ?><?= $cat ? '&cat=' . $cat : '' ?>#history" class="btn btn-sm btn-soft btn-pill">History</a>
            <a href="?edit=<?= $i['item_id'] ?><?= $cat ? '&cat=' . $cat : '' ?>" class="btn btn-sm btn-soft btn-pill">Edit</a>
            <form method="post" class="d-inline" data-confirm="Delete <?= e($i['name']) ?>? This cannot be undone." data-confirm-yes="Delete item">
              <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="item_id" value="<?= $i['item_id'] ?>">
              <button type="submit" class="btn btn-sm btn-soft-danger btn-pill" aria-label="Delete <?= e($i['name']) ?>"><i class="bi bi-trash"></i></button></form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$shown): ?><tr><td colspan="7" class="lp-empty"><i class="bi bi-box-seam"></i>No items here.</td></tr><?php endif; ?>
    </tbody>
  </table></div></section>
<?php if ($historyItem): ?>
<section class="lp-card lp-card-lg mt-4" id="history">
  <div class="d-flex justify-content-between align-items-center mb-3"><h2 class="lp-section-title">Stock history · <?= e($historyItem['name']) ?></h2><a href="inventory.php<?= $cat ? '?cat=' . $cat : '' ?>" class="small fw-semibold">Close</a></div>
  <div class="table-responsive"><table class="table lp-table">
    <thead><tr><th>Date</th><th>Change</th><th>Reason</th><th>By</th></tr></thead>
    <tbody>
      <?php foreach ($history as $m): ?>
        <tr><td class="text-nowrap"><?= date('M j, Y g:i A', strtotime($m['created_at'])) ?></td>
          <td class="fw-semibold <?= $m['direction'] === 'in' ? 'text-success' : 'text-flag' ?>"><?= $m['direction'] === 'in' ? '+' : '−' ?><?= $m['quantity'] ?></td>
          <td><?= e($m['reason'] ?: '—') ?><?= $m['appointment_id'] ? ' · <a href="visit.php?id=' . $m['appointment_id'] . '">Open visit</a>' : '' ?></td>
          <td><?= e($m['by_name'] ?: '—') ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$history): ?><tr><td colspan="4" class="lp-empty"><i class="bi bi-clock-history"></i>No stock changes yet.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
