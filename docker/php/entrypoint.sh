#!/bin/sh
# Ожидание готовности БД и применение миграций.
# Скрипт идемпотентен: повторный запуск не ломает данные.
set -e

DB_HOST="${DB_HOST:-db}"
DB_PORT="${DB_PORT:-3306}"
DB_USERNAME="${DB_USERNAME:-filmoteka}"
DB_DATABASE="${DB_DATABASE:-filmoteka}"

echo "[entrypoint] ожидание БД ${DB_HOST}:${DB_PORT}..."
i=0
until php -r '
    $host = getenv("DB_HOST") ?: "db";
    $port = (int) (getenv("DB_PORT") ?: 3306);
    $user = getenv("DB_USERNAME") ?: "filmoteka";
    $pass = getenv("DB_PASSWORD") ?: "";
    $db   = getenv("DB_DATABASE") ?: "filmoteka";
    try { new PDO("mysql:host=$host;port=$port;dbname=$db", $user, $pass, [PDO::ATTR_TIMEOUT => 2]); exit(0); }
    catch (Throwable $e) { exit(1); }
'; do
    i=$((i + 1))
    if [ "$i" -ge 60 ]; then
        echo "[entrypoint] БД недоступна, выход" >&2
        exit 1
    fi
    sleep 1
done

echo "[entrypoint] БД готова, применяю миграции"
php bin/console migrate

if [ "${SEED_ON_START:-0}" = "1" ]; then
    echo "[entrypoint] сидирование демонстрационных данных"
    php bin/console seed
fi

echo "[entrypoint] запуск: $*"
exec "$@"
