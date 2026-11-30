<?php
require 'lib/bootstrap.php';
require 'lib/admin.php';
require 'partials/admin_layout.php';

$me = require_admin();

$f = ['q' => mb_substr(get('q'), 0, 60), 'page' => max(1, to_id(get('page')))];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $id = to_id(post('id'));
    $action = post('action');
    if ($action === 'role') {
        $error = set_user_role($id, post('role'), $me);
        flash($error ?: "Role of user #$id changed.", $error ? 'error' : 'success');
    } elseif ($action === 'delete') {
        $error = delete_user($id, $me);
        flash($error ?: "User #$id deleted.", $error ? 'error' : 'success');
    } else {
        abort(400, 'Unknown action.');
    }
    redirect(page_url('admin_users.php', $f, $f['page']));
}

$result = admin_users($f['q'], $f['page']);
$roles = array_column(db_all('SELECT name FROM roles ORDER BY id'), 'name');

admin_start('Users');
?>
      <form class="filters-form" action="admin_users.php" method="get" role="search">
        <label class="visually-hidden" for="q">Search</label>
        <input type="search" id="q" name="q" value="<?= h($f['q']) ?>" maxlength="60" placeholder="Name, email or phone">
        <button class="btn btn-small">Search</button>
      </form>

      <p class="result-count"><?= $result['total'] ?> user<?= $result['total'] === 1 ? '' : 's' ?></p>
      <div class="table-wrap">
        <table data-sortable>
          <thead><tr><th scope="col">ID</th><th scope="col">Name</th><th scope="col">Contacts</th><th scope="col">Registered</th><th scope="col">Bookings</th><th scope="col">Spent</th><th scope="col">Role</th><th scope="col">Actions</th></tr></thead>
          <tbody>
<?php foreach ($result['items'] as $u):
    $self = (int) $u['id'] === (int) $me['id']; ?>
            <tr>
              <td data-value="<?= (int) $u['id'] ?>"><?= (int) $u['id'] ?></td>
              <td><?= h(trim($u['first_name'] . ' ' . $u['last_name'])) ?><?= $self ? ' <span class="meta">(you)</span>' : '' ?></td>
              <td><?= h($u['email']) ?><?= $u['phone'] !== '' ? '<br><span class="meta">' . h($u['phone']) . '</span>' : '' ?></td>
              <td data-value="<?= h($u['created_at']) ?>"><?= h(show_date($u['created_at'])) ?></td>
              <td><a href="admin_bookings.php?q=<?= urlencode($u['email']) ?>"><?= (int) $u['bookings'] ?></a></td>
              <td data-value="<?= sprintf('%09d', (int) $u['spent']) ?>"><?= h(money($u['spent'])) ?></td>
              <td>
<?php if ($self): ?>
                <?= h($u['role']) ?>
<?php else: ?>
                <form class="row-form" action="admin_users.php?<?= h(http_build_query(array_filter($f))) ?>" method="post" data-confirm="Change the role of <?= h($u['email']) ?>?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="role">
                  <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                  <label class="visually-hidden" for="role-<?= (int) $u['id'] ?>">Role</label>
                  <select id="role-<?= (int) $u['id'] ?>" name="role">
<?php foreach ($roles as $r): ?>
                    <option value="<?= h($r) ?>"<?= $r === $u['role'] ? ' selected' : '' ?>><?= h($r) ?></option>
<?php endforeach; ?>
                  </select>
                  <button class="btn btn-small">OK</button>
                </form>
<?php endif; ?>
              </td>
              <td class="actions-cell">
<?php if (!$self): ?>
                <form action="admin_users.php?<?= h(http_build_query(array_filter($f))) ?>" method="post" data-confirm="Delete <?= h($u['email']) ?>? All their bookings and reviews will be deleted too.">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                  <button class="btn btn-small btn-danger">Delete</button>
                </form>
<?php else: ?>
                —
<?php endif; ?>
              </td>
            </tr>
<?php endforeach; ?>
<?php if (!$result['items']): ?>
            <tr><td colspan="8">No users found.</td></tr>
<?php endif; ?>
          </tbody>
        </table>
      </div>
<?php admin_pagination('admin_users.php', $f, $result); ?>
<?php admin_end(); ?>
