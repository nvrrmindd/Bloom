// Проверка форм в браузере (на сервере те же данные проверяются ещё раз).
(function () {
  'use strict';

  function errorBox(input) {
    var field = input.closest('.field');
    return field ? field.querySelector('.error') : null;
  }

  function message(input, form) {
    var v = input.validity;
    var label = (input.labels && input.labels[0] ? input.labels[0].textContent : input.name).replace('*', '').trim();
    var match = input.getAttribute('data-match');
    if (input.required && input.value.trim() === '') return label + ' is required.';
    if (v.badInput) return 'Enter a valid value.';
    if (v.typeMismatch) return input.type === 'email' ? 'Enter a valid email.' : 'Enter a valid value.';
    // minlength проверяем сами: браузер не отмечает значения, подставленные не с клавиатуры
    if (input.minLength > 0 && input.value !== '' && input.value.length < input.minLength) {
      return label + ' must be at least ' + input.minLength + ' characters.';
    }
    if (v.patternMismatch) return input.getAttribute('data-message') || 'Invalid format.';
    if (v.rangeUnderflow) return label + ' must be ' + input.min + ' or later/greater.';
    if (v.rangeOverflow) return label + ' must be ' + input.max + ' or earlier/less.';
    if (match && input.value !== form.elements[match].value) return 'Passwords do not match.';
    return '';
  }

  function show(input, text) {
    var box = errorBox(input);
    if (!box) return;
    box.textContent = text;
    input.closest('.field').classList.toggle('invalid', !!text);
    if (text) input.setAttribute('aria-invalid', 'true'); else input.removeAttribute('aria-invalid');
  }

  document.querySelectorAll('form[data-validate]').forEach(function (form) {
    form.noValidate = true; // вместо всплывающих подсказок браузера — свои сообщения под полями
    var inputs = function () {
      return Array.from(form.elements).filter(function (e) { return e.name && e.type !== 'hidden' && e.type !== 'submit'; });
    };

    form.addEventListener('submit', function (event) {
      var first = null;
      inputs().forEach(function (input) {
        var text = message(input, form);
        show(input, text);
        if (text && !first) first = input;
      });
      if (first) {
        event.preventDefault();
        first.focus();
      }
    });

    // проверяем поле после ухода из него; исправленная ошибка пропадает сразу
    form.addEventListener('focusout', function (event) {
      var input = event.target;
      if (input.name && input.value !== '') show(input, message(input, form));
    });
    form.addEventListener('input', function (event) {
      var input = event.target;
      if (input.closest('.field.invalid') && !message(input, form)) show(input, '');
    });

    // AJAX: свободен ли email
    var email = form.querySelector('input[data-check-email]');
    if (email) {
      email.addEventListener('change', function () {
        var value = email.value;
        if (message(email, form)) return;
        var box = errorBox(email);
        email.closest('.field').classList.add('checking');
        Bloom.api('api/check_email.php?email=' + encodeURIComponent(value)).then(function (data) {
          if (email.value === value) show(email, data.available ? '' : 'A user with this email already exists.');
        }).catch(function () {
          box.textContent = ''; // проверка недоступна: сервер всё равно проверит при отправке
        }).then(function () {
          email.closest('.field').classList.remove('checking');
        });
      });
    }
  });
})();
