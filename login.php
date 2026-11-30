<?php
require 'lib/bootstrap.php';
require 'partials/form.php';

if (current_user()) {
    redirect('index.php');
}

$email = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $email    = post('email');
    $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';

    // защита от подбора пароля: после 5 ошибок пауза 1 минута
    $fails = $_SESSION['login_fails'] ?? ['count' => 0, 'time' => 0];
    if ($fails['count'] >= 5 && time() - $fails['time'] < 60) {
        $error = 'Too many attempts. Wait a minute and try again.';
    } elseif ($email === '' || $password === '') {
        $error = 'Enter your email and password.';
    } else {
        $user = db_one(
            'SELECT u.id, u.password_hash, r.name AS role FROM users u JOIN roles r ON r.id = u.role_id WHERE u.email = ?',
            [$email]
        );
        if (!$user || !password_verify($password, $user['password_hash'])) {
            // одно и то же сообщение, чтобы нельзя было узнать, существует ли email
            $error = 'Invalid email or password.';
            $_SESSION['login_fails'] = ['count' => $fails['count'] + 1, 'time' => time()];
        } else {
            unset($_SESSION['login_fails']);
            login_user($user['id']);
            redirect('index.php'); // после входа все попадают на главную; админ открывает панель из меню
        }
    }
}

$title = 'Log in';
require 'partials/header.php';
?>
  <main class="form-page">
    <form class="form-box" action="login.php" method="post" data-validate>
      <?= csrf_field() ?>
      <h1>Log in</h1>
      <?php if (get('registered')): ?>
      <p class="form-ok" role="status">Account created. You can log in now.</p>
      <?php endif; ?>
      <?php form_error($error); ?>
      <?php field('email', 'Email *', $email, [], 'required autocomplete="email" placeholder="you@email.com"', 'email'); ?>
      <?php field('password', 'Password *', '', [], 'required autocomplete="current-password"', 'password'); ?>
      <button class="btn">Log in</button>
      <p class="bottom">No account? <a href="register.php">Sign up</a></p>
    </form>
  </main>
<?php require 'partials/footer.php'; ?>
