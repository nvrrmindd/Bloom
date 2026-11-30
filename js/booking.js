// Форма записи: при выборе услуги подгружаются её мастера, при выборе мастера и даты — свободное время (AJAX + JSON).
(function () {
  'use strict';

  var form = document.getElementById('booking-form');
  if (!form) return;
  var service = form.elements.service;
  var master = form.elements.master;
  var date = form.elements.date;
  var time = form.elements.time;
  var message = document.getElementById('slot-message');
  var summary = document.getElementById('booking-summary');
  var controller = null;

  function setMessage(text, isError, isLoading) {
    message.innerHTML = '';
    if (isLoading) {
      var box = document.createElement('span');
      box.className = 'loading';
      box.innerHTML = '<span class="spinner"></span>';
      box.appendChild(document.createTextNode(text));
      message.appendChild(box);
      return;
    }
    var span = document.createElement('span');
    if (isError) span.className = 'error-text';
    span.textContent = text;
    message.appendChild(span);
  }

  function fillSelect(select, items, placeholder, keep) {
    var old = keep ? select.value : '';
    select.innerHTML = '';
    select.appendChild(new Option(placeholder, ''));
    items.forEach(function (item) {
      select.appendChild(new Option(item.label, item.value, false, item.value === old));
    });
  }

  function updateSummary() {
    var option = service.options[service.selectedIndex];
    if (!option || !option.value) {
      summary.hidden = true;
      return;
    }
    var text = option.textContent.split(' — ')[0] + ' · ' + option.getAttribute('data-duration') + ' min · ' + option.getAttribute('data-price');
    if (time.value && date.value) {
      text += ' · ' + date.value.split('-').reverse().join('.') + ' ' + time.value;
    }
    summary.textContent = text;
    summary.hidden = false;
  }

  function request(withSlots) {
    if (controller) controller.abort();
    controller = new AbortController();
    var url = 'api/slots.php?service=' + encodeURIComponent(service.value);
    if (withSlots) url += '&master=' + encodeURIComponent(master.value) + '&date=' + encodeURIComponent(date.value);
    return Bloom.api(url, { signal: controller.signal });
  }

  // услуга изменилась -> новый список мастеров
  function loadMasters() {
    updateSummary();
    fillSelect(time, [], '—');
    if (!service.value) {
      fillSelect(master, [], '— choose a stylist —');
      setMessage('Choose a service, a stylist and a date to see free time.');
      return;
    }
    setMessage('Loading stylists…', false, true);
    request(false).then(function (data) {
      fillSelect(master, data.masters.map(function (m) {
        return { value: String(m.id), label: m.name + ' — ' + m.title };
      }), '— choose a stylist —', true);
      if (data.masters.length === 1) master.value = String(data.masters[0].id);
      loadSlots();
    }).catch(function (error) {
      if (error.name !== 'AbortError') setMessage(error.message, true);
    });
  }

  // мастер или дата изменились -> свободное время
  function loadSlots() {
    if (!service.value || !master.value || !date.value) {
      fillSelect(time, [], '—');
      setMessage('Choose a service, a stylist and a date to see free time.');
      return;
    }
    setMessage('Checking free time…', false, true);
    time.disabled = true;
    request(true).then(function (data) {
      fillSelect(time, data.slots.map(function (t) { return { value: t, label: t }; }), '—', true);
      if (data.slots.length) {
        setMessage(data.slots.length + ' free slot' + (data.slots.length === 1 ? '' : 's') + ' — choose a time.');
      } else {
        setMessage('No free time on this day. Choose another date or stylist.', true);
      }
    }).catch(function (error) {
      if (error.name === 'AbortError') return;
      fillSelect(time, [], '—');
      setMessage(error.message, true);
    }).then(function () {
      time.disabled = false;
      updateSummary();
    });
  }

  service.addEventListener('change', loadMasters);
  master.addEventListener('change', loadSlots);
  date.addEventListener('change', loadSlots);
  time.addEventListener('change', updateSummary);

  // после возврата формы с ошибкой или прихода со ссылки с выбранными полями
  if (service.value && master.value && date.value && time.options.length <= 1) loadSlots();
  updateSummary();
})();
