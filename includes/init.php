<?php
// Loaded at the top of every page
declare(strict_types=1);

require __DIR__ . '/config.php';
require __DIR__ . '/env.php';
date_default_timezone_set(APP_TIMEZONE);
session_start();

// Fixed clinic time slots (one appointment per vet per slot)
const SLOTS = ['09:00', '10:00', '11:00', '13:00', '14:00', '15:00', '16:00'];
const APPT_TYPES = ['checkup', 'vaccination', 'consultation', 'surgery'];
const NEAR_EXPIRY_DAYS = 30;   // items expiring within 30 days are shown in red

// Choices in the cancel dialog. "Other" lets the user type their own reason.
const OWNER_CANCEL_REASONS = ['Schedule conflict', 'My pet is feeling better', 'Booked by mistake', 'Other'];
const ADMIN_CANCEL_REASONS = ['Vet is not available', 'Clinic is closed on this date', 'Owner asked to cancel', 'Other'];

// ---------- Database ----------

try {
    $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec("SET time_zone = '" . date('P') . "'");
} catch (PDOException $e) {
    $message = 'Cannot connect to the database. Check includes/config.php and make sure MySQL is running.';
    if (defined('LP_API')) {
        http_response_code(500);
        header('Content-Type: application/json');
        exit(json_encode(['error' => ['status' => 500, 'message' => $message]]));
    }
    exit($message);
}

/** Runs a query with ? placeholders and returns the statement. */
function q(string $sql, array $params = []): PDOStatement
{
    global $pdo;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function rows(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

function row(string $sql, array $params = []): ?array
{
    $r = q($sql, $params)->fetch();
    return $r ?: null;
}

// ---------- Login session ----------

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

/** Sends visitors to the login page, and users of the other role to their own home. */
function require_role(string $role): array
{
    $user = current_user();
    if (!$user) {
        redirect(base_url('login.php'));
    }
    if ($user['role'] !== $role) {
        redirect(home_url($user));
    }
    return $user;
}

function home_url(array $user): string
{
    return base_url($user['role'] === 'admin' ? 'admin/dashboard.php' : 'owner/dashboard.php');
}

// ---------- Helpers ----------

/** Path from the current page to the site root ("" or "../"). Set $root before including this file. */
function base_url(string $path = ''): string
{
    global $root;
    return ($root ?? '') . $path;
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/** Escapes text for HTML. Use it for every value u print. */
function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/** One-time message shown after a redirect. */
function flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'][] = [$message, $type];
}

/** Hidden token that protects forms from being sent by other sites. */
function csrf_field(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return '<input type="hidden" name="csrf" value="' . $_SESSION['csrf'] . '">';
}

function check_csrf(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        flash('Your session expired. Please try again.', 'danger');
        redirect($_SERVER['REQUEST_URI']);
    }
}

function is_post(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

function post(string $key): string
{
    return trim((string) ($_POST[$key] ?? ''));
}

function today(): string
{
    return date('Y-m-d');
}

function valid_date(string $value): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $value);
    return $d && $d->format('Y-m-d') === $value;
}

function fmt_date(?string $date, bool $withDay = false): string
{
    return $date ? date($withDay ? 'D, M j, Y' : 'M j, Y', strtotime($date)) : '';
}

function fmt_short(string $date): string
{
    return date('D, M j', strtotime($date));
}

function fmt_time(string $time): string
{
    return date('g:i A', strtotime($time));
}

/** Status label: Pending gray, Confirmed blue, Completed green, Cancelled red. */
function status_badge(string $status): string
{
    return '<span class="lp-status lp-status-' . e($status) . '">' . e($status) . '</span>';
}

function pet_meta(array $p): string
{
    $bits = [ucfirst($p['species'])];
    if ($p['breed']) {
        $bits[] = $p['breed'];
    }
    if ($p['age'] !== null) {
        $bits[] = $p['age'] . ($p['age'] == 1 ? ' yr' : ' yrs');
    }
    if ($p['weight_kg'] !== null) {
        $bits[] = (float) $p['weight_kg'] . ' kg';
    }
    return implode(' · ', $bits);
}

function pet_avatar(array $p, string $size = ''): string
{
    $tones = ['blue', 'lavender', 'butter', 'mint'];
    $class = 'lp-avatar lp-tone-' . $tones[$p['pet_id'] % 4] . ($size ? " lp-avatar-$size" : '');
    if (!empty($p['photo'])) {
        return '<span class="' . $class . '"><img src="' . e(photo_src($p['photo'])) . '" alt=""></span>';
    }
    return '<span class="' . $class . '">' . e(strtoupper(substr($p['name'], 0, 1))) . '</span>';
}

/** The vet's unavailable period that covers this date, or null when the vet is in. */
function vet_away(int $vetId, string $date): ?array
{
    return row('SELECT * FROM vet_unavailability WHERE vet_id = ? AND ? BETWEEN start_date AND end_date LIMIT 1', [$vetId, $date]);
}

/** Free slots of a vet on a date. Booked slots, past times today and the vet's days off are left out (FR-06). */
function free_slots(int $vetId, string $date, int $ignoreAppointment = 0): array
{
    if ($date < today() || vet_away($vetId, $date)) {
        return [];
    }
    $taken = array_column(rows(
        "SELECT TIME_FORMAT(slot_time, '%H:%i') AS t FROM appointments
          WHERE vet_id = ? AND appt_date = ? AND status <> 'Cancelled' AND appointment_id <> ?",
        [$vetId, $date, $ignoreAppointment]
    ), 't');
    $now = date('H:i');
    return array_values(array_filter(SLOTS, fn ($s) => !in_array($s, $taken, true) && ($date > today() || $s > $now)));
}

/** Red flags for an inventory item (FR-12). */
function item_flags(array $i): array
{
    $flags = [];
    if ($i['expiry_date'] !== null && $i['expiry_date'] < today()) {
        $flags[] = 'Expired';
    } elseif ($i['expiry_date'] !== null && $i['expiry_date'] <= date('Y-m-d', strtotime('+' . NEAR_EXPIRY_DAYS . ' days'))) {
        $flags[] = 'Expires soon';
    }
    if ((int) $i['stock'] <= (int) $i['low_stock_level']) {
        $flags[] = 'Low stock';
    }
    return $flags;
}

function vaccine_badge(?string $due): string
{
    if ($due === null) {
        return '<span class="lp-chip lp-chip-gray">No next dose</span>';
    }
    if ($due < today()) {
        return '<span class="lp-chip lp-chip-red">Overdue</span>';
    }
    if ($due <= date('Y-m-d', strtotime('+30 days'))) {
        return '<span class="lp-chip lp-chip-yellow">Due soon</span>';
    }
    return '<span class="lp-chip lp-chip-green">Up to date</span>';
}

/** Saves an uploaded pet photo and returns its path, or null when none was chosen. */
function save_photo(string $field): ?string
{
    $file = $_FILES[$field] ?? null;
    if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 3 * 1024 * 1024) {
        throw new RuntimeException('The photo must be an image of 3 MB or smaller.');
    }
    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset($types[$mime])) {
        throw new RuntimeException('The photo must be a JPG, PNG, WEBP or GIF image.');
    }
    $name = 'pet_' . bin2hex(random_bytes(8)) . '.' . $types[$mime];
    if (!move_uploaded_file($file['tmp_name'], __DIR__ . '/../uploads/pets/' . $name)) {
        throw new RuntimeException('The photo could not be saved. Make the uploads/pets folder writable (see README).');
    }
    return 'uploads/pets/' . $name;
}

// ---------- Cancelling ----------

/** Reason picked in the cancel dialog: the chosen option, or the typed text for "Other". */
function posted_cancel_reason(): string
{
    $choice = post('cancel_reason');
    $other = post('cancel_other');
    if ($choice === 'Other' || $choice === '') {
        return mb_substr($other, 0, 255);
    }
    return mb_substr($other !== '' ? "$choice: $other" : $choice, 0, 255);
}

/** Line shown under a Cancelled status: who cancelled and why. */
function cancel_note(array $a, bool $forOwner): string
{
    if ($a['status'] !== 'Cancelled') {
        return '';
    }
    $who = $a['cancelled_by'] === 'admin' ? ($forOwner ? 'Cancelled by the clinic' : 'Cancelled by clinic') : ($forOwner ? 'You cancelled' : 'Cancelled by owner');
    return '<small class="d-block text-secondary mt-1">' . $who . ($a['cancel_reason'] ? ': ' . e($a['cancel_reason']) : '') . '</small>';
}

/** Link to the booking page with the same pet, vet, type and reason filled in. */
function rebook_url(array $a, string $prefix = ''): string
{
    return $prefix . 'book.php?' . http_build_query(['pet' => $a['pet_id'], 'vet' => $a['vet_id'], 'type' => $a['appt_type'], 'reason' => $a['reason']]);
}

/** Cancel dialog (Bootstrap modal). Buttons with data-cancel-id open it. */
function cancel_modal(array $reasons, string $title, string $note = '', ?string $rescheduleUrl = null): string
{
    $options = '';
    foreach ($reasons as $r) {
        $options .= '<option value="' . e($r) . '">' . e($r) . '</option>';
    }
    return '<div class="modal fade" id="cancel-modal" tabindex="-1" aria-labelledby="cancel-title" aria-hidden="true"><div class="modal-dialog modal-dialog-centered">'
        . '<form method="post" class="modal-content rounded-5 border-0">' . csrf_field()
        . '<input type="hidden" name="action" value="cancel"><input type="hidden" name="appointment_id" id="cancel-id" value="">'
        . '<div class="modal-header border-0 px-4 pt-4"><h2 class="modal-title fs-5" id="cancel-title">' . e($title) . '</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>'
        . '<div class="modal-body px-4">' . ($note ? '<p class="text-secondary small" id="cancel-note">' . e($note) . '</p>' : '<p class="text-secondary small" id="cancel-note"></p>')
        . '<label class="form-label" for="cancel_reason">Reason for cancelling</label><select class="form-select mb-3" id="cancel_reason" name="cancel_reason" required>' . $options . '</select>'
        . '<label class="form-label" for="cancel_other">Details <span class="text-secondary fw-normal">(required for "Other")</span></label>'
        . '<textarea class="form-control" id="cancel_other" name="cancel_other" rows="2" maxlength="200" placeholder="Add a short note"></textarea>'
        . ($rescheduleUrl ? '<div class="alert alert-primary rounded-4 small mt-3 mb-0">Just need a different time? <a href="' . e($rescheduleUrl) . '" class="fw-semibold">Reschedule instead</a> and keep your booking.</div>' : '')
        . '</div><div class="modal-footer border-0 px-4 pb-4"><button type="button" class="btn btn-light btn-pill" data-bs-dismiss="modal">Go back</button>'
        . '<button type="submit" class="btn btn-danger btn-pill px-4">Cancel appointment</button></div></form></div></div>';
}

// External APIs (Google Sign-In, TheDogAPI / TheCatAPI, EmailJS) and the shared clinic actions
require __DIR__ . '/services.php';
require __DIR__ . '/clinic.php';
