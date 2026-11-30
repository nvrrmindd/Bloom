// SQL-отчёты: смена периода перестраивает все таблицы без перезагрузки (JSON из api/reports.php).
(function () {
  'use strict';

  var form = document.getElementById('report-period');
  if (!form) return;
  var loading = document.getElementById('report-loading');
  var errorBox = document.getElementById('report-error');
  var controller = null;

  function cell(text, bar) {
    var td = document.createElement('td');
    if (bar !== null && bar !== undefined) {
      var span = document.createElement('span');
      span.className = 'bar';
      span.style.setProperty('--w', bar + '%');
      td.appendChild(span);
    }
    td.appendChild(document.createTextNode(text)); // textContent: данные не превращаются в HTML
    return td;
  }

  function render(report) {
    var section = document.querySelector('[data-report="' + report.key + '"]');
    if (!section) return;
    var body = section.querySelector('tbody');
    body.textContent = '';
    report.rows.forEach(function (row) {
      var tr = document.createElement('tr');
      row.cells.forEach(function (text, i) {
        tr.appendChild(cell(text, i === 0 ? row.bar : null));
      });
      body.appendChild(tr);
    });
    if (!report.rows.length) {
      var tr = document.createElement('tr');
      var td = cell('No data for this period.');
      td.colSpan = report.columns.length;
      tr.appendChild(td);
      body.appendChild(tr);
    }
  }

  form.addEventListener('submit', function (event) {
    event.preventDefault();
    var from = form.elements.from.value;
    var to = form.elements.to.value;
    errorBox.hidden = true;
    if (!from || !to) {
      errorBox.textContent = 'Choose both dates.';
      errorBox.hidden = false;
      return;
    }
    if (from > to) {
      errorBox.textContent = 'The start date must be before the end date.';
      errorBox.hidden = false;
      return;
    }
    if (controller) controller.abort(); // предыдущий запрос больше не нужен
    controller = new AbortController();
    var mine = controller;
    loading.hidden = false;

    var query = '?from=' + encodeURIComponent(from) + '&to=' + encodeURIComponent(to);
    Bloom.api('api/reports.php' + query, { signal: controller.signal }).then(function (data) {
      data.reports.forEach(render);
      history.replaceState(null, '', 'reports.php' + query);
      Bloom.toast('Reports updated: ' + data.from + ' — ' + data.to + '.');
    }).catch(function (error) {
      if (error.name === 'AbortError') return;
      errorBox.textContent = error.message;
      errorBox.hidden = false;
    }).then(function () {
      if (controller === mine) loading.hidden = true;
    });
  });
})();
