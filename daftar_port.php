<?php
/** Dipakai start.sh dan start.bat: cetak semua port cabang (bawaan + tambahan), satu per baris. */
require __DIR__ . '/config.php';
foreach (array_keys(NODES) as $p) {
    echo $p, PHP_EOL;
}
