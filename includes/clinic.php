<?php
// Clinic actions shared by the web pages and the REST API, so both follow the same rules
// and both send the EmailJS emails.

/** An error the user can fix. The code is the HTTP status the API returns (400, 403, 404, 409). */
class ClinicError extends RuntimeException
{
}

/** Books an appointment (FR-05, FR-06, FR-14). Returns the new appointment ID. */
function book_appointment(int $petId, int $vetId, string $type, string $reason, string $date, string $slot): int
{
    global $pdo;
    if (!in_array($type, APPT_TYPES, true)) {
        throw new ClinicError('Appointment type must be checkup, vaccination, consultation or surgery.', 400);
    }
    if (trim($reason) === '') {
        throw new ClinicError('Please enter the reason for the visit.', 400);
    }
    if (!valid_date($date) || $date < today()) {
        throw new ClinicError('Please pick today or a later date.', 400);
    }
    if (!in_array($slot, SLOTS, true)) {
        throw new ClinicError('Please pick a time slot.', 400);
    }
    if (!row('SELECT vet_id FROM vets WHERE vet_id = ? AND is_active = 1', [$vetId])) {
        throw new ClinicError('This vet cannot be booked.', 400);
    }
    // Lock this vet while checking the slot, so two owners cannot book the same slot at once
    $pdo->beginTransaction();
    q('SELECT vet_id FROM vets WHERE vet_id = ? FOR UPDATE', [$vetId]);
    if (!in_array($slot, free_slots($vetId, $date), true)) {
        $pdo->rollBack();
        throw new ClinicError('Sorry, that time slot was just taken. Please pick another one.', 409);
    }
    q('INSERT INTO appointments (pet_id, vet_id, appt_type, reason, appt_date, slot_time) VALUES (?, ?, ?, ?, ?, ?)',
      [$petId, $vetId, $type, mb_substr(trim($reason), 0, 255), $date, $slot . ':00']);
    $id = (int) $pdo->lastInsertId();
    $pdo->commit();
    notify_appointment($id, 'booked');
    return $id;
}

/** Moves an appointment to a new date and slot. It goes back to Pending (FR-07). */
function reschedule_appointment(int $id, string $date, string $slot): void
{
    global $pdo;
    $a = row('SELECT * FROM appointments WHERE appointment_id = ?', [$id]);
    if (!$a || !in_array($a['status'], ['Pending', 'Confirmed'], true)) {
        throw new ClinicError('Only Pending or Confirmed appointments can be rescheduled.', 400);
    }
    if (!valid_date($date) || !in_array($slot, SLOTS, true)) {
        throw new ClinicError('Please pick a new date and a free time slot.', 400);
    }
    $pdo->beginTransaction();
    q('SELECT vet_id FROM vets WHERE vet_id = ? FOR UPDATE', [$a['vet_id']]);
    if (!in_array($slot, free_slots((int) $a['vet_id'], $date, $id), true)) {
        $pdo->rollBack();
        throw new ClinicError('That time slot is not free. Please pick another one.', 409);
    }
    q("UPDATE appointments SET appt_date = ?, slot_time = ?, status = 'Pending' WHERE appointment_id = ?", [$date, $slot . ':00', $id]);
    $pdo->commit();
    notify_appointment($id, 'rescheduled');
}

/**
 * Confirms or completes an appointment (FR-08, FR-19).
 * Allowed: Pending -> Confirmed, Confirmed -> Completed. Confirming emails the owner.
 */
function set_appointment_status(int $id, string $new): void
{
    $from = ['Confirmed' => 'Pending', 'Completed' => 'Confirmed'][$new] ?? null;
    if (!$from) {
        throw new ClinicError('Status can only be changed to Confirmed, Completed or Cancelled.', 400);
    }
    if (q('UPDATE appointments SET status = ? WHERE appointment_id = ? AND status = ?', [$new, $id, $from])->rowCount() === 0) {
        throw new ClinicError("Only $from appointments can be changed to $new.", 400);
    }
    if ($new === 'Confirmed') {
        notify_appointment($id, 'confirmed');
    }
}

/**
 * Cancels a Pending or Confirmed appointment, saves why and by whom, and emails the owner.
 * Returns false if it cannot be cancelled.
 */
function cancel_appointment(int $id, string $by, string $reason): bool
{
    $stmt = q("UPDATE appointments SET status = 'Cancelled', cancel_reason = ?, cancelled_by = ?
                WHERE appointment_id = ? AND status IN ('Pending', 'Confirmed')", [$reason, $by, $id]);
    if ($stmt->rowCount() === 0) {
        return false;
    }
    notify_appointment($id, 'cancelled');
    return true;
}

/**
 * Adds or removes stock and saves the change in stock_movements (FR-11, FR-13).
 * Stock never goes below zero. Call inside a transaction when several items change together.
 */
function move_stock(int $itemId, string $direction, int $qty, string $reason, ?int $appointmentId = null, ?int $userId = null): array
{
    if (!in_array($direction, ['in', 'out'], true)) {
        throw new ClinicError('Direction must be "in" or "out".', 400);
    }
    if ($qty < 1) {
        throw new ClinicError('Quantity must be at least 1.', 400);
    }
    $item = row('SELECT * FROM inventory_items WHERE item_id = ? FOR UPDATE', [$itemId]);
    if (!$item) {
        throw new ClinicError('Inventory item not found.', 404);
    }
    if ($direction === 'out' && (int) $item['stock'] < $qty) {
        throw new ClinicError('Not enough stock for ' . $item['name'] . ': only ' . $item['stock'] . ' left.', 400);
    }
    q('UPDATE inventory_items SET stock = stock ' . ($direction === 'in' ? '+' : '-') . ' ? WHERE item_id = ?', [$qty, $itemId]);
    q('INSERT INTO stock_movements (item_id, direction, quantity, reason, appointment_id, created_by) VALUES (?, ?, ?, ?, ?, ?)',
      [$itemId, $direction, $qty, $reason !== '' ? mb_substr($reason, 0, 255) : null, $appointmentId, $userId]);
    $item['stock'] = (int) $item['stock'] + ($direction === 'in' ? $qty : -$qty);
    return $item;
}

/**
 * Saves the visit form and deducts the medicines given from stock (FR-09, FR-13).
 * $medicines: [item_id => quantity]. Returns the new record ID.
 */
function record_visit(int $appointmentId, string $diagnosis, ?string $treatment, ?string $prescription, array $medicines, bool $markCompleted, ?int $userId): int
{
    global $pdo;
    $a = row('SELECT * FROM appointments WHERE appointment_id = ?', [$appointmentId]);
    if (!$a) {
        throw new ClinicError('Appointment not found.', 404);
    }
    if (!in_array($a['status'], ['Confirmed', 'Completed'], true)) {
        throw new ClinicError('A visit record can only be added to a Confirmed or Completed appointment.', 400);
    }
    if (row('SELECT record_id FROM visit_records WHERE appointment_id = ?', [$appointmentId])) {
        throw new ClinicError('This appointment already has a visit record.', 409);
    }
    if (trim($diagnosis) === '') {
        throw new ClinicError('Please enter the diagnosis.', 400);
    }
    foreach ($medicines as $qty) {
        if ((int) $qty < 1) {
            throw new ClinicError('Please enter a quantity of at least 1 for each medicine.', 400);
        }
    }
    $pdo->beginTransaction();
    try {
        $given = [];
        foreach ($medicines as $itemId => $qty) {
            $item = move_stock((int) $itemId, 'out', (int) $qty, 'Given during visit #' . $appointmentId, $appointmentId, $userId);
            $given[] = $item['name'] . ' x ' . $qty;
        }
        q('INSERT INTO visit_records (appointment_id, diagnosis, treatment, prescription, medicines_given) VALUES (?, ?, ?, ?, ?)',
          [$appointmentId, trim($diagnosis), $treatment ?: null, $prescription ?: null, $given ? mb_substr(implode(', ', $given), 0, 255) : null]);
        $recordId = (int) $pdo->lastInsertId();
        if ($markCompleted && $a['status'] === 'Confirmed') {
            q("UPDATE appointments SET status = 'Completed' WHERE appointment_id = ?", [$appointmentId]);
        }
        $pdo->commit();
        return $recordId;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** Records a vaccine and its next due date (FR-10). Returns an error message, or '' when saved. */
function add_vaccine(int $petId, string $name, string $given, string $next): string
{
    if (trim($name) === '' || !valid_date($given) || $given > today()) {
        return 'Please enter the vaccine name and a valid date given (not in the future).';
    }
    if ($next !== '' && (!valid_date($next) || $next <= $given)) {
        return 'Next due date must be after the date given.';
    }
    q('INSERT INTO vaccinations (pet_id, vaccine_name, date_given, next_due_date) VALUES (?, ?, ?, ?)',
      [$petId, mb_substr(trim($name), 0, 100), $given, $next !== '' ? $next : null]);
    return '';
}

/** Photo address for an <img>: a saved upload path or a sample photo URL from the breed API. */
function photo_src(?string $photo): string
{
    if (!$photo) {
        return '';
    }
    return str_starts_with($photo, 'https://') ? $photo : base_url($photo);
}
