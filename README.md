# Аутентификация на чистом PHP

JSON API и минимальный браузерный клиент без фреймворков, ORM и внешних PHP-зависимостей. Целевая СУБД — MySQL 8, для локального запуска без MySQL предусмотрен fallback на SQLite.

## Быстрый запуск через Docker

```bash
docker compose up --build
```

После старта приложение доступно на `http://localhost:8080`. Контейнер приложения сам применяет миграции и запускает встроенный PHP-сервер. MySQL хранит данные в volume `db_data`.

Остановка и удаление данных БД при необходимости:

```bash
docker compose down
docker compose down -v
```

## Локальный запуск

Требуется PHP 8.2+ с `pdo_mysql` (или `pdo_sqlite` для fallback-проверки).

### MySQL

```bash
DB_DRIVER=mysql \
DB_HOST=127.0.0.1 \
DB_PORT=3306 \
DB_DATABASE=askona_auth \
DB_USERNAME=askona \
DB_PASSWORD=askona_dev_password \
php migrate.php

DB_DRIVER=mysql \
DB_HOST=127.0.0.1 \
DB_PORT=3306 \
DB_DATABASE=askona_auth \
DB_USERNAME=askona \
DB_PASSWORD=askona_dev_password \
php -S 127.0.0.1:8080 -t public public/index.php
```

### SQLite fallback

SQLite используется только для локальной проверки без MySQL. Основные миграции написаны для MySQL; `migrate.php` при `DB_DRIVER=sqlite` выполняет небольшую адаптацию DDL.

```bash
DB_DRIVER=sqlite php migrate.php
DB_DRIVER=sqlite php -S 127.0.0.1:8080 -t public public/index.php
```

Если расширение установлено, но не включено в `php.ini`, его можно подключить только для команды:

```bash
DB_DRIVER=sqlite php -d extension=pdo_sqlite migrate.php
DB_DRIVER=sqlite php -d extension=pdo_sqlite -S 127.0.0.1:8080 -t public public/index.php
```

## Настройки окружения

| Переменная | Значение по умолчанию | Назначение |
|---|---:|---|
| `DB_DRIVER` | `mysql` | `mysql` или `sqlite` |
| `DB_HOST` | `127.0.0.1` | хост MySQL |
| `DB_PORT` | `3306` | порт MySQL |
| `DB_DATABASE` | `askona_auth` | имя БД MySQL |
| `DB_USERNAME` | `askona` | пользователь MySQL |
| `DB_PASSWORD` | `askona_dev_password` | пароль MySQL для локального окружения |
| `DB_SQLITE_DATABASE` | `var/app.sqlite` | файл SQLite |
| `SESSION_SECURE` | `false` | выставлять session-cookie только по HTTPS |

Для боевого HTTPS-окружения `SESSION_SECURE` нужно установить в `true`. Значение `false` по умолчанию выбрано осознанно для `localhost`, иначе браузер не отправил бы Secure-cookie по HTTP.

## Архитектура

```text
public/index.php
  -> Router
  -> middleware pipeline
  -> Controllers
  -> Services
  -> Repositories
  -> Database (обёртка над PDO)
```

- `public/index.php` — единственная точка входа и место сборки зависимостей.
- `src/Routing` — простой роутер и middleware pipeline.
- `src/Http` — value-объекты запроса/ответа и типизированное API-исключение.
- `src/Controller` — тонкие контроллеры API и выдача клиентских страниц.
- `src/Service` — аутентификация, сессии, CSRF, токены форм, rate limiting.
- `src/Repository` — SQL-операции над пользователями и таблицами ограничений.
- `src/Database` — фабрика подключения и обёртка над PDO.
- `migrations/*.sql` — версионируемые миграции; `migrate.php` применяет каждый файл один раз.

Паттерны использованы только там, где они решают конкретную задачу: Front Controller для единой точки входа, middleware pipeline для сквозных проверок, Repository для изоляции SQL. Дополнительные слои и интерфейсы «на вырост» не вводились.

## Почему без Composer

В проекте нет внешних библиотек: PSR-интерфейсы не нужны, потому что собственные middleware имеют один внутренний контракт. Поэтому Composer здесь не добавил бы ценности, но добавил бы лишний каталог, lock-файл и цепочку поставки зависимостей. Автозагрузка реализована в `src/autoload.php` по PSR-4 для пространства имён `App\`.

## Модель безопасности

- **CSRF:** synchronizer token в серверной сессии. Все мутирующие эндпоинты (`POST`, `PATCH`, включая logout) требуют заголовок `X-CSRF-Token` или поле `_csrf`. Session-cookie имеет `HttpOnly` и `SameSite=Lax`.
- **Session fixation:** `session_regenerate_id(true)` выполняется при входе и при смене пароля. `session.use_strict_mode=1`.
- **Инвалидация сессий:** у пользователя есть `session_version`. При смене пароля версия увеличивается; текущая сессия получает новую версию, остальные становятся недействительными.
- **Пароли:** `password_hash(PASSWORD_DEFAULT)`, `password_verify`, прозрачный rehash через `password_needs_rehash` при входе. Политика: минимум 8 символов, заглавная и строчная буквы, цифра, спецсимвол, максимум 72 байта.
- **Уникальность email:** `UNIQUE` на уровне БД и обработка duplicate key. Это закрывает race condition в отличие от последовательности SELECT + INSERT.
- **Rate limiting входа:** неудачи записываются в `login_attempts` по паре IP + email. После 5 неудач применяется прогрессивный backoff с ответом 429 и `Retry-After`; успешный вход очищает счётчик.
- **Throttle регистрации:** не более 10 обращений к регистрации с одного IP за 10 минут.
- **Time-trap форм:** `GET /api/form-token` выдаёт подписанный HMAC токен с timestamp и nonce. Токен привязан к сессии, одноразовый, живёт 15 минут; отправка быстрее 2 секунд отклоняется.
- **Honeypot:** поле `website` не используется нормальным клиентом. Если оно заполнено, сервер не изменяет данные и возвращает имитацию успеха.
- **SQLi:** все обращения к БД идут через prepared statements. SQL не собирается из пользовательского ввода; PATCH обновляет только явно разрешённые поля `name` и `email`.
- **XSS:** API всегда отвечает `application/json`, установлен `X-Content-Type-Options: nosniff`. В клиенте данные выводятся через `textContent`, без `innerHTML`.
- **Заголовки:** `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer`, CSP без inline scripts/styles, `Permissions-Policy`, `Cache-Control: no-store`.
- **Ошибки:** единый JSON-конверт `{error: {code, message, fields?}}`; stack traces наружу не возвращаются.

Ограничение в 72 байта — осознанная граница bcrypt: алгоритм молча отбрасывает всё, что выходит за её пределы. Более длинный ввод не добавляет энтропии, но увеличивает стоимость хеширования и расширяет DoS-поверхность; точный предел убирает неоднозначность усечения. Argon2id осознанно не фиксируется сейчас: приложение использует `PASSWORD_DEFAULT`, а уже реализованный rehash через `password_needs_rehash` при входе сделает будущий переход на новый алгоритм прозрачным для существующих пользователей.

## Эндпоинты

| Метод | Путь | Назначение |
|---|---|---|
| `GET` | `/api/form-token` | выдать CSRF token и одноразовый form token |
| `POST` | `/api/register` | регистрация |
| `POST` | `/api/login` | вход |
| `POST` | `/api/logout` | выход |
| `GET` | `/api/me` | текущий профиль |
| `PATCH` | `/api/me` | частичное обновление `name`/`email` |
| `POST` | `/api/me/password` | смена пароля |

Регистрация не выполняет вход автоматически: после неё клиент переходит на форму логина. Так проще проверять оба сценария отдельно и не смешивать ответственность эндпоинтов.

### Пример ручного сценария curl

Сначала получить токены и сохранить cookies:

```bash
curl -c cookies.txt -b cookies.txt http://127.0.0.1:8080/api/form-token
```

Из ответа взять `csrf_token` и `form_token`. Form token одноразовый и должен «созреть» минимум 2 секунды:

```bash
sleep 3
curl -b cookies.txt -c cookies.txt \
  -H 'Content-Type: application/json' \
  -H 'X-CSRF-Token: <csrf_token>' \
  -d '{
    "name":"Test User",
    "email":"test@example.com",
    "password":"Passw0rd!",
    "password_confirmation":"Passw0rd!",
    "form_token":"<form_token>"
  }' \
  http://127.0.0.1:8080/api/register
```

Вход:

```bash
curl -b cookies.txt -c cookies.txt http://127.0.0.1:8080/api/form-token
sleep 3
curl -b cookies.txt -c cookies.txt \
  -H 'Content-Type: application/json' \
  -H 'X-CSRF-Token: <csrf_token>' \
  -d '{"email":"test@example.com","password":"Passw0rd!","form_token":"<form_token>"}' \
  http://127.0.0.1:8080/api/login
```

Профиль:

```bash
curl -b cookies.txt http://127.0.0.1:8080/api/me
```

Выход (form token не нужен, CSRF обязателен):

```bash
curl -b cookies.txt -c cookies.txt \
  -X POST \
  -H 'X-CSRF-Token: <csrf_token>' \
  http://127.0.0.1:8080/api/logout
```

## Браузерный клиент

В `public/` лежат минимальные страницы `/register`, `/login`, `/profile` на vanilla JS. Их задача — ручная проверка потоков. React не добавлялся: это опциональный бонус, а для текущего объёма он усложнил бы сборку и не улучшил бы безопасность ядра.

## Проверка

Синтаксис всех PHP-файлов проверен через `php -l` — ошибок нет. JavaScript проверен через `node --check`.

Фактический HTTP-прогон выполнен на PHP built-in server с SQLite fallback (в локальном окружении не было Docker/MySQL). Проверено 25 сценариев, все успешно:

- битый JSON → 400;
- слабый пароль → 422;
- мгновенная отправка формы → 422 `form_too_fast`;
- успешная регистрация → 201;
- повторный email → 409;
- throttle регистрации → 429 после серии обращений;
- отсутствующий CSRF → 403;
- `/api/me` до входа → 401;
- неверный логин → единый 401 «Неверный email или пароль»;
- успешный вход → 200;
- идентификатор сессии меняется при входе;
- `/api/me` после входа → 200;
- PATCH без CSRF → 403;
- PATCH обновляет только `name`/`email`; подброшенные `session_version`, `password_hash`, `is_admin` не изменяются;
- logout → 200, повторный `/api/me` → 401;
- две параллельные сессии работают;
- смена пароля → 200;
- идентификатор сессии меняется при смене пароля;
- текущая сессия после смены пароля остаётся валидной;
- другая сессия после смены пароля → 401;
- старый пароль больше не работает, новый работает;
- после пяти неудачных входов следующий ответ → 429;
- security headers присутствуют на клиентских страницах.

## Осознанные ограничения

- Тесты не добавлены, потому что задание явно их исключает; вместо них выполнен ручной HTTP-прогон.
- SQLite fallback предназначен только для локальной проверки. Продакшен-цель — MySQL 8.
- Rate limiting хранится в БД и подходит для одного инстанса. Для горизонтально масштабируемого продакшена естественным развитием будет in-memory store вроде Redis.
- CSP рассчитана на текущий self-contained клиент. При подключении внешних assets её нужно будет пересмотреть отдельно.
