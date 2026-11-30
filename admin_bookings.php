<?php
require 'lib/bootstrap.php';
require 'lib/booking.php';
require 'lib/admin.php';
require 'partials/admin_layout.php';

$me = require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $id = to_id(post('id'));
    $action = post('action');
    if ($action === 'status') {
        // запасной вариант без JavaScript; обычно статус меняется через api/booking_status.php
        $error = change_booking_status($id, post('status'), $me);
        flash($error ?: "Booking #$id updated.", $error ? 'error' : 'success');
    } elseif ($action === 'delete') {
        $error = delete_booking($id);
        flash($error ?: "Booking #$id deleted.", $error ? 'error' : 'success');
    } else {
        abort(400, 'Unknown action.');
    }
    redirect(post('back') !== '' && strpos(post('back'), 'admin_bookings.php') === 0 ? post('back') : 'admin_bookings.php');
}

$statuses = array_column(db_all("SELECT code, label FROM booking_statuses ORDER BY FIELD(code, 'pending', 'confirmed', 'completed', 'cancelled')"), 'label', 'code');

// карточка одной записи с историей статусов
$view = to_id(get('view'));
if ($view) {
    $b = find_booking($view, $me);
    if (!$b) {
        abort(404, 'Booking not found.');
    }
    $history = booking_history($view);
    $review = db_one('SELECT rating, comment, created_at FROM reviews WHERE booking_id = ?', [$view]);
    admin_start('Booking #' . $view);
    ?>
      <p class="back"><a href="admin_bookings.php">← All bookings</a></p>
      <dl class="details-list">
        <dt>Client</dt><dd><?= h($b['first_name'] . ' ' . $b['last_name']) ?> · <?= h($b['email']) ?><?= $b['phone'] !== '' ? ' · ' . h($b['phone']) : '' ?></dd>
        <dt>Service</dt><dd><?= h($b['service']) ?> (<?= (int) $b['duration_min'] ?> min)</dd>
        <dt>Stylist</dt><dd><?= h($b['master']) ?></dd>
        <dt>Date and time</dt><dd><?= h(show_date($b['booking_date'])) ?>, <?= h(short_time($b['start_time'])) ?>–<?= h(short_time($b['end_time'])) ?></dd>
        <dt>Price</dt><dd><?= h(money($b['price'])) ?></dd>
        <dt>Status</dt><dd><span class="status <?= h($b['status']) ?>" id="status-<?= (int) $b['id'] ?>"><?= h($b['label']) ?></span></dd>
        <dt>Note</dt><dd><?= $b['note'] !== '' ? h($b['note']) : '—' ?></dd>
<?php if ($review): ?>
        <dt>Review</dt><dd><?= str_repeat('★', (int) $review['rating']) ?> <?= h($review['comment']) ?></dd>
<?php endif; ?>
      </dl>

      <form class="row-form" action="admin_bookings.php" method="post" data-status-form="<?= (int) $b['id'] ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="status">
        <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
        <input type="hidden" name="back" value="admin_bookings.php?view=<?= (int) $b['id'] ?>">
        <label class="visually-hidden" for="st-<?= (int) $b['id'] ?>">Status</label>
        <select id="st-<?= (int) $b['id'] ?>" name="status">
<?php foreach ($statuses as $code => $label): ?>
          <option value="<?= h($code) ?>"<?= $code === $b['status'] ? ' selected' : '' ?>><?= h($label) ?></option>
<?php endforeach; ?>
        </select>
        <button class="btn btn-small">Save status</button>
      </form>

      <h2>Status history</h2>
      <div class="table-wrap">
        <table>
          <thead><tr><th scope="col">When</th><th scope="col">Status</th><th scope="col">By</th><th scope="col">Comment</th></tr></thead>
          <tbody>
<?php foreach ($history as $h): ?>
            <tr>
              <td><?= h(date('d.m.Y H:i', strtotime($h['changed_at']))) ?></td>
              <td><span class="status <?= h($h['status']) ?>"><?= h($h['label']) ?></span></td>
              <td><?= h($h['who']) ?></td>
              <td><?= h($h['comment']) ?></td>
            </tr>
<?php endforeach; ?>
          </tbody>
        </table>
      </div>
<?php
    admin_end();
    exit;
}

$f = booking_filters();
$result = admin_bookings($f);
$masters = db_all('SELECT id, name FROM masters ORDER BY name');
$back = page_url('admin_bookings.php', $f, $result['page']);

admin_start('Bookings');
?>
      <form class="filters-form" action="admin_bookings.php" method="get" role="search">
        <label class="visually-hidden" for="q">Search</label>
        <input type="search" id="q" name="q" value="<?= h($f['q']) ?>" maxlength="60" placeholder="Client, email, service or №">
        <label class="visually-hidden" for="status">Status</label>
        <select id="status" name="status">
          <option value="">All statuses</option>
<?php foreach ($statuses as $code => $label): ?>
          <option value="<?= h($code) ?>"<?= $f['status'] === $code ? ' selected' : '' ?>><?= h($label) ?></option>
<?php endforeach; ?>
        </select>
        <label class="visually-hidden" for="master">Stylist</label>
        <select id="master" name="master">
          <option value="">All stylists</option>
<?php foreach ($masters as $m): ?>
          <option value="<?= (int) $m['id'] ?>"<?= $f['master'] === (int) $m['id'] ? ' selected' : '' ?>><?= h($m['name']) ?></option>
<?php endforeach; ?>
        </select>
        <label for="from">From</label>
        <input type="date" id="from" name="from" value="<?= h($f['from']) ?>">
        <label for="to">To</label>
        <input type="date" id="to" name="to" value="<?= h($f['to']) ?>">
        <button class="btn btn-small">Filter</button>
        <a class="btn btn-small" href="admin_bookings.php">Reset</a>
      </form>

      <p class="result-count"><?= $result['total'] ?> booking<?= $result['total'] === 1 ? '' : 's' ?> found</p>

      <div class="table-wrap">
        <table data-sortable>
          <thead>
            <tr><th scope="col">№</th><th scope="col">Date</th><th scope="col">Client</th><th scope="col">Service</th><th scope="col">Stylist</th><th scope="col">Price</th><th scope="col">Status</th><th scope="col">Actions</th></tr>
          </thead>
          <tbody>
<?php foreach ($result['items'] as $b): ?>
            <tr>
              <td data-value="<?= (int) $b['id'] ?>"><a href="admin_bookings.php?view=<?= (int) $b['id'] ?>">#<?= (int) $b['id'] ?></a></td>
              <td data-value="<?= h($b['booking_date'] . ' ' . $b['start_time']) ?>"><?= h(show_date($b['booking_date'])) ?> <?= h(short_time($b['start_time'])) ?></td>
              <td><?= h($b['first_name'] . ' ' . $b['last_name']) ?><br><span class="meta"><?= h($b['email']) ?></span></td>
              <td><?= h($b['service']) ?></td>
              <td><?= h($b['master']) ?></td>
              <td data-value="<?= sprintf('%09d', (int) $b['price']) ?>"><?= h(money($b['price'])) ?></td>
              <td><span class="status <?= h($b['status']) ?>" id="status-<?= (int) $b['id'] ?>"><?= h($b['label']) ?></span></td>
              <td class="actions-cell">
                <form class="row-form" action="admin_bookings.php" method="post" data-status-form="<?= (int) $b['id'] ?>">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="status">
                  <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                  <input type="hidden" name="back" value="<?= h($back) ?>">
                  <label class="visually-hidden" for="st-<?= (int) $b['id'] ?>">Status of booking #<?= (int) $b['id'] ?></label>
                  <select id="st-<?= (int) $b['id'] ?>" name="status">
<?php foreach ($statuses as $code => $label): ?>
                    <option value="<?= h($code) ?>"<?= $code === $b['status'] ? ' selected' : '' ?>><?= h($label) ?></option>
<?php endforeach; ?>
                  </select>
                  <button class="btn btn-small">OK</button>
                </form>
                <form action="admin_bookings.php" method="post" data-confirm="Delete booking #<?= (int) $b['id'] ?> permanently? Its history and review will be deleted too.">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                  <input type="hidden" name="back" value="<?= h($back) ?>">
                  <button class="btn btn-small btn-danger">Delete</button>
                </form>
              </td>
            </tr>
<?php endforeach; ?>
<?php if (!$result['items']): ?>
            <tr><td colspan="8">No bookings match the filters. <a href="admin_bookings.php">Reset</a></td></tr>
<?php endif; ?>
          </tbody>
        </table>
      </div>
<?php admin_pagination('admin_bookings.php', $f, $result); ?>
<?php admin_end(); ?>
