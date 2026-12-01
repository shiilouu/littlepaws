<?php
// Loaded at the top of every page
declare(strict_types=1);

require __DIR__ . '/config.php';
date_default_timezone_set(APP_TIMEZONE);
session_start();

// Fixed clinic time slots (one appointment per vet per slot)
const SLOTS = ['09:00', '10:00', '11:00', '13:00', '14:00', '15:00', '16:00'];
const APPT_TYPES = ['checkup', 'vaccination', 'consultation', 'surgery'];
const NEAR_EXPIRY_DAYS = 30;   // items expiring within 30 days are shown in red

// ---------- Database ----------

try {
    $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec("SET time_zone = '" . date('P') . "'");
} catch (PDOException $e) {
    exit('Cannot connect to the database. Check includes/config.php and make sure MySQL is running.');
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
        return '<span class="' . $class . '"><img src="' . e(base_url($p['photo'])) . '" alt=""></span>';
    }
    return '<span class="' . $class . '">' . e(strtoupper(substr($p['name'], 0, 1))) . '</span>';
}

/** Free slots of a vet on a date. Booked slots and past times today are left out (FR-06). */
function free_slots(int $vetId, string $date, int $ignoreAppointment = 0): array
{
    if ($date < today()) {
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
    move_uploaded_file($file['tmp_name'], __DIR__ . '/../uploads/pets/' . $name);
    return 'uploads/pets/' . $name;
}
