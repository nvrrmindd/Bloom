<?php
require 'lib/bootstrap.php';
require 'lib/admin.php';
require 'partials/form.php';
require 'partials/admin_layout.php';

require_admin();

$categories = array_column(db_all('SELECT id, name FROM categories ORDER BY name'), 'name', 'id');
$masters = array_column(db_all('SELECT id, name FROM masters ORDER BY name'), 'name', 'id');
$images = admin_images();

$editId = to_id(get('edit'));
$v = $editId ? load_service($editId) : null;
if ($editId && !$v) {
    abort(404, 'Service not found.');
}
$v = $v ?: ['name' => '', 'category_id' => 0, 'description' => '', 'duration' => '60', 'price' => '', 'image' => 'images/salon.png',
            'is_active' => 1, 'masters' => [], 'features' => ''];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = post('action');
    if ($action === 'save') {
        $id = to_id(post('id'));
        if ($id && !load_service($id)) {
            abort(404, 'Service not found.');
        }
        $v = service_form_data();
        $errors = validate_service($v, $id);
        if (!$errors) {
            $saved = save_service($v, $id);
            flash($id ? 'Service saved.' : 'Service added.');
            redirect('admin_services.php#service-' . $saved);
        }
        $editId = $id;
    } elseif ($action === 'delete') {
        $r = delete_service(to_id(post('id')));
        flash($r['message'], $r['ok'] ? 'success' : 'error');
        redirect('admin_services.php');
    } else {
        abort(400, 'Unknown action.');
    }
}

// список с фильтрами: подзапросы считают записи и выручку, LEFT JOIN — мастеров может не быть
$f = ['q' => mb_substr(get('q'), 0, 60), 'cat' => to_id(get('cat')), 'state' => in_array(get('state'), ['active', 'hidden'], true) ? get('state') : ''];
$where = ['1'];
$params = [];
if ($f['q'] !== '') {
    $where[] = 's.name LIKE ?';
    $params[] = '%' . addcslashes($f['q'], '%_\\') . '%';
}
if ($f['cat']) {
    $where[] = 's.category_id = ?';
    $params[] = $f['cat'];
}
if ($f['state'] !== '') {
    $where[] = 's.is_active = ?';
    $params[] = $f['state'] === 'active' ? 1 : 0;
}
$services = db_all(
    "SELECT s.id, s.name, s.duration_min, s.price, s.is_active, c.name AS category,
            GROUP_CONCAT(m.name ORDER BY m.name SEPARATOR ', ') AS masters,
            (SELECT COUNT(*) FROM bookings b WHERE b.service_id = s.id AND b.status <> 'cancelled') AS bookings,
            (SELECT COALESCE(SUM(b.price), 0) FROM bookings b WHERE b.service_id = s.id AND b.status = 'completed') AS revenue
       FROM services s
       JOIN categories c ON c.id = s.category_id
       LEFT JOIN master_services ms ON ms.service_id = s.id
       LEFT JOIN masters m ON m.id = ms.master_id
      WHERE " . implode(' AND ', $where) . "
      GROUP BY s.id, s.name, s.duration_min, s.price, s.is_active, c.name
      ORDER BY c.name, s.name",
    $params
);

admin_start('Services');
?>
      <details class="edit"<?= $editId || $errors ? ' open' : '' ?> id="service-form">
        <summary><?= $editId ? 'Edit service #' . $editId : 'Add a service' ?></summary>
        <form action="admin_services.php<?= $editId ? '?edit=' . $editId : '' ?>" method="post" data-validate novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save">
          <input type="hidden" name="id" value="<?= (int) $editId ?>">
          <?php form_error($errors ? 'Please fix the highlighted fields.' : ''); ?>
          <div class="row">
<?php field('name', 'Name *', $v['name'], $errors, 'required minlength="2" maxlength="80"'); ?>
<?php select_field('category_id', 'Category *', ['' => '— choose —'] + $categories, $v['category_id'] ?: '', $errors, 'required'); ?>
          </div>
          <div class="row">
<?php field('duration', 'Duration, min *', $v['duration'], $errors, 'required min="10" max="480" step="5"', 'number'); ?>
<?php field('price', 'Price, ₸ *', $v['price'], $errors, 'required min="500" max="1000000" step="100"', 'number'); ?>
          </div>
<?php select_field('image', 'Image *', array_combine($images, $images), $v['image'], $errors, 'required'); ?>
          <div class="field<?= isset($errors['description']) ? ' invalid' : '' ?>">
            <label for="description">Description</label>
            <textarea id="description" name="description" rows="3" maxlength="500"><?= h($v['description']) ?></textarea>
            <span class="error"><?= h($errors['description'] ?? '') ?></span>
          </div>
          <div class="field<?= isset($errors['features']) ? ' invalid' : '' ?>">
            <label for="features">What is included (one item per line)</label>
            <textarea id="features" name="features" rows="3"><?= h($v['features']) ?></textarea>
            <span class="error"><?= h($errors['features'] ?? '') ?></span>
          </div>
<?php checkbox_group('masters', 'Stylists who perform it', $masters, $v['masters'], $errors); ?>
          <label class="check-line"><input type="checkbox" name="is_active" value="1"<?= $v['is_active'] ? ' checked' : '' ?>> Show in the catalog</label>
          <button class="btn btn-small"><?= $editId ? 'Save' : 'Add service' ?></button>
<?php if ($editId): ?>
          <a class="btn btn-small" href="admin_services.php">Cancel</a>
<?php endif; ?>
        </form>
      </details>

      <form class="filters-form" action="admin_services.php" method="get" role="search">
        <label class="visually-hidden" for="fq">Search</label>
        <input type="search" id="fq" name="q" value="<?= h($f['q']) ?>" placeholder="Service name" maxlength="60">
        <label class="visually-hidden" for="fcat">Category</label>
        <select id="fcat" name="cat">
          <option value="">All categories</option>
<?php foreach ($categories as $id => $name): ?>
          <option value="<?= (int) $id ?>"<?= $f['cat'] === (int) $id ? ' selected' : '' ?>><?= h($name) ?></option>
<?php endforeach; ?>
        </select>
        <label class="visually-hidden" for="fstate">Visibility</label>
        <select id="fstate" name="state">
          <option value="">Active and hidden</option>
          <option value="active"<?= $f['state'] === 'active' ? ' selected' : '' ?>>Only active</option>
          <option value="hidden"<?= $f['state'] === 'hidden' ? ' selected' : '' ?>>Only hidden</option>
        </select>
        <button class="btn btn-small">Filter</button>
      </form>

      <p class="result-count"><?= count($services) ?> service<?= count($services) === 1 ? '' : 's' ?></p>
      <div class="table-wrap">
        <table data-sortable>
          <thead>
            <tr><th scope="col">Service</th><th scope="col">Category</th><th scope="col">Duration</th><th scope="col">Price</th><th scope="col">Stylists</th><th scope="col">Bookings</th><th scope="col">Revenue</th><th scope="col">Actions</th></tr>
          </thead>
          <tbody>
<?php foreach ($services as $s): ?>
            <tr id="service-<?= (int) $s['id'] ?>">
              <td><?= h($s['name']) ?><?= $s['is_active'] ? '' : ' <span class="status cancelled">hidden</span>' ?></td>
              <td><?= h($s['category']) ?></td>
              <td data-value="<?= sprintf('%04d', (int) $s['duration_min']) ?>"><?= (int) $s['duration_min'] ?> min</td>
              <td data-value="<?= sprintf('%09d', (int) $s['price']) ?>"><?= h(money($s['price'])) ?></td>
              <td><?= $s['masters'] ? h($s['masters']) : '<span class="error-text">nobody</span>' ?></td>
              <td><?= (int) $s['bookings'] ?></td>
              <td data-value="<?= sprintf('%09d', (int) $s['revenue']) ?>"><?= h(money($s['revenue'])) ?></td>
              <td class="actions-cell">
                <a class="btn btn-small" href="admin_services.php?edit=<?= (int) $s['id'] ?>#service-form">Edit</a>
                <form action="admin_services.php" method="post" data-confirm="Delete «<?= h($s['name']) ?>»? If it has bookings it will be hidden instead.">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                  <button class="btn btn-small btn-danger">Delete</button>
                </form>
              </td>
            </tr>
<?php endforeach; ?>
<?php if (!$services): ?>
            <tr><td colspan="8">No services found.</td></tr>
<?php endif; ?>
          </tbody>
        </table>
      </div>
<?php admin_end(); ?>
