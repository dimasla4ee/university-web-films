#!/usr/bin/env bash
# Демонстрационные вызовы API с сохранением фактических ответов (для отчёта).
# Запуск: bash tests/demo-api.sh [baseUrl]
set -u
BASE="${1:-http://127.0.0.1:8080}"
JAR=$(mktemp)
OUT=results/api-demo.txt
mkdir -p results
: > "$OUT"

log() { echo "$@" | tee -a "$OUT"; }
call() { # method path [json] [extra-header]
    local method="$1" path="$2" body="${3:-}" hdr="${4:-}"
    log ""
    log "\$ curl -X $method $BASE$path"
    local args=(-s -o /tmp/body.txt -D /tmp/head.txt -X "$method" "$BASE$path" -b "$JAR" -c "$JAR")
    [ -n "$body" ] && args+=(-H "Content-Type: application/json" -d "$body")
    [ -n "$hdr" ] && args+=(-H "$hdr")
    curl "${args[@]}"
    local status
    status=$(head -1 /tmp/head.txt | tr -d '\r')
    log "$status"
    grep -i -E "^(etag|retry-after|location|x-request-id):" /tmp/head.txt | tr -d '\r' | sed 's/^/  /' | tee -a "$OUT"
    head -c 500 /tmp/body.txt | tee -a "$OUT"
    log ""
}

log "# Демонстрация работы API (фактические ответы)"
log "Дата: $(date '+%d.%m.%Y %H:%M')"
log "Base URL: $BASE"

log ""
log "## 1. Публичный каталог (200), пагинация"
call GET "/api/v1/movies?per_page=2&sort=rating&direction=desc"

log ""
log "## 2. Негативный сценарий: per_page > 50 (422)"
call GET "/api/v1/movies?per_page=51"

log ""
log "## 3. Негативный сценарий: недопустимое поле сортировки (422)"
call GET "/api/v1/movies?sort=password_hash"

log ""
log "## 4. SQL-инъекция в поиске: запрос не падает и не возвращает данные (200, пусто)"
call GET "/api/v1/movies?search=%27%20OR%201%3D1%20--"

log ""
log "## 5. Вход пользователя (200): cookie сессии + CSRF-токен"
call POST "/api/v1/auth/login" '{"email":"anna@filmoteka.test","password":"Password123!"}'
CSRF=$(grep -o '"token":"[a-f0-9]*"' /tmp/body.txt | head -1 | sed 's/.*:"//;s/"//')
log "CSRF-токен: ${CSRF:0:16}…"

log ""
log "## 6. Создание комментария без CSRF-токена (403)"
call POST "/api/v1/movies/1/comments" '{"body":"Комментарий без CSRF"}'

log ""
log "## 7. Создание комментария с CSRF-токеном (201)"
call POST "/api/v1/movies/1/comments" '{"body":"Комментарий с корректным CSRF-токеном"}' "X-CSRF-Token: $CSRF"
COMMENT_ID=$(grep -o '"id":[0-9]*' /tmp/body.txt | head -1 | sed 's/.*://')

log ""
log "## 8. Негативный сценарий: чужой комментарий (IDOR, 403)"
call PATCH "/api/v1/comments/1" '{"body":"Попытка изменить чужой комментарий"}' "X-CSRF-Token: $CSRF"

log ""
log "## 9. Удаление своего комментария (204, тело отсутствует)"
call DELETE "/api/v1/comments/$COMMENT_ID" "" "X-CSRF-Token: $CSRF"

log ""
log "## 10. Негативный сценарий: комментарий без авторизации (401)"
curl -s -X POST "$BASE/api/v1/movies/1/comments" -H "Content-Type: application/json" \
    -d '{"body":"Без авторизации"}' -o /tmp/body.txt -w "%{http_code}\n" | tee -a "$OUT"
head -c 400 /tmp/body.txt | tee -a "$OUT"; log ""

log ""
log "## 11. Ограничение попыток входа: 6 неверных паролей подряд (429)"
for i in 1 2 3 4 5 6; do
    code=$(curl -s -o /tmp/body.txt -w "%{http_code}" -X POST "$BASE/api/v1/auth/login" \
        -H "Content-Type: application/json" -d '{"email":"brute@filmoteka.test","password":"wrong-pass"}')
    log "  попытка $i → HTTP $code"
    if [ "$code" = "429" ]; then
        log "  тело ответа: $(head -c 300 /tmp/body.txt)"
        break
    fi
done

log ""
log "## 12. Условный GET по ETag (304)"
ETAG=$(curl -s -D - -o /dev/null "$BASE/api/v1/movies?per_page=2" | grep -i '^etag:' | tr -d '\r' | sed 's/[Ee][Tt][Aa][Gg]: //')
log "ETag каталога: $ETAG"
rm -f /tmp/body.txt
curl -s -D /tmp/head.txt -o /tmp/body.txt -H "If-None-Match: $ETAG" "$BASE/api/v1/movies?per_page=2"
log "$(head -1 /tmp/head.txt | tr -d '\r')"
log "  размер тела: $([ -f /tmp/body.txt ] && wc -c < /tmp/body.txt || echo 0) байт"

rm -f "$JAR"
log ""
log "Готово. Результаты сохранены в $OUT"
