<?php
require 'lib/bootstrap.php';
require 'lib/booking.php';
require 'partials/form.php';

$me = require_login();
$uid = (int) $me['id'];

$v = ['first' => $me['first_name'], 'last' => $me['last_name'], 'email' => $me['email'], 'phone' => $me['phone'], 'dob' => (string) $me['dob']];
$errors = [];
$pwErrors = [];
$open = ''; // какую форму оставить раскрытой после ошибки

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = post('action');

    if ($action === 'profile') {
        foreach (array_keys($v) as $key) {
            $v[$key] = post($key);
        }
        $errors = validate_user($v, $uid);
        if (!$errors) {
            query(
                'UPDATE users SET first_name = ?, last_name = ?, email = ?, phone = ?, dob = ? WHERE id = ?',
                [$v['first'], $v['last'], $v['email'], $v['phone'], $v['dob'] ?: null, $uid]
            );
            flash('Profile saved.');
            redirect('profile.php');
        }
        $open = 'profile';
    } elseif ($action === 'password') {
        $current = isset($_POST['current']) && is_string($_POST['current']) ? $_POST['current'] : '';
        $new = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
        $confirm = isset($_POST['confirm']) && is_string($_POST['confirm']) ? $_POST['confirm'] : '';
        if (!password_verify($current, $me['password_hash'])) {
            $pwErrors['current'] = 'Current password is incorrect.';
        }
        $pwErrors += validate_password($new, $confirm);
        if (!$pwErrors && $new === $current) {
            $pwErrors['password'] = 'The new password must be different from the current one.';
        }
        if (!$pwErrors) {
            query('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $uid]);
            session_regenerate_id(true);
            flash('Password changed.');
            redirect('profile.php');
        }
        $open = 'password';
    } elseif ($action === 'cancel') {
        // запасной вариант без JavaScript (обычно отмена идёт через api/booking_status.php)
        $error = change_booking_status(to_id(post('id')), 'cancelled', $me);
        flash($error ?: 'Booking #' . to_id(post('id')) . ' cancelled.', $error ? 'error' : 'success');
        redirect('profile.php#bookings');
    } elseif ($action === 'review') {
        $error = add_review(to_id(post('id')), to_id(post('rating')), post('comment'), $me);
        flash($error ?: 'Thank you for your review!', $error ? 'error' : 'success');
        redirect('profile.php#bookings');
    } else {
        abort(400, 'Unknown action.');
    }
}

// история записей клиента; LEFT JOIN — отзыва может и не быть
$bookings = db_all(
    'SELECT b.id, b.booking_date, b.start_time, b.end_time, b.price, b.status, b.service_id,
            s.name AS service, m.name AS master, st.label, r.rating
       FROM bookings b
       JOIN services s ON s.id = b.service_id
       JOIN masters m ON m.id = b.master_id
       JOIN booking_statuses st ON st.code = b.status
       LEFT JOIN reviews r ON r.booking_id = b.id
      WHERE b.user_id = ?
      ORDER BY b.booking_date DESC, b.start_time DESC',
    [$uid]
);

// статистика клиента одним запросом (агрегаты с условием)
$stats = db_one(
    "SELECT COUNT(*) AS total,
            COALESCE(SUM(status = 'completed'), 0) AS visits,
            COALESCE(SUM(CASE WHEN status = 'completed' THEN price END), 0) AS spent,
            COALESCE(SUM(status IN ('pending', 'confirmed') AND booking_date >= CURDATE()), 0) AS upcoming
       FROM bookings WHERE user_id = ?",
    [$uid]
);
// любимый мастер: у кого больше всего выполненных визитов
$favorite = db_one(
    "SELECT m.name, COUNT(*) AS visits
       FROM bookings b JOIN masters m ON m.id = b.master_id
      WHERE b.user_id = ? AND b.status = 'completed'
      GROUP BY m.id, m.name
      ORDER BY visits DESC, MAX(b.booking_date) DESC
      LIMIT 1",
    [$uid]
);
$since = db_value('SELECT created_at FROM users WHERE id = ?', [$uid]);

$title = 'Profile';
$scripts = ['profile.js'];
require 'partials/header.php';
?>
  <main class="section">
    <div class="container profile">
      <aside class="profile-card">
        <div class="avatar avatar-letter" aria-hidden="true"><?= h(mb_strtoupper(mb_substr($me['first_name'], 0, 1))) ?></div>
        <h2><?= h(full_name($me)) ?></h2>
        <p><?= h($me['email']) ?></p>
<?php if ($me['phone'] !== ''): ?>
        <p><?= h($me['phone']) ?></p>
<?php endif; ?>
<?php if ($me['dob']): ?>
        <p>Date of birth: <?= h(show_date($me['dob'])) ?></p>
<?php endif; ?>
        <p>Client since <?= h(show_date($since)) ?></p>
        <dl class="profile-stats">
          <div><dt>Visits</dt><dd><?= (int) $stats['visits'] ?></dd></div>
          <div><dt>Upcoming</dt><dd><?= (int) $stats['upcoming'] ?></dd></div>
          <div><dt>Spent</dt><dd><?= h(money($stats['spent'])) ?></dd></div>
        </dl>
<?php if ($favorite): ?>
        <p>Favourite stylist: <b><?= h($favorite['name']) ?></b></p>
<?php endif; ?>
        <a href="booking.php" class="btn btn-small">New booking</a>
      </aside>

      <div class="profile-content">
        <h2 class="title" id="bookings">My bookings</h2>
<?php if ($bookings): ?>
        <div class="filters-form">
          <label class="visually-hidden" for="status-filter">Show bookings</label>
          <select id="status-filter">
            <option value="">All bookings (<?= count($bookings) ?>)</option>
            <option value="upcoming">Upcoming</option>
            <option value="completed">Completed</option>
            <option value="cancelled">Cancelled</option>
          </select>
        </div>
<?php endif; ?>
        <div class="table-wrap">
          <table data-sortable id="my-bookings">
            <thead>
              <tr><th scope="col">№</th><th scope="col">Service</th><th scope="col">Stylist</th><th scope="col">Date</th><th scope="col">Price</th><th scope="col">Status</th><th scope="col">Actions</th></tr>
            </thead>
            <tbody>
<?php foreach ($bookings as $b):
    $upcoming = can_cancel($b); ?>
              <tr data-status="<?= h($b['status']) ?>"<?= $upcoming ? ' data-upcoming' : '' ?>>
                <td data-value="<?= (int) $b['id'] ?>">#<?= (int) $b['id'] ?></td>
                <td><a href="details.php?id=<?= (int) $b['service_id'] ?>"><?= h($b['service']) ?></a></td>
                <td><?= h($b['master']) ?></td>
                <td data-value="<?= h($b['booking_date'] . ' ' . $b['start_time']) ?>"><?= h(show_date($b['booking_date'])) ?> <?= h(short_time($b['start_time'])) ?></td>
                <td data-value="<?= sprintf('%09d', (int) $b['price']) ?>"><?= h(money($b['price'])) ?></td>
                <td><span class="status <?= h($b['status']) ?>"><?= h($b['label']) ?></span></td>
                <td class="actions-cell">
<?php if ($upcoming): ?>
                  <form action="profile.php" method="post" data-cancel="<?= (int) $b['id'] ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="cancel">
                    <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                    <button class="btn btn-small btn-danger">Cancel</button>
                  </form>
<?php elseif ($b['status'] === 'completed' && $b['rating'] !== null): ?>
                  <span class="stars" title="Your rating"><?= str_repeat('★', (int) $b['rating']) ?></span>
<?php elseif ($b['status'] === 'completed'): ?>
                  <details class="review-form">
                    <summary>Leave a review</summary>
                    <form action="profile.php" method="post" data-validate>
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="review">
                      <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                      <div class="field">
                        <label for="rating-<?= (int) $b['id'] ?>">Rating *</label>
                        <select id="rating-<?= (int) $b['id'] ?>" name="rating" required>
                          <option value="">—</option>
<?php for ($i = 5; $i >= 1; $i--): ?>
                          <option value="<?= $i ?>"><?= str_repeat('★', $i) ?> <?= $i ?></option>
<?php endfor; ?>
                        </select>
                        <span class="error"></span>
                      </div>
                      <div class="field">
                        <label for="comment-<?= (int) $b['id'] ?>">Comment</label>
                        <textarea id="comment-<?= (int) $b['id'] ?>" name="comment" rows="2" maxlength="500"></textarea>
                        <span class="error"></span>
                      </div>
                      <button class="btn btn-small">Send</button>
                    </form>
                  </details>
<?php else: ?>
                  —
<?php endif; ?>
                </td>
              </tr>
<?php endforeach; ?>
<?php if (!$bookings): ?>
              <tr><td colspan="7">No bookings yet. <a href="booking.php">Book now</a></td></tr>
<?php endif; ?>
            </tbody>
          </table>
        </div>
        <p class="empty" id="filter-empty" hidden>No bookings in this group.</p>

        <details class="edit"<?= $open === 'profile' ? ' open' : '' ?>>
          <summary>Edit profile</summary>
          <form action="profile.php" method="post" data-validate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="profile">
            <?php form_error($errors ? 'Please correct the highlighted fields.' : ''); ?>
            <div class="row">
              <?php field('first', 'First name *', $v['first'], $errors, 'required minlength="2" maxlength="50" autocomplete="given-name"'); ?>
              <?php field('last', 'Last name *', $v['last'], $errors, 'required minlength="2" maxlength="50" autocomplete="family-name"'); ?>
            </div>
            <?php field('email', 'Email *', $v['email'], $errors, 'required maxlength="100" autocomplete="email" data-check-email', 'email'); ?>
            <div class="row">
              <?php field('phone', 'Phone', $v['phone'], $errors, 'pattern="\+?[0-9 ]{10,16}" data-message="Invalid phone format." autocomplete="tel" placeholder="+7 777 123 45 67"', 'tel'); ?>
              <?php field('dob', 'Date of birth', $v['dob'], $errors, 'min="1900-01-01" max="' . date('Y-m-d', strtotime('-12 years')) . '"', 'date'); ?>
            </div>
            <button class="btn">Save</button>
          </form>
        </details>

        <details class="edit"<?= $open === 'password' ? ' open' : '' ?>>
          <summary>Change password</summary>
          <form action="profile.php" method="post" data-validate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="password">
            <?php form_error($pwErrors ? 'Please correct the highlighted fields.' : ''); ?>
            <?php field('current', 'Current password *', '', $pwErrors, 'required autocomplete="current-password"', 'password'); ?>
            <?php field('password', 'New password *', '', $pwErrors, 'required minlength="6" maxlength="72" autocomplete="new-password"', 'password'); ?>
            <?php field('confirm', 'Confirm new password *', '', $pwErrors, 'required data-match="password" autocomplete="new-password"', 'password'); ?>
            <button class="btn">Change password</button>
          </form>
        </details>
      </div>
    </div>
  </main>
<?php require 'partials/footer.php'; ?>
