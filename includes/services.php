<?php
// The three external APIs from SRS 7.2. Only the back end calls them, with keys from .env.
//   1. Google Sign-In (Google Identity Services): checks the ID token from the "Sign in with Google" button
//   2. TheDogAPI / TheCatAPI: breed lists and sample photos for the Add Pet form
//   3. EmailJS: appointment emails and the Send Reminder buttons

const BREED_CACHE_DAYS = 7;              // breed lists are refreshed every 7 days (SRS 7.2, API 2)
const EMAIL_MAX_TRIES = 3;               // failed emails are retried up to 3 times (SRS 7.2, API 3)
const LOCAL_BREEDS = ['dog' => ['Aspin'], 'cat' => ['Puspin']];   // local breeds the APIs do not list

// ---------- HTTP ----------

/**
 * Calls an outside API. Returns [status code, body, error]. Status 0 means no answer
 * (no internet, timeout or SSL problem).
 */
function http_call(string $method, string $url, array $headers = [], ?array $json = null, int $timeout = 10): array
{
    $ch = curl_init($url);
    $opts = [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_HTTPHEADER => $headers,
    ];
    if ($json !== null) {
        $opts[CURLOPT_POSTFIELDS] = json_encode($json);
        $opts[CURLOPT_HTTPHEADER][] = 'Content-Type: application/json';
    }
    curl_setopt_array($ch, $opts);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error = $body === false ? curl_error($ch) : '';
    curl_close($ch);
    return [$status, $body === false ? '' : (string) $body, $error];
}

// ---------- 1. Google Sign-In ----------

function google_client_id(): string
{
    return env('GOOGLE_CLIENT_ID');
}

/**
 * Checks a Google ID token with Google and returns the account: sub (Google ID), email, name.
 * The token is never trusted from the browser alone (SRS 7.2, API 1).
 */
function google_verify(string $idToken): array
{
    $clientId = google_client_id();
    if ($clientId === '') {
        throw new ClinicError('Google sign-in is not set up yet. Add GOOGLE_CLIENT_ID to the .env file.', 503);
    }
    if ($idToken === '') {
        throw new ClinicError('The Google sign-in token is missing.', 400);
    }
    $url = env('GOOGLE_TOKENINFO_URL', 'https://oauth2.googleapis.com/tokeninfo') . '?id_token=' . urlencode($idToken);
    [$status, $body, $error] = http_call('GET', $url, [], null, 10);
    if ($status === 0 || $status >= 500) {
        error_log('Google Sign-In unavailable: ' . ($error ?: "HTTP $status"));
        throw new ClinicError('Google sign-in is unavailable right now. Please log in with your email and password.', 503);
    }
    $info = json_decode($body, true);
    $issuers = ['accounts.google.com', 'https://accounts.google.com'];
    if ($status !== 200 || !is_array($info)
        || ($info['aud'] ?? '') !== $clientId
        || !in_array($info['iss'] ?? '', $issuers, true)
        || (int) ($info['exp'] ?? 0) < time()
        || !in_array($info['email_verified'] ?? '', ['true', true], true)
        || empty($info['sub']) || empty($info['email'])) {
        throw new ClinicError('Google could not confirm this sign-in. Please try again.', 401);
    }
    return [
        'google_id' => (string) $info['sub'],
        'email' => strtolower((string) $info['email']),
        'name' => trim((string) ($info['name'] ?? '')) ?: strstr((string) $info['email'], '@', true),
    ];
}

/**
 * Finds or creates the Little Paws account for a Google sign-in (FR-01, FR-02).
 * A new account is a pet owner with a random password, so it can only log in with Google
 * until the owner sets a password.
 */
function google_account(array $g): array
{
    $user = row('SELECT * FROM users WHERE google_id = ?', [$g['google_id']])
         ?? row('SELECT * FROM users WHERE email = ?', [$g['email']]);
    if ($user) {
        if ($user['google_id'] === null) {
            q('UPDATE users SET google_id = ? WHERE user_id = ?', [$g['google_id'], $user['user_id']]);
        }
        return ['user' => $user, 'created' => false];
    }
    q("INSERT INTO users (full_name, email, password, google_id, role) VALUES (?, ?, ?, ?, 'owner')",
      [mb_substr($g['name'], 0, 100), $g['email'], password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), $g['google_id']]);
    global $pdo;
    return ['user' => row('SELECT * FROM users WHERE user_id = ?', [(int) $pdo->lastInsertId()]), 'created' => true];
}

// ---------- 2. TheDogAPI / TheCatAPI ----------

function breed_api(string $species): array
{
    return $species === 'dog'
        ? [env('THEDOGAPI_URL', 'https://api.thedogapi.com/v1'), env('THEDOGAPI_KEY')]
        : [env('THECATAPI_URL', 'https://api.thecatapi.com/v1'), env('THECATAPI_KEY')];
}

/**
 * Breed list for dogs or cats (FR-04). Uses the saved list in breed_cache when it is less than
 * 7 days old; otherwise asks the API and saves the answer. If the API fails, the saved list is used.
 * Returns ['source' => 'api' | 'cache', 'breeds' => [...]].
 */
function breeds_for(string $species): array
{
    if (!in_array($species, ['dog', 'cat'], true)) {
        throw new ClinicError('Breeds are only available for dogs and cats.', 400);
    }
    $fresh = row('SELECT COUNT(*) AS n FROM breed_cache WHERE species = ? AND api_breed_id IS NOT NULL AND fetched_at >= ?',
                 [$species, date('Y-m-d H:i:s', strtotime('-' . BREED_CACHE_DAYS . ' days'))]);
    $source = 'cache';
    if ((int) $fresh['n'] === 0) {
        [$base, $key] = breed_api($species);
        [$status, $body] = http_call('GET', $base . '/breeds', $key !== '' ? ['x-api-key: ' . $key] : [], null, 10);
        $list = $status === 200 ? json_decode($body, true) : null;
        if (is_array($list) && $list) {
            global $pdo;
            $pdo->beginTransaction();
            q('DELETE FROM breed_cache WHERE species = ?', [$species]);
            foreach ($list as $b) {
                if (empty($b['name'])) {
                    continue;
                }
                q('INSERT IGNORE INTO breed_cache (species, api_breed_id, name, temperament, life_span, image_url) VALUES (?, ?, ?, ?, ?, ?)', [
                    $species, (string) ($b['id'] ?? ''), mb_substr((string) $b['name'], 0, 100),
                    isset($b['temperament']) ? mb_substr((string) $b['temperament'], 0, 255) : null,
                    isset($b['life_span']) ? mb_substr((string) $b['life_span'], 0, 50) : null,
                    isset($b['image']['url']) ? mb_substr((string) $b['image']['url'], 0, 255) : null,
                ]);
            }
            $pdo->commit();
            $source = 'api';
        } else {
            error_log("Breed API for $species failed (HTTP $status). Using breed_cache.");
        }
    }
    $breeds = rows('SELECT breed_cache_id AS breed_id, name, temperament, life_span, image_url FROM breed_cache WHERE species = ? ORDER BY name', [$species]);
    // Aspin and Puspin are not in the APIs, so they are always listed first for Filipino pet owners
    $breeds = array_values(array_filter($breeds, fn ($b) => !in_array($b['name'], LOCAL_BREEDS[$species], true)));
    foreach (array_reverse(LOCAL_BREEDS[$species]) as $local) {
        array_unshift($breeds, ['breed_id' => null, 'name' => $local, 'temperament' => null, 'life_span' => null, 'image_url' => null]);
    }
    return ['source' => $source, 'breeds' => $breeds];
}

/** Sample photo of one breed. Asked from the API once, then saved in breed_cache. */
function breed_photo(int $breedId): ?string
{
    $b = row('SELECT * FROM breed_cache WHERE breed_cache_id = ?', [$breedId]);
    if (!$b) {
        throw new ClinicError('Breed not found.', 404);
    }
    if ($b['image_url'] || !$b['api_breed_id']) {
        return $b['image_url'];
    }
    [$base, $key] = breed_api($b['species']);
    [$status, $body] = http_call('GET', $base . '/images/search?limit=1&breed_ids=' . urlencode($b['api_breed_id']), $key !== '' ? ['x-api-key: ' . $key] : [], null, 10);
    $found = $status === 200 ? json_decode($body, true) : null;
    $url = $found[0]['url'] ?? null;
    if ($url) {
        q('UPDATE breed_cache SET image_url = ? WHERE breed_cache_id = ?', [mb_substr($url, 0, 255), $breedId]);
    }
    return $url;
}

/** True for sample photo links from TheDogAPI or TheCatAPI, which may be saved as a pet photo. */
function is_breed_photo_url(string $url): bool
{
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    return str_starts_with($url, 'https://') && preg_match('/(^|\.)the(dog|cat)api\.com$/', $host) === 1;
}

// ---------- 3. EmailJS ----------

function emailjs_ready(): bool
{
    foreach (['EMAILJS_SERVICE_ID', 'EMAILJS_TEMPLATE_APPOINTMENT', 'EMAILJS_TEMPLATE_REMINDER', 'EMAILJS_PUBLIC_KEY', 'EMAILJS_PRIVATE_KEY'] as $key) {
        if (env($key) === '') {
            return false;
        }
    }
    return true;
}

/** Result of the last email that was queued: 'sent', 'pending', 'failed' or '' (none). */
function last_email_status(?string $set = null): string
{
    static $last = '';
    if ($set !== null) {
        $last = $set;
    }
    return $last;
}

/**
 * Sends one email from email_logs through EmailJS and saves the result.
 * If EmailJS fails or takes more than 10 seconds, the email stays "pending" for a retry;
 * after 3 failed tries it is marked "failed". Returns the new status.
 */
function deliver_email(int $emailId): string
{
    static $lastCall = 0.0;
    $log = row('SELECT * FROM email_logs WHERE email_id = ?', [$emailId]);
    if (!$log || $log['status'] !== 'pending') {
        return $log['status'] ?? '';
    }
    if (!emailjs_ready()) {
        q('UPDATE email_logs SET last_error = ? WHERE email_id = ?', ['EmailJS keys are not set in the .env file yet.', $emailId]);
        return 'pending';
    }
    // EmailJS allows 1 request per second, so batches wait between emails
    $wait = 1.05 - (microtime(true) - $lastCall);
    if ($wait > 0) {
        usleep((int) ($wait * 1000000));
    }
    $template = in_array($log['kind'], ['appointment_reminder', 'vaccine_reminder'], true) ? env('EMAILJS_TEMPLATE_REMINDER') : env('EMAILJS_TEMPLATE_APPOINTMENT');
    [$status, $body, $error] = http_call('POST', env('EMAILJS_URL', 'https://api.emailjs.com/api/v1.0/email/send'), [], [
        'service_id' => env('EMAILJS_SERVICE_ID'),
        'template_id' => $template,
        'user_id' => env('EMAILJS_PUBLIC_KEY'),
        'accessToken' => env('EMAILJS_PRIVATE_KEY'),
        'template_params' => json_decode($log['params'], true),
    ], 10);
    $lastCall = microtime(true);

    if ($status === 200) {
        q("UPDATE email_logs SET status = 'sent', attempts = attempts + 1, last_error = NULL, sent_at = NOW() WHERE email_id = ?", [$emailId]);
        return 'sent';
    }
    $tries = (int) $log['attempts'] + 1;
    $new = $tries >= EMAIL_MAX_TRIES ? 'failed' : 'pending';
    $message = $status === 0 ? 'No answer from EmailJS: ' . ($error ?: 'timeout') : "EmailJS answered $status: " . trim(strip_tags($body));
    q('UPDATE email_logs SET status = ?, attempts = ?, last_error = ? WHERE email_id = ?', [$new, $tries, mb_substr($message, 0, 255), $emailId]);
    return $new;
}

/** Saves an email in email_logs and tries to send it right away. Returns its status. */
function queue_email(string $kind, array $to, ?string $cc, string $subject, string $message, array $values, ?int $appointmentId = null, ?int $vaccinationId = null): string
{
    $params = array_merge([
        'to_email' => $to['email'],
        'to_name' => $to['name'],
        'cc_email' => $cc ?? '',
        'subject' => $subject,
        'message' => $message,
        'clinic_name' => 'Little Paws Veterinary Clinic',
        'app_url' => env('APP_URL', 'http://localhost/littlepaws'),
    ], $values);
    q('INSERT INTO email_logs (kind, appointment_id, vaccination_id, to_email, to_name, cc_email, subject, params) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
      [$kind, $appointmentId, $vaccinationId, $to['email'], mb_substr($to['name'], 0, 100), $cc, mb_substr($subject, 0, 200), json_encode($params, JSON_UNESCAPED_UNICODE)]);
    global $pdo;
    $status = deliver_email((int) $pdo->lastInsertId());
    last_email_status($status);
    return $status;
}

/** Appointment with the pet, owner and vet details needed for an email. */
function appointment_for_email(int $id): ?array
{
    return row(
        'SELECT a.*, p.name AS pet_name, u.full_name AS owner_name, u.email AS owner_email, v.full_name AS vet_name, v.email AS vet_email
           FROM appointments a JOIN pets p ON p.pet_id = a.pet_id JOIN users u ON u.user_id = p.owner_id JOIN vets v ON v.vet_id = a.vet_id
          WHERE a.appointment_id = ?',
        [$id]
    );
}

/**
 * Emails the owner about an appointment, with the vet in CC (FR-14).
 * $kind: booked, confirmed, cancelled, rescheduled or appointment_reminder.
 */
function notify_appointment(int $id, string $kind): string
{
    $a = appointment_for_email($id);
    if (!$a) {
        return '';
    }
    $pet = $a['pet_name'];
    $type = $a['appt_type'];
    $date = fmt_date($a['appt_date'], true);
    $time = fmt_time($a['slot_time']);
    $vet = $a['vet_name'];
    $when = "$date at $time";

    switch ($kind) {
        case 'booked':
            $subject = "Booking received: $pet on " . fmt_short($a['appt_date']);
            $message = "We received your $type booking for $pet with $vet on $when. It is Pending until the clinic confirms it. We will email you again once it is confirmed.";
            break;
        case 'confirmed':
            $subject = "Appointment confirmed: $pet on " . fmt_short($a['appt_date']);
            $message = "Your $type appointment for $pet with $vet on $when is confirmed. Please arrive a few minutes early.";
            break;
        case 'rescheduled':
            $subject = "Appointment moved: $pet to " . fmt_short($a['appt_date']);
            $message = "Your $type appointment for $pet is now on $when with $vet. It is Pending until the clinic confirms the new time.";
            break;
        case 'cancelled':
            $subject = "Appointment cancelled: $pet on " . fmt_short($a['appt_date']);
            $why = $a['cancel_reason'] ? " Reason: {$a['cancel_reason']}." : '';
            $message = $a['cancelled_by'] === 'admin'
                ? "The clinic cancelled $pet's $type appointment with $vet on $when.$why We are sorry for the trouble. You can book a new date anytime on Little Paws."
                : "Your $type appointment for $pet with $vet on $when was cancelled.$why You can book again anytime on Little Paws.";
            break;
        case 'appointment_reminder':
            $subject = "Reminder: $pet's visit tomorrow at $time";
            $message = "This is a reminder of $pet's $type appointment with $vet tomorrow, $when. Please arrive a few minutes early. If you can no longer come, please cancel or reschedule on Little Paws so another pet can take the slot.";
            break;
        default:
            return '';
    }
    return queue_email($kind, ['email' => $a['owner_email'], 'name' => $a['owner_name']], $a['vet_email'], $subject, $message, [
        'owner_name' => $a['owner_name'], 'pet_name' => $pet, 'appt_type' => ucfirst($type), 'vet' => $vet,
        'date' => $date, 'time' => $time, 'status' => $a['status'], 'vaccine_name' => '', 'due_date' => '',
    ], $id);
}

/** Short note for the admin after an action that sent an email. */
function email_note(): string
{
    return match (last_email_status()) {
        'sent' => ' Email sent to the owner.',
        'pending', 'failed' => ' Email pending: it will be retried from Reminders.',
        default => '',
    };
}

// ---------- Send Reminder buttons (FR-15, FR-16) ----------

/** Tomorrow's Confirmed appointments, with whether a reminder was already sent. */
function reminder_appointments(): array
{
    return rows(
        "SELECT a.*, p.name AS pet_name, u.full_name AS owner_name, u.email AS owner_email, v.full_name AS vet_name,
                (SELECT l.status FROM email_logs l WHERE l.appointment_id = a.appointment_id AND l.kind = 'appointment_reminder'
                  ORDER BY l.email_id DESC LIMIT 1) AS reminder_status
           FROM appointments a JOIN pets p ON p.pet_id = a.pet_id JOIN users u ON u.user_id = p.owner_id JOIN vets v ON v.vet_id = a.vet_id
          WHERE a.appt_date = ? AND a.status = 'Confirmed' ORDER BY a.slot_time",
        [date('Y-m-d', strtotime('+1 day'))]
    );
}

/** Vaccines due in the next 7 days, with whether a reminder was sent in the last 7 days. */
function reminder_vaccines(): array
{
    return rows(
        "SELECT v.*, p.name AS pet_name, u.full_name AS owner_name, u.email AS owner_email,
                (SELECT l.status FROM email_logs l WHERE l.vaccination_id = v.vaccination_id AND l.kind = 'vaccine_reminder'
                    AND l.created_at >= ? ORDER BY l.email_id DESC LIMIT 1) AS reminder_status
           FROM vaccinations v JOIN pets p ON p.pet_id = v.pet_id JOIN users u ON u.user_id = p.owner_id
          WHERE v.next_due_date BETWEEN ? AND ? ORDER BY v.next_due_date",
        [date('Y-m-d H:i:s', strtotime('-7 days')), today(), date('Y-m-d', strtotime('+7 days'))]
    );
}

/** Emails tomorrow's Confirmed appointments (FR-15). Ones already reminded are skipped. */
function send_appointment_reminders(): array
{
    $count = ['sent' => 0, 'pending' => 0, 'skipped' => 0];
    foreach (reminder_appointments() as $a) {
        if ($a['reminder_status'] !== null && $a['reminder_status'] !== 'failed') {
            $count['skipped']++;
            continue;
        }
        $status = notify_appointment((int) $a['appointment_id'], 'appointment_reminder');
        $count[$status === 'sent' ? 'sent' : 'pending']++;
    }
    return $count;
}

/** Emails owners about vaccines due in the next 7 days (FR-16). Ones already reminded are skipped. */
function send_vaccine_reminders(): array
{
    $count = ['sent' => 0, 'pending' => 0, 'skipped' => 0];
    foreach (reminder_vaccines() as $v) {
        if ($v['reminder_status'] !== null && $v['reminder_status'] !== 'failed') {
            $count['skipped']++;
            continue;
        }
        $due = fmt_date($v['next_due_date'], true);
        $status = queue_email('vaccine_reminder', ['email' => $v['owner_email'], 'name' => $v['owner_name']], null,
            "Reminder: {$v['pet_name']}'s {$v['vaccine_name']} is due on " . fmt_short($v['next_due_date']),
            "{$v['pet_name']}'s {$v['vaccine_name']} is due on $due. Please book a vaccination appointment on Little Paws so we can keep {$v['pet_name']} protected.",
            ['owner_name' => $v['owner_name'], 'pet_name' => $v['pet_name'], 'appt_type' => 'Vaccination', 'vet' => '', 'date' => $due, 'time' => '',
             'status' => '', 'vaccine_name' => $v['vaccine_name'], 'due_date' => $due],
            null, (int) $v['vaccination_id']);
        $count[$status === 'sent' ? 'sent' : 'pending']++;
    }
    return $count;
}

/** Tries the pending emails again (up to 3 tries each). */
function retry_pending_emails(): array
{
    $count = ['sent' => 0, 'pending' => 0, 'failed' => 0];
    foreach (rows("SELECT email_id FROM email_logs WHERE status = 'pending' ORDER BY email_id LIMIT 30") as $log) {
        $count[deliver_email((int) $log['email_id'])]++;
    }
    return $count;
}

/** "2 sent, 1 pending, 3 already reminded" */
function count_note(array $count): string
{
    $labels = ['sent' => 'sent', 'pending' => 'pending', 'failed' => 'failed', 'skipped' => 'already reminded'];
    $parts = [];
    foreach ($count as $key => $n) {
        if ($n) {
            $parts[] = "$n " . $labels[$key];
        }
    }
    return $parts ? implode(', ', $parts) : 'nothing to send';
}
