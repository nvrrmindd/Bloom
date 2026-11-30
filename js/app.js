// Общие функции для всех страниц: AJAX-запросы, уведомления, подтверждения, отмена записи, сортировка таблиц.
var Bloom = (function () {
  'use strict';

  var token = document.querySelector('meta[name="csrf-token"]').content;

  // fetch + разбор JSON; любая ошибка превращается в Error с понятным текстом
  function api(url, options) {
    return fetch(url, options).then(function (response) {
      return response.json().catch(function () {
        throw new Error('The server sent an invalid answer.');
      }).then(function (data) {
        if (!response.ok || data.status !== 'ok') {
          throw new Error(data.message || 'Request failed (' + response.status + ').');
        }
        return data;
      });
    }, function (error) {
      if (error.name === 'AbortError') throw error;
      throw new Error('No connection to the server.');
    });
  }

  function post(url, body) {
    return api(url, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': token },
      body: JSON.stringify(body)
    });
  }

  var toastTimer;
  function toast(message, isError) {
    var box = document.getElementById('toast');
    box.textContent = message;
    box.className = 'toast show' + (isError ? ' error' : '');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { box.className = 'toast'; }, 4000);
  }

  // диалог подтверждения для опасных действий
  document.addEventListener('submit', function (event) {
    var message = event.target.getAttribute('data-confirm');
    if (message && !window.confirm(message)) event.preventDefault();
  });

  // формы, которые отправляются при изменении (выбор даты в расписании)
  document.querySelectorAll('form[data-autosubmit]').forEach(function (form) {
    form.addEventListener('change', function () { form.submit(); });
  });

  // отмена записи в профиле без перезагрузки страницы
  document.querySelectorAll('form[data-cancel]').forEach(function (form) {
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      var id = Number(form.getAttribute('data-cancel'));
      if (!window.confirm('Cancel booking #' + id + '?')) return;
      var button = form.querySelector('button');
      button.disabled = true;
      button.textContent = 'Cancelling…';
      post('api/booking_status.php', { id: id, status: 'cancelled' }).then(function (data) {
        var row = form.closest('tr');
        var badge = row.querySelector('.status');
        badge.className = 'status cancelled';
        badge.textContent = data.booking.label;
        row.querySelector('.actions-cell').textContent = '—';
        toast('Booking #' + id + ' cancelled.');
      }).catch(function (error) {
        button.disabled = false;
        button.textContent = 'Cancel';
        toast(error.message, true);
      });
    });
  });

  // сортировка таблиц по клику на заголовок
  document.querySelectorAll('table[data-sortable]').forEach(function (table) {
    table.querySelectorAll('thead th').forEach(function (th, column) {
      if (th.textContent.trim() === 'Actions') return;
      th.tabIndex = 0;
      th.classList.add('sortable');
      function sort() {
        var ascending = th.getAttribute('aria-sort') !== 'ascending';
        table.querySelectorAll('thead th').forEach(function (x) { x.removeAttribute('aria-sort'); });
        th.setAttribute('aria-sort', ascending ? 'ascending' : 'descending');
        var body = table.tBodies[0];
        Array.from(body.rows).sort(function (a, b) {
          var x = a.cells[column].dataset.value || a.cells[column].textContent.trim();
          var y = b.cells[column].dataset.value || b.cells[column].textContent.trim();
          var result = x.localeCompare(y, undefined, { numeric: true });
          return ascending ? result : -result;
        }).forEach(function (row) { body.appendChild(row); });
      }
      th.addEventListener('click', sort);
      th.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); sort(); }
      });
    });
  });

  return { api: api, post: post, toast: toast };
})();
