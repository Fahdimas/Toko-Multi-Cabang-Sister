#!/usr/bin/env bash
# Jalankan: bash start.sh   (Ctrl+C untuk berhenti)
cd "$(dirname "$0")"
# daftar cabang (bawaan + tambahan) dibaca dari config.php lewat daftar_port.php
PORTS=$(php daftar_port.php)
# tutup server lama di port yang sama (kalau ada)
for p in 8000 $PORTS; do
  command -v fuser >/dev/null 2>&1 && fuser -k $p/tcp >/dev/null 2>&1
done
pids=()
for p in $PORTS; do
  php -S 127.0.0.1:$p node.php >/dev/null 2>&1 &
  pids+=($!)
  echo "Cabang :$p jalan (PID $!)"
done
trap 'kill "${pids[@]}" 2>/dev/null; echo; echo "Semua server berhenti."' EXIT INT TERM
echo "Pusat  : http://127.0.0.1:8000"
php -S 127.0.0.1:8000 -t pusat