#!/usr/bin/env bash
# Jalankan: bash start.sh   (Ctrl+C untuk berhenti)
cd "$(dirname "$0")"
# tutup server lama di port yang sama (kalau ada)
for p in 8000 8001 8002 8003 8004; do
  command -v fuser >/dev/null 2>&1 && fuser -k $p/tcp >/dev/null 2>&1
done
pids=()
for p in 8001 8002 8003 8004; do
  php -S 127.0.0.1:$p node.php >/dev/null 2>&1 &
  pids+=($!)
  echo "Cabang :$p jalan (PID $!)"
done
trap 'kill "${pids[@]}" 2>/dev/null; echo; echo "Semua server berhenti."' EXIT INT TERM
echo "Pusat  : http://127.0.0.1:8000"
php -S 127.0.0.1:8000 -t pusat
