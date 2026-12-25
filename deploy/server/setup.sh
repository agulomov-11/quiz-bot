#!/bin/bash
# Quiz bot serverini tayyorlaydi (Ubuntu). Botni YOQMAYDI.
set -euo pipefail
export DEBIAN_FRONTEND=noninteractive NEEDRESTART_MODE=a
HOST=95-217-239-52.sslip.io
APP=/opt/quiz-bot

timedatectl set-timezone Asia/Tashkent
apt-get update -qq
apt-get install -y -qq php-cli php-fpm php-sqlite3 php-curl php-mbstring php-xml php-zip caddy git ufw sqlite3 >/tmp/apt.log 2>&1 || { tail -20 /tmp/apt.log; exit 1; }
V=$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')
echo "PHP $V, $(caddy version | cut -d' ' -f1)"

id quizbot >/dev/null 2>&1 || useradd --system --home-dir "$APP" --shell /usr/sbin/nologin quizbot
[ -d "$APP/.git" ] || git clone -q https://github.com/agulomov-11/quiz-bot.git "$APP"
mkdir -p "$APP/data/backup" "$APP/page/ovoz"

cat > /etc/php/$V/fpm/pool.d/quizbot.conf <<EOF
[quizbot]
user = quizbot
group = quizbot
listen = /run/php/quizbot.sock
listen.owner = caddy
listen.group = caddy
listen.mode = 0660
pm = dynamic
pm.max_children = 12
pm.start_servers = 3
pm.min_spare_servers = 2
pm.max_spare_servers = 5
php_admin_value[post_max_size] = 10M
php_admin_value[memory_limit] = 256M
php_admin_flag[expose_php] = off
php_admin_flag[log_errors] = on
php_admin_value[error_log] = $APP/data/api.log
EOF
rm -f /etc/php/$V/fpm/pool.d/www.conf
systemctl enable -q php$V-fpm
systemctl restart php$V-fpm

# Hamma so'rov faqat api.php ga boradi: config.php va data/ tashqariga berilmaydi
cat > /etc/caddy/Caddyfile <<EOF
$HOST {
	encode gzip
	request_body {
		max_size 10MB
	}
	rewrite * /api.php
	reverse_proxy unix//run/php/quizbot.sock {
		transport fastcgi {
			root $APP
			split .php
		}
	}
}
EOF
caddy validate --config /etc/caddy/Caddyfile --adapter caddyfile >/dev/null 2>&1 && echo "caddy sozlamasi: ok"

cat > /etc/systemd/system/quizbot.service <<EOF
[Unit]
Description=Quiz Telegram bot
After=network-online.target
Wants=network-online.target

[Service]
User=quizbot
Group=quizbot
WorkingDirectory=$APP
ExecStart=/usr/bin/php $APP/bot.php
Restart=always
RestartSec=5
NoNewPrivileges=true
ProtectSystem=full
ProtectHome=true
PrivateTmp=true

[Install]
WantedBy=multi-user.target
EOF
systemctl daemon-reload

ufw allow OpenSSH >/dev/null
ufw allow 80/tcp >/dev/null
ufw allow 443/tcp >/dev/null
ufw --force enable >/dev/null
systemctl enable -q caddy
systemctl restart caddy
echo "tayyor: $(git -C $APP log --oneline -1)"
