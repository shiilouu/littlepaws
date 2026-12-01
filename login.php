<?php
// Log in and create account (FR-01, FR-02). The role decides which screens open.
$root = '';
require __DIR__ . '/includes/init.php';

if (current_user()) {
    redirect(home_url(current_user()));
}

$tab = ($_GET['tab'] ?? '') === 'register' ? 'register' : 'login';
$error = '';

if (is_post()) {
    check_csrf();
    $tab = post('action') === 'register' ? 'register' : 'login';

    if ($tab === 'login') {
        $user = row('SELECT * FROM users WHERE email = ?', [strtolower(post('email'))]);
        if ($user && password_verify($_POST['password'] ?? '', $user['password'])) {
            session_regenerate_id(true);
            $_SESSION['user'] = ['user_id' => (int) $user['user_id'], 'full_name' => $user['full_name'], 'email' => $user['email'], 'role' => $user['role']];
            redirect(home_url($_SESSION['user']));
        }
        $error = 'Wrong email or password.';
    } else {
        $name = post('full_name');
        $email = strtolower(post('email'));
        $password = $_POST['password'] ?? '';
        if ($name === '' || $email === '' || $password === '') {
            $error = 'Please fill in your name, email and password.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } elseif (strlen($password) < 8) {
            $error = 'Password must be at least 8 characters.';
        } elseif (empty($_POST['consent'])) {
            $error = 'Please agree to the data privacy notice to create an account.';
        } elseif (row('SELECT user_id FROM users WHERE email = ?', [$email])) {
            $error = 'This email is already registered. Please log in instead.';
        } else {
            q("INSERT INTO users (full_name, email, password, role) VALUES (?, ?, ?, 'owner')", [$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
            session_regenerate_id(true);
            $_SESSION['user'] = ['user_id' => (int) $pdo->lastInsertId(), 'full_name' => $name, 'email' => $email, 'role' => 'owner'];
            flash('Welcome to Little Paws! Add your first pet to start booking.');
            redirect('owner/pets.php');
        }
    }
}

$title = 'Log in · Little Paws';
require __DIR__ . '/includes/header.php';
?>
<div class="lp-auth">
  <div class="lp-auth-art">
    <img class="lp-auth-photo" src="assets/img/hero-corgi.png" alt="Corgi licking its nose">
    <a href="index.php" aria-label="Back to Little Paws home"><img src="assets/img/logo-white.png" alt="Little Paws" class="lp-logo"></a>
    <div>
      <h2 class="fw-semibold" style="font-size:2rem">Book, track and remember every visit.</h2>
      <p class="m-0" style="color:#dbe7fb">One account for all your pets at Little Paws.</p>
    </div>
  </div>
  <div class="lp-auth-form">
    <div class="w-100" style="max-width:420px">
      <h1 class="lp-page-title"><?= $tab === 'register' ? 'Create your account' : 'Welcome back' ?></h1>
      <p class="text-secondary mb-4"><?= $tab === 'register' ? 'Sign up to book visits and keep your pets\' records in one place.' : 'Log in to book and manage your pet\'s appointments.' ?></p>
      <div class="lp-segment mb-4">
        <a href="login.php" class="btn flex-fill rounded-pill <?= $tab === 'login' ? 'bg-white fw-semibold shadow-sm' : 'text-secondary' ?>">Log in</a>
        <a href="login.php?tab=register" class="btn flex-fill rounded-pill <?= $tab === 'register' ? 'bg-white fw-semibold shadow-sm' : 'text-secondary' ?>">Create account</a>
      </div>
      <?php if ($error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>

      <?php if ($tab === 'login'): ?>
      <form method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="login">
        <div class="mb-3"><label class="form-label" for="email">Email</label><input class="form-control" type="email" id="email" name="email" value="<?= e(post('email')) ?>" autocomplete="email" placeholder="you@email.com" required></div>
        <div class="mb-3"><label class="form-label" for="password">Password</label><input class="form-control" type="password" id="password" name="password" autocomplete="current-password" placeholder="Your password" required></div>
        <button type="submit" class="btn btn-primary btn-pill w-100 py-3">Log in</button>
        <p class="small text-secondary text-center mt-3 mb-0">Clinic staff use the same form. Admin accounts open the clinic side.</p>
      </form>
      <?php else: ?>
      <form method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="register">
        <div class="mb-3"><label class="form-label" for="full_name">Full name</label><input class="form-control" id="full_name" name="full_name" value="<?= e(post('full_name')) ?>" maxlength="100" autocomplete="name" placeholder="Juan Dela Cruz" required></div>
        <div class="mb-3"><label class="form-label" for="email">Email</label><input class="form-control" type="email" id="email" name="email" value="<?= e(post('email')) ?>" maxlength="150" autocomplete="email" placeholder="you@email.com" required></div>
        <div class="mb-3"><label class="form-label" for="password">Password</label><input class="form-control" type="password" id="password" name="password" minlength="8" autocomplete="new-password" placeholder="At least 8 characters" required></div>
        <div class="form-check mb-3">
          <input class="form-check-input" type="checkbox" id="consent" name="consent" value="1" required>
          <label class="form-check-label small text-secondary" for="consent">I agree that Little Paws may store my details and my pets' medical records for clinic use, in line with the Data Privacy Act of 2012 (RA 10173).</label>
        </div>
        <button type="submit" class="btn btn-primary btn-pill w-100 py-3">Create account</button>
      </form>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
