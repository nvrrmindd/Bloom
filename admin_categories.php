<?php
require 'lib/bootstrap.php';
require 'lib/admin.php';
require 'partials/form.php';
require 'partials/admin_layout.php';

require_admin();

$editId = to_id(get('edit'));
$v = ['slug' => '', 'name' => ''];
if ($editId) {
    $row = db_one('SELECT slug, name FROM categories WHERE id = ?', [$editId]);
    if (!$row) {
        abort(404, 'Category not found.');
    }
    $v = $row;
}
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = post('action');
    if ($action === 'save') {
        $id = to_id(post('id'));
        if ($id && !db_value('SELECT COUNT(*) FROM categories WHERE id = ?', [$id])) {
            abort(404, 'Category not found.');
        }
        $v = ['slug' => strtolower(post('slug')), 'name' => post('name')];
        $errors = validate_category($v, $id);
        if (!$errors) {
            save_category($v, $id);
            flash($id ? 'Category saved.' : 'Category added.');
            redirect('admin_categories.php');
        }
        $editId = $id;
    } elseif ($action === 'delete') {
        $error = delete_category(to_id(post('id')));
        flash($error ?: 'Category deleted.', $error ? 'error' : 'success');
        redirect('admin_categories.php');
    } else {
        abort(400, 'Unknown action.');
    }
}

$categories = admin_categories();

admin_start('Categories');
?>
      <details class="edit" open id="category-form">
        <summary><?= $editId ? 'Edit category #' . $editId : 'Add a category' ?></summary>
        <form action="admin_categories.php<?= $editId ? '?edit=' . $editId : '' ?>" method="post" data-validate novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save">
          <input type="hidden" name="id" value="<?= (int) $editId ?>">
          <div class="row">
<?php field('name', 'Name *', $v['name'], $errors, 'required minlength="2" maxlength="50"'); ?>
<?php field('slug', 'Slug (used in links) *', $v['slug'], $errors, 'required pattern="[a-z][a-z0-9\-]{1,19}" maxlength="20" data-message="2–20 lowercase latin letters, digits or -."'); ?>
          </div>
          <button class="btn btn-small"><?= $editId ? 'Save' : 'Add category' ?></button>
<?php if ($editId): ?>
          <a class="btn btn-small" href="admin_categories.php">Cancel</a>
<?php endif; ?>
        </form>
      </details>

      <div class="table-wrap">
        <table data-sortable>
          <thead><tr><th scope="col">ID</th><th scope="col">Name</th><th scope="col">Slug</th><th scope="col">Services (active)</th><th scope="col">Actions</th></tr></thead>
          <tbody>
<?php foreach ($categories as $c): ?>
            <tr>
              <td><?= (int) $c['id'] ?></td>
              <td><?= h($c['name']) ?></td>
              <td><code><?= h($c['slug']) ?></code></td>
              <td><?= (int) $c['services'] ?> (<?= (int) $c['active'] ?>)</td>
              <td class="actions-cell">
                <a class="btn btn-small" href="admin_categories.php?edit=<?= (int) $c['id'] ?>">Edit</a>
<?php if ((int) $c['services'] === 0): ?>
                <form action="admin_categories.php" method="post" data-confirm="Delete category «<?= h($c['name']) ?>»?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                  <button class="btn btn-small btn-danger">Delete</button>
                </form>
<?php endif; ?>
              </td>
            </tr>
<?php endforeach; ?>
          </tbody>
        </table>
      </div>
<?php admin_end(); ?>
