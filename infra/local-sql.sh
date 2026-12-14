#!/bin/sh
set -eu

project_dir=$(CDPATH='' cd -- "$(dirname -- "$0")/.." && pwd)
xampp_dir=${XAMPP_DIR:-/Applications/XAMPP/xamppfiles}
local_dir="$project_dir/.local-sql"
socket_dir="/tmp/libraloan-sql-$(id -u)"
umask 077

case "${1:-}" in
    database)
        mkdir -p "$socket_dir"
        exec "$xampp_dir/sbin/mariadbd" --no-defaults --basedir="$xampp_dir" \
            --datadir="$local_dir/data" --bind-address=127.0.0.1 --port=3307 \
            --socket="$socket_dir/mysql.sock" --pid-file="$local_dir/mariadb.pid"
        ;;
    phpmyadmin)
        if [ ! -f "$local_dir/phpmyadmin/config.libra-ready" ]; then
            mkdir -p "$local_dir/phpmyadmin"
            rsync -r --exclude=/tmp --exclude=/config.inc.php "$xampp_dir/phpmyadmin/" "$local_dir/phpmyadmin/"
            php -r '
            $config = "<?php\n"
                . "\$cfg[\x27blowfish_secret\x27] = " . var_export(bin2hex(random_bytes(16)), true) . ";\n"
                . "\$cfg[\x27Servers\x27][1] = [\x27auth_type\x27 => \x27cookie\x27, \x27host\x27 => \x27127.0.0.1\x27, \x27port\x27 => \x273307\x27, \x27AllowNoPassword\x27 => false];\n";
            file_put_contents($argv[1], $config);
            ' "$local_dir/phpmyadmin/config.inc.php"
            touch "$local_dir/phpmyadmin/config.libra-ready"
        fi
        exec "$xampp_dir/bin/php" -S 127.0.0.1:8082 -t "$local_dir/phpmyadmin"
        ;;
    *)
        printf 'Usage: %s database|phpmyadmin\n' "$0" >&2
        exit 2
        ;;
esac
