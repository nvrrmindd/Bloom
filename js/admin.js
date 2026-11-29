// Админ-панель: смена статуса записи без перезагрузки (AJAX к api/booking_status.php).
// Без JavaScript та же форма отправляется обычным POST на admin_bookings.php.
(function () {
  'use strict';

  document.querySelectorAll('form[data-status-form]').forEach(function (form) {
    var select = form.querySelector('select[name="status"]');
    var button = form.querySelector('button');
    var saved = select.value; // последнее сохранённое значение — вернём его при ошибке
    var label = button.textContent;

    form.addEventListener('submit', function (event) {
      event.preventDefault();
      var id = Number(form.getAttribute('data-status-form'));
      if (select.value === saved) {
        Bloom.toast('Status of booking #' + id + ' is already «' + select.options[select.selectedIndex].text + '».');
        return;
      }
      if (select.value === 'cancelled' && !window.confirm('Cancel booking #' + id + '? The time slot will become free.')) {
        select.value = saved;
        return;
      }
      button.disabled = true;
      form.classList.add('saving');
      button.textContent = '…';

      Bloom.post('api/booking_status.php', { id: id, status: select.value }).then(function (data) {
        saved = data.booking.status;
        var badge = document.getElementById('status-' + id);
        if (badge) {
          badge.className = 'status ' + data.booking.status;
          badge.textContent = data.booking.label;
        }
        Bloom.toast('Booking #' + id + ': ' + data.booking.label + '.');
      }).catch(function (error) {
        select.value = saved;
        Bloom.toast(error.message, true);
      }).then(function () {
        button.disabled = false;
        form.classList.remove('saving');
        button.textContent = label;
      });
    });
  });
})();
