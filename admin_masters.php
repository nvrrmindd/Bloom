<?php
require 'lib/bootstrap.php';
require 'lib/admin.php';
require 'partials/form.php';
require 'partials/admin_layout.php';

require_admin();

$services = array_column(db_all('SELECT id, name FROM services ORDER BY name'), 'name', 'id');
$images = admin_images();

$editId = to_id(get('edit'));
$v = $editId ? load_master($editId) : null;
if ($editId && !$v) {
    abort(404, 'Stylist not found.');
}
$v = $v ?: ['name' => '', 'title' => '', 'photo' => 'images/team.jpg', 'is_active' => 1, 'services' => []];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = post('action');
    if ($action === 'save') {
        $id = to_id(post('id'));
        if ($id && !load_master($id)) {
            abort(404, 'Stylist not found.');
        }
        $v = master_form_data();
        $errors = validate_master($v, $id);
        if (!$errors) {
            save_master($v, $id);
            flash($id ? 'Stylist saved.' : 'Stylist added.');
            redirect('admin_masters.php');
        }
        $editId = $id;
    } elseif ($action === 'delete') {
        $r = delete_master(to_id(post('id')));
        flash($r['message'], $r['ok'] ? 'success' : 'error');
        redirect('admin_masters.php');
    } else {
        abort(400, 'Unknown action.');
    }
}

// мастера со статистикой: LEFT JOIN, потому что у нового мастера может не быть записей и отзывов
$masters = db_all(
    "SELECT m.id, m.name, m.title, m.photo, m.is_active,
            (SELECT COUNT(*) FROM master_services ms WHERE ms.master_id = m.id) AS services,
            COUNT(DISTINCT CASE WHEN b.status = 'completed' THEN b.id END) AS visits,
            COUNT(DISTINCT CASE WHEN b.status IN ('pending', 'confirmed') AND b.booking_date >= CURDATE() THEN b.id END) AS upcoming,
            ROUND(AVG(r.rating), 1) AS rating
       FROM masters m
       LEFT JOIN bookings b ON b.master_id = m.id
       LEFT JOIN reviews r ON r.booking_id = b.id
      GROUP BY m.id, m.name, m.title, m.photo, m.is_active
      ORDER BY m.is_active DESC, m.name"
);

admin_start('Stylists');
?>
      <details class="edit"<?= $editId || $errors ? ' open' : '' ?> id="master-form">
        <summary><?= $editId ? 'Edit stylist #' . $editId : 'Add a stylist' ?></summary>
        <form action="admin_masters.php<?= $editId ? '?edit=' . $editId : '' ?>" method="post" data-validate novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save">
          <input type="hidden" name="id" value="<?= (int) $editId ?>">
          <?php form_error($errors ? 'Please fix the highlighted fields.' : ''); ?>
          <div class="row">
<?php field('name', 'Name *', $v['name'], $errors, 'required minlength="2" maxlength="80"'); ?>
<?php field('title', 'Position *', $v['title'], $errors, 'required minlength="2" maxlength="80"'); ?>
          </div>
<?php select_field('photo', 'Photo *', array_combine($images, $images), $v['photo'], $errors, 'required'); ?>
<?php checkbox_group('services', 'Services', $services, $v['services'], $errors); ?>
          <div class="field<?= isset($errors['is_active']) ? ' invalid' : '' ?>">
            <label class="check-line"><input type="checkbox" name="is_active" value="1"<?= $v['is_active'] ? ' checked' : '' ?>> Works at the salon (shown on the site)</label>
            <span class="error"><?= h($errors['is_active'] ?? '') ?></span>
          </div>
          <button class="btn btn-small"><?= $editId ? 'Save' : 'Add stylist' ?></button>
<?php if ($editId): ?>
          <a class="btn btn-small" href="admin_masters.php">Cancel</a>
<?php endif; ?>
        </form>
      </details>

      <div class="table-wrap">
        <table data-sortable>
          <thead><tr><th scope="col">Stylist</th><th scope="col">Position</th><th scope="col">Services</th><th scope="col">Visits</th><th scope="col">Upcoming</th><th scope="col">Rating</th><th scope="col">Actions</th></tr></thead>
          <tbody>
<?php foreach ($masters as $m): ?>
            <tr>
              <td><?= h($m['name']) ?><?= $m['is_active'] ? '' : ' <span class="status cancelled">hidden</span>' ?></td>
              <td><?= h($m['title']) ?></td>
              <td><?= (int) $m['services'] ?></td>
              <td><?= (int) $m['visits'] ?></td>
              <td><?= (int) $m['upcoming'] ?></td>
              <td><?= $m['rating'] === null ? '—' : h($m['rating']) ?></td>
              <td class="actions-cell">
                <a class="btn btn-small" href="admin_masters.php?edit=<?= (int) $m['id'] ?>#master-form">Edit</a>
                <form action="admin_masters.php" method="post" data-confirm="Delete stylist <?= h($m['name']) ?>? If they have past bookings they will be hidden instead.">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                  <button class="btn btn-small btn-danger">Delete</button>
                </form>
              </td>
            </tr>
<?php endforeach; ?>
          </tbody>
        </table>
      </div>
<?php admin_end(); ?>
