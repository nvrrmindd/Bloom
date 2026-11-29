// Профиль: фильтр записей по статусу без перезагрузки страницы.
(function () {
  'use strict';

  var filter = document.getElementById('status-filter');
  var table = document.getElementById('my-bookings');
  var empty = document.getElementById('filter-empty');
  if (!filter || !table) return;

  function apply() {
    var value = filter.value;
    var shown = 0;
    Array.from(table.tBodies[0].rows).forEach(function (row) {
      var status = row.getAttribute('data-status');
      var visible = value === ''
        || (value === 'upcoming' && row.hasAttribute('data-upcoming') && status !== 'cancelled')
        || (value !== 'upcoming' && status === value);
      row.hidden = !visible;
      if (visible) shown++;
    });
    empty.hidden = shown > 0;
  }

  filter.addEventListener('change', apply);

  // после отмены записи через AJAX (js/app.js) строка больше не «предстоящая»
  table.addEventListener('submit', function (event) {
    var row = event.target.closest('tr');
    if (!row || !event.target.hasAttribute('data-cancel')) return;
    var observer = new MutationObserver(function () {
      if (row.querySelector('.status.cancelled')) {
        row.setAttribute('data-status', 'cancelled');
        row.removeAttribute('data-upcoming');
        observer.disconnect();
        apply();
      }
    });
    observer.observe(row, { subtree: true, attributes: true, attributeFilter: ['class'] });
  });
})();
