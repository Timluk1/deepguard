# DepGuard

Веб-приложение для мониторинга уязвимостей в зависимостях PHP- и JS-проектов.
Загружаешь `composer.lock` или `package-lock.json` — приложение разбирает список пакетов, проверяет их по базе
[OSV.dev](https://osv.dev), считает риск-оценку проекта (A–F) и присылает письмо, если появились новые критичные уязвимости.

Курсовая работа по учебной практике.

![Дашборд](docs/screenshots/03-dashboard.png)

## Быстрый старт

Нужны **PHP 8.2+**, **Composer**, **Node.js 20+** и **Docker** (в нём поднимаются PostgreSQL и Mailpit).

**Windows** — двойной клик или из терминала:

```bash
setup.bat
```

```bash
start.bat
```

**Linux / macOS:**

```bash
./setup.sh
```

```bash
./start.sh
```

`setup` делается один раз: поднимает контейнеры, ставит зависимости, собирает фронтенд, применяет миграции,
загружает демо-данные и сразу сканирует демо-проект. Его можно запускать повторно — демо-данные пересоздаются.
`start` запускает веб-сервер и воркер очереди и открывает:

- приложение — http://127.0.0.1:8000
- Mailpit (все письма приложения) — http://localhost:8025

| Вход | Логин | Пароль |
|---|---|---|
| Пользователь | `demo@depguard.local` | `Demo-Pass-2026!` |
| Админка `/admin/users` | `admin` | `admin123` |

Пароль администратора задаётся в начале `setup.ps1` / `setup.sh` и сохраняется хэшем в `.env.local`.

### Если что-то не запускается

- **PHP-расширения.** Нужны `pdo_pgsql`, `intl`, `mbstring`, `openssl`, `curl`, `fileinfo` — скрипт `setup` проверит их сам
  и подскажет, каких не хватает и где лежит `php.ini`.
- **Windows и SSL.** Укажите в `php.ini` CA-бандл (https://curl.se/ca/cacert.pem), иначе запросы к OSV могут обрываться:
  ```ini
  curl.cainfo = "C:\path\to\cacert.pem"
  openssl.cafile = "C:\path\to\cacert.pem"
  ```
- **Порт 5432 занят** локальным PostgreSQL — остановите его или поменяйте порт в `compose.yaml` и `DATABASE_URL` (`.env.local`).
- **Политика выполнения PowerShell** — `.bat`-файлы уже запускают скрипты с `-ExecutionPolicy Bypass`.

## Возможности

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

`/admin/users`, вход по HTTP Basic. Поиск пользователей по email, редактирование, блокировка, удаление.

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

## Ручная установка

То же, что делает `setup`, по шагам:

```bash
docker compose up -d
composer install
npm install && npm run build
php bin/console security:hash-password      # хэш → .env.local: ADMIN_PASSWORD_HASH='...' (в одинарных кавычках!)
php bin/console doctrine:migrations:migrate -n
php bin/console doctrine:fixtures:load -n
```

Запуск — в двух терминалах:

```bash
php -S 127.0.0.1:8000 -t public
```

```bash
php bin/console messenger:consume async -vv
```

Для разработки фронтенда вместо `npm run build` можно держать запущенным `npm run dev` (или `start.bat -Dev` / `./start.sh --dev`).

## Консольные команды

| Команда | Назначение |
|---|---|
| `php bin/console app:projects:rescan` | поставить все проекты в очередь на сканирование |
| `php bin/console app:projects:rescan -p ID` | то же для одного проекта |
| `php bin/console app:projects:rescan --sync` | просканировать сразу, без воркера, и вывести таблицу |
| `php bin/console app:user:change-password <email>` | сменить пароль пользователя |
| `php bin/console messenger:failed:show` | упавшие сообщения очереди |

## Тесты

```bash
composer test       # PHPUnit: unit + functional
composer phpstan    # PHPStan level 8
composer check      # всё вместе
```

- Тестовая БД `depguard_test` создаётся автоматически в `tests/bootstrap.php`, каждый тест выполняется в транзакции
  с откатом (DAMA Doctrine Test Bundle).
- Только unit-тесты без PostgreSQL: `SKIP_DB_RESET=1 vendor/bin/phpunit tests/Unit`.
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
