# Фильмотека — учебный киносервис

Киносервис с регистрацией, комментариями и просмотром каталога, переработанный в
сопровождаемое веб-приложение: слоистая архитектура, документированный REST API,
нормализованная БД с индексами, проверенная безопасность и контейнерная среда.

Проект выполняет практические работы № 1–5 по дисциплине «Разработка веб-приложений».

## Стек

| Компонент | Версия |
|---|---|
| PHP | 8.2+ (проверено на 8.2.27 в контейнере и 8.4.11 локально) |
| MySQL / MariaDB | MariaDB 11.4.5 |
| Composer | 2.x |
| PHPUnit | 11.5 |
| Nginx | 1.27.3-alpine |
| Docker Compose | спецификация `compose.yaml` |

Фреймворки не используются: только нативный PHP, PDO и собственные небольшие классы.

## Быстрый старт в Docker

```bash
# 1. Конфигурация
cp .env.example .env
# отредактируйте .env: DB_PASSWORD, DB_ROOT_PASSWORD, APP_KEY

# 2. Сборка и запуск
docker compose config                  # проверка синтаксиса и подстановки переменных
docker compose up -d --build          # nginx + php-fpm + mariadb
docker compose ps                     # статус и healthcheck

# 3. Приложение
open http://localhost:8080            # каталог
curl http://localhost:8080/health     # {"status":"ok"}
docker compose logs -f app            # журнал приложения и entrypoint
```

При первом запуске `app` ждёт готовности БД (см. `docker/php/entrypoint.sh`) и
применяет миграции; при `SEED_ON_START=1` дополнительно загружает демонстрационные данные.

### Учётные записи демо-данных

| E-mail | Пароль | Роль |
|---|---|---|
| admin@filmoteka.test | Password123! | admin |
| moderator@filmoteka.test | Password123! | moderator |
| anna@filmoteka.test | Password123! | user |

## Запуск без Docker (локально)

```bash
composer install
cp .env.example .env         # укажите DB_HOST=127.0.0.1, DB_USERNAME, DB_PASSWORD
php bin/console db:reset     # миграции + демо-данные
php -S 0.0.0.0:8080 -t public public/router.php
```

## Команды

| Команда | Назначение |
|---|---|
| `php bin/console migrate` | применить миграции из `database/migrations` |
| `php bin/console migrate --fresh` | пересоздать таблицы и применить миграции заново |
| `php bin/console seed` | демо-данные: 5 жанров, 20 фильмов, 10 пользователей, 30 комментариев, 20 оценок |
| `php bin/console seed --bulk=10000` | массовые данные для замеров производительности |
| `php bin/console db:reset` | полный сброс схемы и сидирование |
| `php bin/console db:check` | версия СУБД и число строк в таблицах |
| `php bin/benchmark.php` | замеры «до/после индексации» с EXPLAIN → `results/benchmark.md` |
| `php bin/concurrency-test.php` | проверка атомарности оценки при 10 параллельных запросах |
| `vendor/bin/phpunit` | все тесты (Unit + Integration) |
| `vendor/bin/phpunit --testsuite Unit` | только модульные тесты (без БД) |
| `bash tests/demo-api.sh` | демонстрационные вызовы API → `results/api-demo.txt` |

## Тесты

```bash
# Локально: используется отдельная БД DB_TEST_DATABASE (по умолчанию filmoteka_test)
vendor/bin/phpunit

# В контейнере, с отдельной тестовой БД
docker compose --profile test run --rm app_test
```

Состав: 16 модульных тестов (MovieService на InMemory-репозитории) и 48 интеграционных
(API, БД, безопасность) — всего 64 теста. Интеграционные тесты сами пересоздают схему
тестовой БД и не затрагивают рабочие данные.

## Структура проекта

```
public/            единственный web-корень: index.php, router.php, assets
src/
  Domain/          сущности и интерфейсы репозиториев (Movie, Comment, Rating, User)
  Application/     бизнес-правила: MovieService, CommentService, AuthService, Validator
  Infrastructure/  PDO-репозитории, HTTP (роутер, контроллеры, обработчик ошибок),
                   кэш, журналирование, безопасность
  Database/        сидер данных
config/            конфигурация и composition root (container.php)
database/          миграции (001 схема, 002 индексы, 003 служебные таблицы)
templates/         шаблоны HTML (экранирование через $e())
tests/             Unit, Integration, Support
docker/            Dockerfile PHP-FPM, php.ini, entrypoint, конфигурация Nginx
api/               openapi.yaml и коллекция Postman (29 сценариев)
legacy/v0/         исходная версия «до рефакторинга» (артефакт для отчёта)
results/           фактические результаты прогонов и снимки экрана
```

## API

Полная спецификация — `api/openapi.yaml`, коллекция Postman —
`api/filmoteka.postman_collection.json` (29 сценариев, включая негативные).

```bash
curl 'http://localhost:8080/api/v1/movies?per_page=5&sort=rating&direction=desc'
curl 'http://localhost:8080/api/v1/movies?search=матрица&genre=sci-fi'

# вход: cookie-сессия + CSRF-токен
curl -c cookies.txt -X POST http://localhost:8080/api/v1/auth/login \
     -H 'Content-Type: application/json' \
     -d '{"email":"anna@filmoteka.test","password":"Password123!"}'

# изменяющий запрос: cookie + X-CSRF-Token
curl -b cookies.txt -X POST http://localhost:8080/api/v1/movies/1/comments \
     -H 'Content-Type: application/json' -H "X-CSRF-Token: <token>" \
     -d '{"body":"Отличный фильм"}'
```

Коды ответов: `200, 201, 204, 304, 400, 401, 403, 404, 405, 409, 422, 429, 503`.

## Безопасность

- все SQL-запросы — подготовленные выражения (`ATTR_EMULATE_PREPARES = false`);
  сортировка и фильтры — только по белому списку;
- вывод экранируется через `htmlspecialchars(ENT_QUOTES)`, HTML в комментариях удаляется;
- CSRF-токен обязателен для POST/PATCH/DELETE при cookie-сессии;
- владение ресурсом проверяется на сервере (закрывает IDOR);
- `password_hash` / `password_verify`, регенерация ID сессии после входа;
- cookie `HttpOnly`, `SameSite=Lax`, `Secure` при HTTPS;
- загрузка постеров: MIME по содержимому, размер, `getimagesize`, случайное имя,
  хранение вне web-корня;
- ограничение попыток входа (5 за 5 минут) и публикации комментариев (10 за 5 минут);
- `display_errors = Off`, единый обработчик исключений без трассировок,
  `X-Request-Id` в ответе и журнале, фильтрация секретов в журнале;
- CSP, `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`.

## Остановка и диагностика

```bash
docker compose down                  # остановить (том с данными сохраняется)
docker compose down -v               # остановить и удалить том БД (данные пропадут)
docker compose ps                    # состояние и health
docker compose logs -f --tail=100 app
docker compose exec db mariadb -u"$DB_USERNAME" -p"$DB_PASSWORD" "$DB_DATABASE" -e 'SHOW TABLES;'
docker compose exec app php bin/console db:check
docker compose exec app sh -c 'ls -la storage/logs && tail -n 20 storage/logs/app.log'
docker compose config --quiet && echo 'конфигурация корректна'
```

Проверка недоступности служебных файлов:

```bash
for p in /.env /tests/bootstrap.php /config/config.php /storage/logs/app.log /composer.json; do
  printf '%-28s %s\n' "$p" "$(curl -s -o /dev/null -w '%{http_code}' http://localhost:8080$p)"
done
# ожидается 404 для всех путей
```

## Резервное копирование (доп. задание работы № 5)

```bash
# копия
docker compose exec -T db mariadb-dump -u"$DB_USERNAME" -p"$DB_PASSWORD" "$DB_DATABASE" | gzip > backup-$(date +%F).sql.gz

# восстановление в чистую базу
gunzip -c backup-2026-12-11.sql.gz | docker compose exec -T db mariadb -u"$DB_USERNAME" -p"$DB_PASSWORD" "$DB_DATABASE"
```
