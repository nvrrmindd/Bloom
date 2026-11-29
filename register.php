<?php
require 'lib/bootstrap.php';
require 'partials/form.php';

if (current_user()) {
    redirect('index.php');
}

$v = ['first' => '', 'last' => '', 'email' => '', 'phone' => '', 'dob' => ''];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    foreach (array_keys($v) as $key) {
        $v[$key] = post($key);
    }
    $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
    $confirm  = isset($_POST['confirm']) && is_string($_POST['confirm']) ? $_POST['confirm'] : '';
    $errors = validate_user($v) + validate_password($password, $confirm);

    if (!$errors) {
        try {
            query(
                'INSERT INTO users (role_id, first_name, last_name, email, phone, dob, password_hash)
                 VALUES (2, ?, ?, ?, ?, ?, ?)',
                [$v['first'], $v['last'], $v['email'], $v['phone'], $v['dob'] ?: null, password_hash($password, PASSWORD_DEFAULT)]
            );
            redirect('login.php?registered=1');
        } catch (mysqli_sql_exception $e) {
            if ($e->getCode() !== 1062) { // 1062 — такой email уже есть
                throw $e;
            }
            $errors['email'] = 'A user with this email already exists.';
        }
    }
}

$title = 'Sign up';
require 'partials/header.php';
?>
  <main class="form-page">
    <form class="form-box" action="register.php" method="post" data-validate>
      <?= csrf_field() ?>
      <h1>Create account</h1>
      <?php form_error($errors ? 'Please correct the highlighted fields.' : ''); ?>
      <div class="row">
        <?php field('first', 'First name *', $v['first'], $errors, 'required minlength="2" maxlength="50" autocomplete="given-name"'); ?>
        <?php field('last', 'Last name *', $v['last'], $errors, 'required minlength="2" maxlength="50" autocomplete="family-name"'); ?>
      </div>
      <?php field('email', 'Email *', $v['email'], $errors, 'required maxlength="100" autocomplete="email" data-check-email', 'email'); ?>
      <?php field('phone', 'Phone', $v['phone'], $errors, 'pattern="\+?[0-9 ]{10,16}" data-message="Invalid phone format." autocomplete="tel" placeholder="+7 777 123 45 67"', 'tel'); ?>
      <?php field('dob', 'Date of birth', $v['dob'], $errors, 'min="1900-01-01" max="' . date('Y-m-d', strtotime('-12 years')) . '"', 'date'); ?>
      <?php field('password', 'Password *', '', $errors, 'required minlength="6" maxlength="72" autocomplete="new-password"', 'password'); ?>
      <?php field('confirm', 'Confirm password *', '', $errors, 'required data-match="password" autocomplete="new-password"', 'password'); ?>
      <button class="btn">Sign up</button>
      <p class="bottom">Already have an account? <a href="login.php">Log in</a></p>
    </form>
  </main>
<?php require 'partials/footer.php'; ?>
