<?php
// Accounts and login (FR-01, FR-02)

// POST /api/v1/auth/register  {full_name, email, password, privacy_consent: true}
route('POST', '/auth/register', function () {
    require_fields(['full_name', 'email', 'password']);
    $email = strtolower(field('email', 150));
    $password = (string) body()['password'];
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        fail(400, 'Please enter a valid email address.');
    }
    if (strlen($password) < 8) {
        fail(400, 'Password must be at least 8 characters.');
    }
    if (empty(body()['privacy_consent'])) {
        fail(400, 'Please agree to the data privacy notice (privacy_consent: true).');
    }
    if (row('SELECT user_id FROM users WHERE email = ?', [$email])) {
        fail(409, 'This email is already registered. Please log in instead.');
    }
    q("INSERT INTO users (full_name, email, password, role) VALUES (?, ?, ?, 'owner')", [field('full_name', 100), $email, password_hash($password, PASSWORD_DEFAULT)]);
    global $pdo;
    json_out(issue_token(row('SELECT * FROM users WHERE user_id = ?', [(int) $pdo->lastInsertId()])), 201);
});

// POST /api/v1/auth/login  {email, password}  -> login token and role
route('POST', '/auth/login', function () {
    require_fields(['email', 'password']);
    $user = row('SELECT * FROM users WHERE email = ?', [strtolower(field('email', 150))]);
    if (!$user || !password_verify((string) body()['password'], $user['password'])) {
        fail(401, 'Wrong email or password.');
    }
    json_out(issue_token($user));
});

// POST /api/v1/auth/google  {id_token}  -> checks the Google ID token with Google, creates the account if new
route('POST', '/auth/google', function () {
    $token = field('id_token', 4096) ?: field('credential', 4096);
    $result = google_account(google_verify($token));
    json_out(issue_token($result['user']) + ['new_account' => $result['created']], $result['created'] ? 201 : 200);
});
