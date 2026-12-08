#!/usr/bin/env bash
# Проверка развёртывания «с нуля»: берёт зафиксированную версию репозитория (git archive), раскладывает её в чистую
# временную папку и выполняет шаги README: создание БД, запуск сервера, проверка страниц, вход, резервная копия, тесты.
# Запуск: bash scripts/verify_deploy.sh [порт]
set -u
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
PORT="${1:-8097}"
TMP="$(mktemp -d)"
trap '{ kill "$SRV"; wait "$SRV"; } 2>/dev/null; rm -rf "$TMP"' EXIT
SRV=0; SRV2=0
git -C "$ROOT" archive HEAD | tar -x -C "$TMP"
cd "$TMP" || exit 1
echo "Версия: $(git -C "$ROOT" rev-parse --short HEAD), чистая папка: файлов $(find . -type f | wc -l)"
echo "== Шаг 1. php scripts/migrate.php --seed"
php scripts/migrate.php --seed | sed 's#/[^ ]*zakupki#…/zakupki#'
echo "== Шаг 2. php -S 127.0.0.1:${PORT} -t public public/index.php"
php -S "127.0.0.1:${PORT}" -t public public/index.php >/dev/null 2>&1 &
SRV=$!
sleep 1
B="http://127.0.0.1:${PORT}"
code() { curl -s -o /dev/null -w '%{http_code}' "$@"; }
echo "GET /health          -> $(code $B/health)"
echo "GET /                -> $(code $B/)"
echo "GET /about           -> $(code $B/about)"
echo "GET /robots.txt      -> $(code $B/robots.txt)"
echo "GET /sitemap.xml     -> $(code $B/sitemap.xml)"
echo "GET /requests (гость)-> $(code $B/requests) (ожидается 302 на /login)"
J="$TMP/cj"
TOK=$(curl -s -c "$J" -b "$J" "$B/login" | grep -o 'name="_csrf" value="[a-f0-9]*"' | head -1 | sed 's/.*value="//;s/"//')
echo "POST /login petrov   -> $(code -c "$J" -b "$J" -d "_csrf=$TOK&login=petrov&password=demo12345" "$B/login") (ожидается 303)"
echo "GET /requests (вход) -> $(code -c "$J" -b "$J" "$B/requests")"
echo "== Шаг 3. Режим демонстрации: отключён подробный вывод ошибок (APP_DEBUG=0), БД недоступна"
DB_PATH=/nonexistent/db.sqlite APP_DEBUG=0 php -S "127.0.0.1:$((PORT+1))" -t public public/index.php >/dev/null 2>&1 &
SRV2=$!
sleep 1
J2="$TMP/cj2"; B2="http://127.0.0.1:$((PORT+1))"
T2=$(curl -s -c "$J2" -b "$J2" "$B2/login" | grep -o 'name="_csrf" value="[a-f0-9]*"' | head -1 | sed 's/.*value="//;s/"//')
curl -s -c "$J2" -b "$J2" -o "$TMP/err.html" -w 'POST /login при недоступной БД -> HTTP %{http_code}\n' -d "_csrf=$T2&login=a&password=b" "$B2/login"
if grep -qiE "Exception|nonexistent|sqlite|\.php" "$TMP/err.html"; then echo "В ответе есть технические подробности: НЕУСПЕШНО"; else echo "В ответе нет исключений, путей и имён файлов: УСПЕШНО ($(grep -o '<h1>[^<]*' "$TMP/err.html" | sed 's/<h1>//'))"; fi
{ kill "$SRV2"; wait "$SRV2"; } 2>/dev/null
echo "== Шаг 4. Резервная копия и восстановление в отдельную БД"
php scripts/backup.php | sed 's#: /[^ ]*/#: …/#'
LAST=$(ls -t storage/backups/*.sqlite | head -1)
php scripts/restore.php "$LAST" --to="$TMP/storage/restored.sqlite" | sed 's#в /[^ ]*#в …/restored.sqlite#'
echo "== Шаг 5. php tests/run.php (из чистой папки)"
php tests/run.php | tail -1
