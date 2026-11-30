# Bloom: сайт салона красоты

Учебный групповой проект (end-term): онлайн-запись в салон красоты.
PHP 8 + MySQL/MariaDB, HTML, CSS и чистый JavaScript без фреймворков.

## Возможности

**Клиент:**
- каталог услуг: живой поиск, фильтр по категории и цене, сортировка, пагинация без перезагрузки (AJAX + JSON);
- страница услуги с отзывами, мастера и их занятость по дням;
- регистрация (email проверяется на занятость через AJAX), вход, выход;
- онлайн-запись: свободное время мастера подгружается через `api/slots.php`. Двойная запись невозможна благодаря транзакции;
- профиль: редактирование данных и пароля, история записей с фильтром, отмена записи без перезагрузки, отзывы.

**Администратор** (`admin.php`, видно только роли `admin`):
- **Dashboard:** главные показатели, записи на сегодня и завтра, загрузка мастеров на неделю;
- **Bookings:** поиск, фильтры (статус, мастер, период), пагинация, смена статуса через AJAX, карточка записи с историей статусов, удаление;
- **Services:** CRUD услуг вместе с мастерами и пунктами «что входит» (сохранение одной транзакцией). Услуга с историей записей не удаляется, а скрывается;
- **Categories, Stylists:** CRUD с проверкой связей. Нельзя удалить категорию с услугами или скрыть мастера с будущими записями;
- **Users:** поиск, статистика клиента, смена роли, удаление. Нельзя менять свою роль или оставить сайт без администратора;
- **SQL reports** (`reports.php`): 11 отчётов, период меняется без перезагрузки (`api/reports.php`).

## Установка

Нужны PHP 7.4+ (с `mysqli`) и MySQL 5.7+ / MariaDB 10.3+. Подойдут XAMPP, MAMP или OpenServer.

1. Положите папку проекта в `htdocs` (XAMPP: `C:\xampp\htdocs\bloom`, MAMP: `/Applications/MAMP/htdocs/Bloom`).
2. Создайте базу. В phpMyAdmin на вкладке **Import** выполните по очереди `database/schema.sql` и `database/seed.sql`,
   или в терминале:
   ```
   mysql -u root -p < database/schema.sql
   mysql -u root -p < database/seed.sql
   ```
   `schema.sql` пересоздаёт базу `bloom_db` с нуля. Даты тестовых записей считаются от текущего дня,
   поэтому расписание и отчёты всегда заполнены.
3. Проверьте подключение в `config.php`. По умолчанию стоят настройки XAMPP: `root` без пароля, порт 3306.
   - **MAMP:** пароль `root`, порт `8889`. Поменяйте значения по умолчанию в `config.php`
     или задайте переменные окружения `BLOOM_DB_PASS=root`, `BLOOM_DB_HOST=127.0.0.1`, `BLOOM_DB_PORT=8889`.
   - **Хостинг:** `BLOOM_DB_HOST`, `BLOOM_DB_USER`, `BLOOM_DB_PASS`, `BLOOM_DB_NAME`, `BLOOM_DB_PORT`.
4. Откройте `http://localhost/bloom/` (MAMP: `http://localhost:8888/Bloom/`).
   Если папка называется иначе, поправьте путь `ErrorDocument` в `.htaccess`.

Без Apache можно запустить встроенный сервер PHP. Он соблюдает те же запреты, что и `.htaccess`:
```
php -S localhost:8000 router.php
```

> GitHub Pages не выполняет PHP, поэтому для развёрнутой версии нужен хостинг с PHP и MySQL.

## Тестовые аккаунты

| Email | Пароль | Роль |
|---|---|---|
| `admin@bloom.kz` | `admin123` | администратор |
| `aigerim@email.com` | `bloom123` | клиент (есть прошлые и будущие записи) |
| `timur@email.com` | `bloom123` | клиент |
| `dinara@email.com`, `arman@email.com`, `saule@email.com`, `nurlan@email.com` | `bloom123` | клиенты |

## База данных

11 связанных таблиц (InnoDB, внешние ключи, `CHECK`, `UNIQUE`, индексы), схема в `database/schema.sql`:

```
roles ─< users ─< bookings >─ services >─ categories
                     │  │         └─< service_features
                     │  └── masters ─< master_services >─ services
                     ├─< booking_history >─ booking_statuses
                     └── reviews (одна на запись)
```

- **Транзакции:** создание записи (`lib/booking.php`, блокировка мастера `FOR UPDATE`), смена статуса вместе с историей,
  сохранение услуги или мастера вместе со связями (`lib/admin.php`).
- **SQL-отчёты** (`lib/reports.php`) с открытым текстом запроса на странице:

| № | Отчёт | Приёмы SQL |
|---|---|---|
| 1 | Выручка по месяцам | `DATE_FORMAT`, `GROUP BY`, `COUNT`, `SUM`, `AVG`, `COUNT(DISTINCT)` |
| 2 | Выручка по категориям | JOIN 3 таблиц, `SUM`, подзапрос для доли от общей суммы |
| 3 | Эффективность мастеров | `LEFT JOIN` ×2, условные агрегаты, `AVG` рейтинга |
| 4 | Популярные услуги | JOIN 3 таблиц, `GROUP BY … HAVING COUNT(*) >= 2`, `MAX` |
| 5 | Услуги без записей | `LEFT JOIN … WHERE b.id IS NULL` |
| 6 | Клиенты, тратящие больше среднего | подзапрос (с вложенным подзапросом) в `HAVING` |
| 7 | Услуги дороже среднего по категории | коррелированный подзапрос |
| 8 | Загруженность по дням недели | `DAYNAME`, `DAYOFWEEK`, `TIMESTAMPDIFF`, `SUM`, `AVG` |
| 9 | Доля отмен по услугам | несколько условий, `HAVING`, сортировка по двум полям |
| 10 | Отзывы на 3★ и ниже | JOIN 5 таблиц, фильтр по оценке и дате |
| 11 | Клиенты, которых пора вернуть | `NOT EXISTS`, `DATEDIFF`, `HAVING` по дате |

Ещё запросы в приложении: каталог (`lib/catalog.php`: `LEFT JOIN`, `EXISTS`, `GROUP_CONCAT`, пагинация),
профиль (агрегаты с условием), дашборд (подзапросы в `SELECT`, загрузка мастеров).

## JSON API

| Эндпоинт | Метод | Назначение |
|---|---|---|
| `api/services.php` | GET | страница каталога (поиск, фильтры, сортировка, пагинация) |
| `api/slots.php` | GET | свободное время мастера на дату |
| `api/check_email.php` | GET | свободен ли email при регистрации |
| `api/booking_status.php` | POST (JSON + `X-CSRF-Token`) | отмена записи клиентом / смена статуса администратором |
| `api/reports.php` | GET | все SQL-отчёты за период (только администратор) |

Ответы имеют вид `{"status": "ok", …}` или `{"status": "error", "message": "…"}` с кодом 400/401/403/404/405/500.

## Безопасность

- все запросы к базе идут через prepared statements (`lib/db.php`), а `ORDER BY` выбирается только из списка в коде;
- пароли хранятся как `password_hash` (bcrypt) и проверяются через `password_verify`, сессия пересоздаётся при входе;
- весь вывод проходит через `h()` (`htmlspecialchars`), в JS данные вставляются через `textContent`;
- CSRF-токен стоит в каждой изменяющей форме и в заголовке `X-CSRF-Token` у AJAX;
- права проверяются на сервере: `require_login()` / `require_admin()`, клиент видит только свои записи (`find_booking`);
- cookie сессии `HttpOnly` и `SameSite=Lax`, заголовки `X-Frame-Options` и `nosniff`;
- папки `lib/`, `partials/`, `database/`, `tests/`, файл `config.php`, `.sql` и `.md` закрыты от браузера (`.htaccess`, `router.php`);
- ошибки базы пишутся в лог, а посетитель видит понятную страницу без технических подробностей.

## Тестирование

```
php tests/run_tests.php            # MAMP: BLOOM_DB_PASS=root BLOOM_DB_HOST=127.0.0.1 BLOOM_DB_PORT=8889 php tests/run_tests.php
```

Скрипт создаёт отдельную базу `bloom_test`, прогоняет 23 автоматических теста (бизнес-логика + HTTP-запросы к сайту
на встроенном сервере PHP) и удаляет тестовую базу. Рабочая `bloom_db` не затрагивается.
Тест-кейсы и три сценария ошибок для демонстрации описаны в [`tests/TEST_CASES.md`](tests/TEST_CASES.md).

## Структура

| Путь | Назначение |
|---|---|
| `index.php`, `services.php`, `details.php`, `masters.php`, `about.php` | публичные страницы |
| `booking.php`, `confirm.php`, `profile.php` | запись и личный кабинет (нужен вход) |
| `login.php`, `register.php`, `logout.php` | авторизация |
| `admin.php`, `admin_*.php`, `reports.php` | админ-панель (только `admin`) |
| `api/` | JSON-эндпоинты |
| `lib/` | `db.php` (MySQL), `auth.php`, `helpers.php`, `booking.php`, `catalog.php`, `admin.php`, `reports.php` |
| `partials/` | шапка, подвал, поля форм, каркас админки |
| `js/` | `app.js` (AJAX, уведомления, сортировка таблиц), `validation.js`, `catalog.js`, `booking.js`, `profile.js`, `admin.js`, `reports.js` |
| `css/style.css` | стили (адаптивная вёрстка) |
| `database/` | `schema.sql` (структура), `seed.sql` (тестовые данные) |
| `tests/` | автотесты и тест-кейсы |

## Команда

История разработки и вклад каждого участника видны в коммитах репозитория (ветки `main` и `endterm`).
