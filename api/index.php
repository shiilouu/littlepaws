<?php
// Little Paws REST API (SRS 7.3). Every /api/v1/... request comes here (see api/.htaccess).
// All paths start with /api/v1, use plural nouns and return JSON.
//
// Logging in: POST /api/v1/auth/login returns a token. Send it on every other request as
//   Authorization: Bearer <token>
// The web pages can also call the API with their normal login session.

declare(strict_types=1);

define('LP_API', true);
$root = '../';
require __DIR__ . '/../includes/init.php';

const TOKEN_DAYS = 7;

set_exception_handler(function (Throwable $e) {
    if ($e instanceof ClinicError) {
        fail($e->getCode() ?: 400, $e->getMessage());
    }
    error_log('Little Paws API error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    fail(500, 'Something went wrong on the server. Please try again.');
});

// ---------- JSON helpers ----------

function json_out(mixed $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}

/** One error format for every endpoint: {"error": {"status": 409, "message": "..."}} */
function fail(int $status, string $message, array $details = []): never
{
    $error = ['status' => $status, 'message' => $message];
    if ($details) {
        $error['details'] = $details;
    }
    json_out(['error' => $error], $status);
}

/** Request body as an array: JSON, form fields or multipart (for photos). */
function body(): array
{
    static $data = null;
    if ($data !== null) {
        return $data;
    }
    if (str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
        $raw = (string) file_get_contents('php://input');
        $data = $raw === '' ? [] : json_decode($raw, true);
        if (!is_array($data)) {
            fail(400, 'The request body is not valid JSON.');
        }
    } else {
        $data = $_POST;
    }
    return $data;
}

/** A text field from the body, trimmed. */
function field(string $key, int $max = 255): string
{
    $value = trim((string) (body()[$key] ?? ''));
    if (mb_strlen($value) > $max) {
        fail(400, "The field $key is too long (max $max characters).");
    }
    return $value;
}

function require_fields(array $fields): void
{
    $missing = array_values(array_filter($fields, fn ($f) => trim((string) (body()[$f] ?? '')) === ''));
    if ($missing) {
        fail(400, 'Please fill in all required fields.', ['missing' => $missing]);
    }
}

// ---------- Login ----------

/** Creates a login token for the API. Only its hash is saved in api_tokens. */
function issue_token(array $user): array
{
    $token = bin2hex(random_bytes(32));
    $expires = date('Y-m-d H:i:s', strtotime('+' . TOKEN_DAYS . ' days'));
    q('INSERT INTO api_tokens (user_id, token_hash, expires_at) VALUES (?, ?, ?)', [$user['user_id'], hash('sha256', $token), $expires]);
    return ['token' => $token, 'token_type' => 'Bearer', 'expires_at' => $expires, 'user' => user_out($user)];
}

function user_out(array $u): array
{
    return ['user_id' => (int) $u['user_id'], 'full_name' => $u['full_name'], 'email' => $u['email'], 'role' => $u['role']];
}

/** The logged-in user from the Bearer token, or from the web session. Null when not logged in. */
function api_user(): ?array
{
    static $user = false;
    if ($user !== false) {
        return $user;
    }
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($header === '' && function_exists('getallheaders')) {
        $header = array_change_key_case(getallheaders())['authorization'] ?? '';
    }
    if (preg_match('/^Bearer\s+([a-f0-9]{64})$/i', trim($header), $m)) {
        $found = row('SELECT u.* FROM api_tokens t JOIN users u ON u.user_id = t.user_id WHERE t.token_hash = ? AND t.expires_at > NOW()', [hash('sha256', strtolower($m[1]))]);
        return $user = $found ? user_out($found) : null;
    }
    $session = current_user();
    if ($session) {
        // Web pages send the CSRF token with any change, so other sites cannot use the session
        $method = $_SERVER['REQUEST_METHOD'];
        if ($method !== 'GET' && !hash_equals($_SESSION['csrf'] ?? '', $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
            fail(403, 'Missing or wrong X-CSRF-Token header.');
        }
        return $user = $session;
    }
    return $user = null;
}

/** Stops with 401 when not logged in, or 403 when the role is not allowed. */
function need(string ...$roles): array
{
    $user = api_user();
    if (!$user) {
        fail(401, 'Please log in first. Send "Authorization: Bearer <token>" from POST /api/v1/auth/login.');
    }
    if ($roles && !in_array($user['role'], $roles, true)) {
        fail(403, 'You are not allowed to do this.');
    }
    return $user;
}

/** A pet the user may see: owners only their own pets, admin any pet. */
function pet_for(array $user, int $petId): array
{
    $pet = row('SELECT * FROM pets WHERE pet_id = ?', [$petId]);
    if (!$pet || ($user['role'] === 'owner' && (int) $pet['owner_id'] !== $user['user_id'])) {
        fail(404, 'Pet not found.');
    }
    return $pet;
}

// ---------- Router ----------

$routes = [];

/** Registers an endpoint. {id} matches a number and is passed to the handler. */
function route(string $method, string $path, callable $handler): void
{
    global $routes;
    $routes[] = [$method, '#^' . str_replace('\{id\}', '(\d+)', preg_quote($path, '#')) . '$#', $handler];
}

require __DIR__ . '/routes/auth.php';
require __DIR__ . '/routes/pets.php';
require __DIR__ . '/routes/vets.php';
require __DIR__ . '/routes/appointments.php';
require __DIR__ . '/routes/records.php';
require __DIR__ . '/routes/inventory.php';
require __DIR__ . '/routes/admin.php';

// Works with /api/v1/pets and, without mod_rewrite, /api/index.php/v1/pets
$uri = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (!preg_match('#/v1(/.*)?$#', $uri, $m)) {
    fail(404, 'Unknown endpoint. All paths start with /api/v1.');
}
$path = rtrim($m[1] ?? '', '/') ?: '/';

// Forms with a photo are sent as POST with _method=PUT, because PHP only reads files on POST
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'POST' && in_array(strtoupper((string) ($_POST['_method'] ?? '')), ['PUT', 'PATCH', 'DELETE'], true)) {
    $method = strtoupper($_POST['_method']);
}

$pathMatched = false;
foreach ($routes as [$routeMethod, $pattern, $handler]) {
    if (preg_match($pattern, $path, $args)) {
        $pathMatched = true;
        if ($routeMethod === $method) {
            array_shift($args);
            $handler(...array_map('intval', $args));
            exit;
        }
    }
}
fail($pathMatched ? 405 : 404, $pathMatched ? 'This method is not allowed on this endpoint.' : 'Unknown endpoint.');
