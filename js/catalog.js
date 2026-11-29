// Каталог услуг: поиск, фильтр, сортировка и пагинация без перезагрузки страницы (AJAX + JSON).
(function () {
  'use strict';

  var form = document.getElementById('catalog-form');
  if (!form) return;
  var grid = document.getElementById('catalog-grid');
  var pages = document.getElementById('catalog-pages');
  var count = document.getElementById('catalog-count');
  var empty = document.getElementById('catalog-empty');
  var loading = document.getElementById('catalog-loading');
  var controller = null;
  var timer = null;

  function el(tag, className, text) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text; // textContent: данные не превращаются в HTML (защита от XSS)
    return node;
  }

  // карточка услуги — та же разметка, что в partials/service_card.php
  function card(s) {
    var article = el('article', 'card ' + s.cat);
    var img = el('img', 'card-img');
    img.src = s.image;
    img.alt = s.name;
    img.loading = 'lazy';
    var body = el('div', 'card-body');
    body.appendChild(el('span', 'tag', s.category));
    body.appendChild(el('h3', '', s.name));
    body.appendChild(el('p', 'meta', s.duration + ' min' + (s.masters ? ' · ' + s.masters : '')));
    var stars = el('p', 'stars', s.stars);
    if (s.reviews) stars.appendChild(el('span', 'meta', ' (' + s.reviews + ')'));
    body.appendChild(stars);
    body.appendChild(el('p', 'price', 'from ' + s.price));
    var link = el('a', 'btn btn-small', 'Details');
    link.href = 'details.php?id=' + s.id;
    body.appendChild(link);
    article.appendChild(img);
    article.appendChild(body);
    return article;
  }

  function params(page) {
    var data = new URLSearchParams();
    ['q', 'cat', 'max', 'sort'].forEach(function (name) {
      var value = form.elements[name].value.trim();
      if (value && !(name === 'sort' && value === 'popular')) data.set(name, value);
    });
    if (page > 1) data.set('page', page);
    return data;
  }

  function renderPages(current, total) {
    pages.innerHTML = '';
    if (total < 2) return;
    for (var p = 1; p <= total; p++) {
      var a = el('a', p === current ? 'active' : '', String(p));
      a.href = 'services.php?' + params(p).toString();
      a.setAttribute('data-page', p);
      if (p === current) a.setAttribute('aria-current', 'page');
      pages.appendChild(a);
    }
  }

  function load(page) {
    if (controller) controller.abort(); // отменяем предыдущий запрос, если пользователь продолжает печатать
    controller = new AbortController();
    var query = params(page).toString();
    loading.hidden = false;
    grid.classList.add('saving');

    Bloom.api('api/services.php?' + query, { signal: controller.signal }).then(function (data) {
      grid.innerHTML = '';
      data.items.forEach(function (s) { grid.appendChild(card(s)); });
      count.textContent = data.total + (data.total === 1 ? ' service' : ' services') + ' found';
      empty.hidden = data.total > 0;
      renderPages(data.page, data.pages);
      history.replaceState(null, '', 'services.php' + (query ? '?' + query : ''));
    }).catch(function (error) {
      if (error.name === 'AbortError') return;
      Bloom.toast(error.message, true);
    }).then(function () {
      loading.hidden = true;
      grid.classList.remove('saving');
    });
  }

  // поиск при вводе (с небольшой задержкой), фильтры — сразу
  form.elements.q.addEventListener('input', function () {
    clearTimeout(timer);
    timer = setTimeout(function () { load(1); }, 300);
  });
  form.addEventListener('change', function (event) {
    if (event.target.tagName === 'SELECT') load(1);
  });
  form.addEventListener('submit', function (event) {
    event.preventDefault();
    clearTimeout(timer);
    load(1);
  });
  pages.addEventListener('click', function (event) {
    var link = event.target.closest('a[data-page]');
    if (!link) return;
    event.preventDefault();
    load(Number(link.getAttribute('data-page')));
    form.scrollIntoView({ behavior: 'smooth' });
  });
})();
