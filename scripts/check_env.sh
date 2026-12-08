#!/usr/bin/env bash
# Проверка запуска среды: проверка PHP/SQLite + запуск встроенного сервера и запрос /health.
# Запуск: bash scripts/check_env.sh [порт]
set -u
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
PORT="${1:-8080}"

php "$ROOT/scripts/check_env.php" || exit 1

php -S "127.0.0.1:${PORT}" -t "$ROOT/public" "$ROOT/public/index.php" >/dev/null 2>&1 &
SERVER_PID=$!
trap 'kill "$SERVER_PID" 2>/dev/null' EXIT
sleep 1

CODE="$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:${PORT}/health")"
BODY="$(curl -s "http://127.0.0.1:${PORT}/health")"
echo "[curl] GET /health -> HTTP ${CODE}: ${BODY}"
[ "$CODE" = "200" ] && echo "ИТОГ: сервер запускается, адрес http://127.0.0.1:${PORT}/" || { echo "ИТОГ: сервер не отвечает"; exit 1; }
