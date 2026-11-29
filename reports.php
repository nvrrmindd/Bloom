<?php
require 'lib/bootstrap.php';
require 'lib/admin.php';
require 'lib/reports.php';
require 'partials/admin_layout.php';

require_admin();

$period = report_period();
$reports = [];
foreach (array_keys(REPORTS) as $key) {
    $reports[] = report_data($key, $period);
}

admin_start('SQL reports', ['reports.js']);
?>
      <p>Every table below is the result of one SQL query to the database. Open «SQL» under a report to see the query.
        Change the period to rebuild all reports without reloading the page.</p>

      <form class="filters-form" id="report-period" action="reports.php" method="get">
        <label for="from">From</label>
        <input type="date" id="from" name="from" value="<?= h($period['from']) ?>" required>
        <label for="to">To</label>
        <input type="date" id="to" name="to" value="<?= h($period['to']) ?>" required>
        <button class="btn btn-small">Build reports</button>
      </form>
      <div class="loading" id="report-loading" hidden><span class="spinner"></span> Building reports…</div>
      <p class="form-alert" id="report-error" role="alert" hidden></p>

      <nav class="report-toc" aria-label="Reports">
<?php foreach ($reports as $i => $r): ?>
        <a href="#report-<?= h($r['key']) ?>"><?= $i + 1 ?>. <?= h($r['title']) ?></a>
<?php endforeach; ?>
      </nav>

<?php foreach ($reports as $i => $r): ?>
      <section class="report" id="report-<?= h($r['key']) ?>" data-report="<?= h($r['key']) ?>">
        <h2><?= $i + 1 ?>. <?= h($r['title']) ?></h2>
        <p class="meta"><?= h($r['about']) ?></p>
        <div class="table-wrap">
          <table>
            <thead><tr>
<?php foreach ($r['columns'] as $c): ?>
              <th scope="col"><?= h($c) ?></th>
<?php endforeach; ?>
            </tr></thead>
            <tbody>
<?php foreach ($r['rows'] as $row): ?>
              <tr>
<?php foreach ($row['cells'] as $j => $cell): ?>
                <td><?php if ($j === 0 && $row['bar'] !== null): ?><span class="bar" style="--w: <?= (int) $row['bar'] ?>%"></span><?php endif; ?><?= h($cell) ?></td>
<?php endforeach; ?>
              </tr>
<?php endforeach; ?>
<?php if (!$r['rows']): ?>
              <tr><td colspan="<?= count($r['columns']) ?>">No data for this period.</td></tr>
<?php endif; ?>
            </tbody>
          </table>
        </div>
        <details>
          <summary>SQL</summary>
          <pre><code><?= h($r['sql']) ?></code></pre>
        </details>
      </section>
<?php endforeach; ?>
<?php admin_end(); ?>
