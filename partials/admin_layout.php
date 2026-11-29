<?php
// Общий каркас страниц админ-панели: шапка сайта, боковое меню, пагинация.

const ADMIN_MENU = [
    'admin.php'            => 'Dashboard',
    'admin_bookings.php'   => 'Bookings',
    'admin_services.php'   => 'Services',
    'admin_categories.php' => 'Categories',
    'admin_masters.php'    => 'Stylists',
    'admin_users.php'      => 'Users',
    'reports.php'          => 'SQL reports',
];

function admin_start($title, $scripts = [])
{
    $scripts = array_merge(['admin.js'], $scripts);
    require __DIR__ . '/header.php';
    $cur = basename($_SERVER['SCRIPT_NAME']);
    ?>
  <div class="admin">
    <nav class="sidebar" aria-label="Admin">
<?php foreach (ADMIN_MENU as $file => $label): ?>
      <a href="<?= h($file) ?>"<?= $file === $cur ? ' class="active" aria-current="page"' : '' ?>><?= h($label) ?></a>
<?php endforeach; ?>
    </nav>
    <main class="admin-main">
      <h1><?= h($title) ?></h1>
<?php
}

function admin_end()
{
    ?>
    </main>
  </div>
<?php
    require __DIR__ . '/footer.php';
}

function admin_pagination($file, array $f, array $result)
{
    if ($result['pages'] <= 1) {
        return;
    }
    echo '<nav class="pagination" aria-label="Pages">';
    for ($p = 1; $p <= $result['pages']; $p++) {
        $active = $p === $result['page'] ? ' class="active" aria-current="page"' : '';
        echo '<a href="' . h(page_url($file, $f, $p)) . '"' . $active . '>' . $p . '</a>';
    }
    echo '</nav>';
}

// выпадающий список с подписью и местом для ошибки
function select_field($id, $label, array $options, $value, $errors, $attrs = '')
{
    $error = $errors[$id] ?? '';
    ?>
      <div class="field<?= $error ? ' invalid' : '' ?>">
        <label for="<?= h($id) ?>"><?= h($label) ?></label>
        <select id="<?= h($id) ?>" name="<?= h($id) ?>" aria-describedby="<?= h($id) ?>-error"<?= $error ? ' aria-invalid="true"' : '' ?> <?= $attrs ?>>
<?php foreach ($options as $v => $text): ?>
          <option value="<?= h($v) ?>"<?= (string) $v === (string) $value ? ' selected' : '' ?>><?= h($text) ?></option>
<?php endforeach; ?>
        </select>
        <span class="error" id="<?= h($id) ?>-error"><?= h($error) ?></span>
      </div>
    <?php
}

// группа чекбоксов (мастера услуги / услуги мастера)
function checkbox_group($name, $legend, array $options, array $checked, $errors)
{
    $error = $errors[$name] ?? '';
    ?>
      <fieldset class="checks field<?= $error ? ' invalid' : '' ?>">
        <legend><?= h($legend) ?></legend>
<?php foreach ($options as $v => $text): ?>
        <label><input type="checkbox" name="<?= h($name) ?>[]" value="<?= (int) $v ?>"<?= in_array((int) $v, $checked, true) ? ' checked' : '' ?>> <?= h($text) ?></label>
<?php endforeach; ?>
        <span class="error"><?= h($error) ?></span>
      </fieldset>
    <?php
}
