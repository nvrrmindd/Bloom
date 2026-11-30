<?php
require 'lib/bootstrap.php';
require 'lib/booking.php';

$me = require_login();

$v = ['service' => get('service'), 'master' => get('master'), 'date' => get('date'), 'time' => '', 'note' => '', 'phone' => ''];

// пришли со страницы мастера: выбираем первую услугу, которую он выполняет
if ($v['service'] === '' && to_id($v['master'])) {
    $v['service'] = (string) db_value(
        'SELECT ms.service_id FROM master_services ms JOIN services s ON s.id = ms.service_id
          WHERE ms.master_id = ? AND s.is_active = 1 ORDER BY s.name LIMIT 1',
        [to_id($v['master'])]
    );
}

$errors = [];
$needPhone = $me['phone'] === ''; // телефон нужен салону для связи; если его нет в профиле — спрашиваем

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    foreach (array_keys($v) as $key) {
        $v[$key] = post($key);
    }
    [$errors, $service, $master] = validate_booking($v);
    if ($needPhone && !preg_match('/^\+?[0-9 ]{10,16}$/', $v['phone'])) {
        $errors['phone'] = 'Enter your phone, for example +7 777 123 45 67.';
    }

    if (!$errors) {
        if ($needPhone) {
            query('UPDATE users SET phone = ? WHERE id = ?', [$v['phone'], (int) $me['id']]);
        }
        $id = create_booking($me, $service, $master, $v['date'], $v['time'], $v['note']);
        if ($id) {
            redirect('confirm.php?id=' . $id);
        }
        // время заняли между проверкой и сохранением, или у клиента уже есть запись на это время
        $errors['time'] = 'This time has just been taken or overlaps your other booking. Choose another slot.';
    }
}

// данные для выпадающих списков
$services = db_all(
    'SELECT s.id, s.name, s.duration_min, s.price, c.name AS category
       FROM services s JOIN categories c ON c.id = s.category_id
      WHERE s.is_active = 1 AND EXISTS (SELECT 1 FROM master_services ms JOIN masters m ON m.id = ms.master_id
                                         WHERE ms.service_id = s.id AND m.is_active = 1)
      ORDER BY c.id, s.name'
);
$selected = to_id($v['service']) ? find_service(to_id($v['service'])) : null;
$masters = $selected ? masters_for_service($selected['id']) : [];
$slots = [];
if ($selected && to_id($v['master']) && valid_date($v['date'])
    && in_array(to_id($v['master']), array_map('intval', array_column($masters, 'id')), true)) {
    $slots = free_slots(to_id($v['master']), $v['date'], (int) $selected['duration_min']);
}

// <select> с подписью и местом для ошибки (как field() в partials/form.php)
function select_open($id, $label, $errors, $attrs = '')
{
    $error = $errors[$id] ?? '';
    echo '<div class="field' . ($error ? ' invalid' : '') . '"><label for="' . $id . '">' . h($label) . '</label>'
        . '<select id="' . $id . '" name="' . $id . '" aria-describedby="' . $id . '-error"' . ($error ? ' aria-invalid="true"' : '') . ' ' . $attrs . '>';
}
function select_close($id, $errors)
{
    echo '</select><span class="error" id="' . $id . '-error">' . h($errors[$id] ?? '') . '</span></div>';
}

$title = 'Booking';
$scripts = ['booking.js'];
require 'partials/header.php';
require 'partials/form.php';
?>
  <main class="form-page">
    <form class="form-box" action="booking.php" method="post" id="booking-form" data-validate>
      <?= csrf_field() ?>
      <h1>Book a visit</h1>
      <?php form_error($errors ? 'Please correct the highlighted fields.' : ''); ?>

      <?php select_open('service', 'Service *', $errors, 'required'); ?>
          <option value="">— choose a service —</option>
<?php $group = null; foreach ($services as $s): ?>
<?php if ($group !== $s['category']): ?>
<?= $group !== null ? "          </optgroup>\n" : '' ?>
          <optgroup label="<?= h($s['category']) ?>">
<?php $group = $s['category']; endif; ?>
            <option value="<?= (int) $s['id'] ?>" data-duration="<?= (int) $s['duration_min'] ?>" data-price="<?= h(money($s['price'])) ?>"<?= to_id($v['service']) === (int) $s['id'] ? ' selected' : '' ?>><?= h($s['name']) ?> — <?= h(money($s['price'])) ?></option>
<?php endforeach; ?>
<?= $group !== null ? "          </optgroup>\n" : '' ?>
      <?php select_close('service', $errors); ?>

      <?php select_open('master', 'Stylist *', $errors, 'required'); ?>
          <option value="">— choose a stylist —</option>
<?php foreach ($masters as $m): ?>
          <option value="<?= (int) $m['id'] ?>"<?= to_id($v['master']) === (int) $m['id'] ? ' selected' : '' ?>><?= h($m['name']) ?> — <?= h($m['title']) ?></option>
<?php endforeach; ?>
      <?php select_close('master', $errors); ?>

      <div class="row">
        <?php field('date', 'Date *', $v['date'], $errors, 'required min="' . date('Y-m-d') . '" max="' . last_booking_day() . '"', 'date'); ?>
        <?php select_open('time', 'Time *', $errors, 'required'); ?>
            <option value="">—</option>
<?php foreach ($slots as $t): ?>
            <option value="<?= $t ?>"<?= $v['time'] === $t ? ' selected' : '' ?>><?= $t ?></option>
<?php endforeach; ?>
        <?php select_close('time', $errors); ?>
      </div>
      <p class="slot-message" id="slot-message" aria-live="polite">
<?php if ($selected && to_id($v['master']) && valid_date($v['date']) && !$slots): ?>
        <span class="error-text">No free time on this day. Choose another date or stylist.</span>
<?php elseif (!$slots): ?>
        Choose a service, a stylist and a date to see free time.
<?php endif; ?>
      </p>
      <noscript><button class="btn btn-light" formnovalidate>Show free time</button></noscript>

<?php if ($needPhone): ?>
      <?php field('phone', 'Phone * (saved to your profile)', $v['phone'], $errors, 'required pattern="\+?[0-9 ]{10,16}" data-message="Invalid phone format." autocomplete="tel" placeholder="+7 777 123 45 67"', 'tel'); ?>
<?php endif; ?>

      <div class="field<?= isset($errors['note']) ? ' invalid' : '' ?>">
        <label for="note">Notes</label>
        <textarea id="note" name="note" rows="3" maxlength="500" aria-describedby="note-error" placeholder="Wishes for the stylist (optional)"><?= h($v['note']) ?></textarea>
        <span class="error" id="note-error"><?= h($errors['note'] ?? '') ?></span>
      </div>

      <p class="summary" id="booking-summary"<?= $selected ? '' : ' hidden' ?>>
<?php if ($selected): ?>
        <?= h($selected['name']) ?> · <?= (int) $selected['duration_min'] ?> min · <?= h(money($selected['price'])) ?>
<?php endif; ?>
      </p>
      <button class="btn">Confirm booking</button>
      <p class="bottom">Working hours <?= OPEN_TIME ?>–<?= CLOSE_TIME ?>. You can cancel a booking in your <a href="profile.php">profile</a>.</p>
    </form>
  </main>
<?php require 'partials/footer.php'; ?>
