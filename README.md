# DepGuard

Веб-приложение для мониторинга уязвимостей в зависимостях PHP- и JS-проектов.
Загружаешь `composer.lock` или `package-lock.json` — приложение разбирает список пакетов, проверяет их по базе
[OSV.dev](https://osv.dev), считает риск-оценку проекта (A–F) и присылает письмо, если появились новые критичные уязвимости.

Курсовая работа по учебной практике.

![Дашборд](docs/screenshots/03-dashboard.png)

## Запуск

### Что нужно

| Инструмент | Версия | Зачем |
|---|---|---|
| PHP | **8.2+** (проверено на 8.3) | бэкенд, Symfony 7.4 |
| Composer | 2.x | PHP-зависимости |
| Node.js | **20.19+** или 22+ (npm идёт в комплекте) | сборка фронтенда — Vite 6, `sass` требует Node ≥ 20.19 |
| Docker | с Compose v2 (`docker compose`, не `docker-compose`) | PostgreSQL 17 и Mailpit |

PHP-расширения: `pdo_pgsql`, `intl`, `mbstring`, `openssl`, `curl`, `fileinfo` (плюс стандартные `ctype`, `iconv`, `json`).
Проверить — `php -m`. На Windows включаются раскомментированием строк `extension=...` в `php.ini`
(где он лежит — `php --ini`).

### Первый запуск

```bash
composer setup
```

Команда делает по порядку (описание — в `scripts.setup` в `composer.json`):

```bash
docker compose up -d --wait                       # PostgreSQL (5432) и Mailpit (SMTP 1025, веб 8025), ждёт готовности БД
composer install --no-interaction
npm install
npm run build
php bin/console doctrine:migrations:migrate -n
php bin/console doctrine:fixtures:load -n         # демо-данные
php bin/console app:projects:rescan --sync        # скан демо-проекта через OSV.dev, нужен интернет
```

`composer setup` можно запускать повторно, но **демо-данные при этом пересоздаются**, а всё, что вы добавили в БД, удаляется.
Если упал только последний шаг (нет сети), его можно повторить отдельно.

### Запуск

Откройте Docker Desktop и запустите в корне проекта:

```bash
composer start
```

Команда поднимает PostgreSQL и Mailpit через Docker Compose, затем запускает веб-сервер и воркер очереди для сканов и писем.
`Ctrl+C` останавливает веб-сервер и воркер. Если Windows попросит подтвердить остановку, нажмите `Y`.

Для разработки фронтенда можно в отдельном терминале держать `npm run dev` (Vite с hot reload) вместо `npm run build`.
При обновлении существующей установки примените схему командой `php bin/console doctrine:migrations:migrate -n`.

- приложение — http://127.0.0.1:8000
- Mailpit (все письма приложения) — http://localhost:8025

| Вход | Логин | Пароль |
|---|---|---|
| Пользователь | `demo@depguard.local` | `Demo-Pass-2026!` |

Остановить базу и Mailpit — `docker compose down` (данные останутся в volume; `docker compose down -v` удалит и их).

### Если что-то не запускается

- **`could not find driver`** — не включено расширение `pdo_pgsql`.
- **`Directory public does not exist`** при ручном запуске PHP — используйте `composer start`, он передаёт PHP абсолютный путь к `public`.
- **Windows и SSL.** Укажите в `php.ini` CA-бандл (https://curl.se/ca/cacert.pem), иначе запросы к OSV могут обрываться:
  ```ini
  curl.cainfo = "C:\path\to\cacert.pem"
  openssl.cafile = "C:\path\to\cacert.pem"
  ```
- **Порт 5432 занят** локальным PostgreSQL — остановите его или поменяйте порт в `compose.yaml` и `DATABASE_URL` (`.env.local`).

## Возможности

### Публичная лента уязвимостей

На главной странице без входа доступны поиск по идентификаторам OSV, CVE и GHSA, заголовкам и карточки уязвимостей.
Порядок записей определяется первым появлением в DepGuard. В карточке доступны дата публикации в OSV, описание последствий, затронутые версии и исправления, если эти сведения есть в отчёте.
В ленте используются общие данные OSV.dev без имён проектов, аккаунтов или установленных у пользователей версий зависимостей.

### Аккаунт

Регистрация с подтверждением email, вход, сброс пароля по почте, профиль и смена пароля.
Неподтверждённые и заблокированные пользователи войти не могут, попытки входа ограничены (`login_throttling`).

![Вход](docs/screenshots/02-login.png)

### Проекты и lock-файлы

Проект создаётся загрузкой lock-файла: Composer (Packagist) или npm (`lockfileVersion` 2 и 3).
Файл проверяется валидатором — размер до 5 МБ, корректный JSON, правильная структура. Зависимости сохраняются в БД,
проект видит только владелец.

![Новый проект](docs/screenshots/06-project-new.png)

### Сканирование

Скан идёт в фоне через Symfony Messenger. Пакеты отправляются в OSV.dev пачками до 1000 штук (с поддержкой пагинации),
детали уязвимостей кэшируются в БД на 7 дней. Результат сравнивается с прошлым сканом, чтобы выделить «новые» уязвимости.

Риск-оценка: `score = round(100 · (1 − e^(−S/20)))`, где `S` — сумма весов уязвимостей
(CRITICAL 10, HIGH 7, MEDIUM 4, LOW 1, UNKNOWN 2), по ней ставится буква от A до F.

На странице проекта — сводка по критичности и таблица уязвимостей с фильтром, поиском и сортировкой.
Пока идёт скан, статус обновляется сам.

![Страница проекта](docs/screenshots/04-project.png)

![Фильтр и поиск](docs/screenshots/05-project-filter.png)

### Письма

Если в скане нашлись новые уязвимости уровня CRITICAL или HIGH, владельцу уходит отчёт.
В разработке все письма попадают в Mailpit.

![Письмо-отчёт](docs/screenshots/09-report-email.png)

### Админка

Пользователи с ролью `ROLE_ADMIN` видят ссылку «Админка» после входа через `/login`. На странице `/admin/users` можно искать, редактировать, блокировать и удалять пользователей.

Чтобы назначить первого администратора после установки или обновления, выберите существующий аккаунт с подтверждённым email и выполните команду, подставив его адрес.

```bash
php bin/console app:user:grant-admin you@example.com
```

Войдите с email и паролем этого аккаунта. Затем роли других пользователей можно менять в админке.

![Админка](docs/screenshots/08-admin.png)

### JSON API

Дашборд и страница проекта — Vue-компоненты, которые ходят в API:

| Метод | Путь | Что делает |
|---|---|---|
| GET | `/api/projects` | список проектов |
| GET | `/api/projects/{id}` | карточка проекта |
| GET | `/api/projects/{id}/vulnerabilities` | уязвимости (фильтр `severity`, поиск, сортировка) |
| POST | `/api/projects/{id}/scan` | запустить пересканирование |
| GET | `/api/projects/{id}/scan-status` | статус скана |
| DELETE | `/api/projects/{id}` | удалить проект |
| GET | `/api/stats` | общая статистика по проектам |

Ошибки 401/403/404 возвращаются в JSON. Изменяющие запросы требуют CSRF-токен в заголовке `X-CSRF-Token`.

## Стек

PHP 8.2+, Symfony 7.4 LTS, Doctrine ORM + Migrations, PostgreSQL, Messenger (транспорт Doctrine), Mailer,
HttpClient, Monolog, Twig, Vite + Vue 3 + SCSS (`pentatrion/vite-bundle`), PHPUnit 11, PHPStan (level 8).

## Консольные команды

| Команда | Назначение |
|---|---|
| `php bin/console app:projects:rescan` | поставить все проекты в очередь на сканирование |
| `php bin/console app:projects:rescan -p ID` | то же для одного проекта |
| `php bin/console app:projects:rescan --sync` | просканировать сразу, без воркера, и вывести таблицу |
| `php bin/console app:user:change-password <email>` | сменить пароль пользователя |
| `php bin/console app:user:grant-admin <email>` | назначить роль администратора |
| `php bin/console messenger:failed:show` | упавшие сообщения очереди |

## Тесты

```bash
composer test       # PHPUnit: unit + functional
composer phpstan    # PHPStan level 8
composer check      # всё вместе
```

- Тестовая БД `depguard_test` создаётся автоматически в `tests/bootstrap.php`, каждый тест выполняется в транзакции
  с откатом (DAMA Doctrine Test Bundle).
- Только unit-тесты без PostgreSQL: `composer test:unit`.
- Функциональным тестам нужен собранный фронтенд (`npm run build`).
- В сеть тесты не ходят: OSV подменяется `MockHttpClient` и JSON-фикстурами из `tests/Fixtures/osv/`.

## Структура

```
src/Controller        контроллеры (Api/ — JSON API, Admin/ — админка)
src/Service           парсинг lock-файлов, клиент OSV, сканирование, риск, письма
src/Entity, Repository, Enum, Dto
src/Security          UserChecker, Voter, политика паролей
src/Message, MessageHandler, Command, EventSubscriber, Validator, Form
templates/            Twig-шаблоны и письма
assets/               Vue-компоненты, SCSS, точки входа Vite
migrations/           миграции БД
fixtures/demo/        lock-файл демо-проекта
tests/                Unit, Functional, фикстуры
```
