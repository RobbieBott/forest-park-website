#!/bin/bash
# Sets up the website's server: Caddy, PHP, MariaDB and WordPress. Safe to run again.
set -euo pipefail
cd /
export DEBIAN_FRONTEND=noninteractive
SITE=/opt/site WEB=/var/www/forestpark
apt() { command apt-get -y -q -o DPkg::Lock::Timeout=600 "$@"; }
wp() { sudo -u www-data -H php -d memory_limit=512M /usr/local/bin/wp --path="$WEB" "$@"; }

IP=$(curl -fsS http://169.254.169.254/metadata/v1/interfaces/public/0/ipv4/address)
LIVE=forestparkchurch.org TEMP=${IP//./-}.sslip.io
HOST=$(cat /etc/fp-host 2>/dev/null || echo "$TEMP") # fp-live puts forestparkchurch.org in there once it points here
if [ "$HOST" = "$LIVE" ]; then OTHERS="www.$LIVE, $TEMP"; else OTHERS="$LIVE, www.$LIVE"; fi
ADMIN_EMAIL=$(cat /etc/fp-admin-email 2>/dev/null || echo info@forestparkchurch.org)

timedatectl set-timezone America/Chicago
if [[ $(swapon --show) != */swapfile* ]]; then
	fallocate -l 2G /swapfile && chmod 600 /swapfile && mkswap /swapfile && swapon /swapfile
	grep -q /swapfile /etc/fstab || echo '/swapfile none swap sw 0 0' >> /etc/fstab
	echo 'vm.swappiness=10' > /etc/sysctl.d/60-swap.conf && sysctl -q -p /etc/sysctl.d/60-swap.conf
fi

apt update
apt install caddy mariadb-server php8.3-{fpm,mysql,xml,mbstring,curl,gd,zip,intl} unattended-upgrades ufw rsync sudo
ufw allow OpenSSH && ufw allow 80,443/tcp && ufw allow 443/udp && ufw --force enable

cat > /etc/mysql/mariadb.conf.d/60-small.cnf <<'X'
[mysqld]
innodb_buffer_pool_size = 128M
performance_schema = OFF
max_connections = 40
X
cat > /etc/php/8.3/fpm/conf.d/60-site.ini <<'X'
memory_limit = 256M
upload_max_filesize = 64M
post_max_size = 64M
expose_php = Off
X
sed -i 's/^pm = .*/pm = ondemand/; s/^pm.max_children = .*/pm.max_children = 8/' /etc/php/8.3/fpm/pool.d/www.conf
systemctl restart mariadb php8.3-fpm

if [ ! -x /usr/local/bin/wp ]; then
	curl -fsSL --retry 3 -o /tmp/wp.phar https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar
	php /tmp/wp.phar --allow-root --version
	install -m 755 /tmp/wp.phar /usr/local/bin/wp
fi
mkdir -p "$WEB" && chown www-data:www-data "$WEB" /var/www
if ! wp core is-installed 2>/dev/null; then
	[ -f "$WEB/wp-load.php" ] || wp core download
	PASS=$(openssl rand -hex 24)
	mysql -e "CREATE DATABASE IF NOT EXISTS forestpark CHARACTER SET utf8mb4; CREATE OR REPLACE USER forestpark@localhost IDENTIFIED BY '$PASS'; GRANT ALL ON forestpark.* TO forestpark@localhost;"
	wp config create --force --dbname=forestpark --dbuser=forestpark --dbpass="$PASS" --extra-php >/dev/null <<'X'
define('DISALLOW_FILE_EDIT', true);
define('WP_AUTO_UPDATE_CORE', 'minor');
define('DISABLE_WP_CRON', true);
define('FORCE_SSL_ADMIN', true);
X
	chmod 640 "$WEB/wp-config.php"
	# nobody sees this password: people set their own with fp-password
	wp core install --url="https://$HOST" --title='Forest Park Church of Christ' --admin_user=robbie --admin_email="$ADMIN_EMAIL" --admin_password="$(openssl rand -hex 24)" --skip-email
	wp option update blog_public 0 # hidden from search engines until it takes over
	wp option update timezone_string America/Chicago
	wp option update blogdescription ''
	wp option update default_comment_status closed
	wp rewrite structure '/%postname%/'
	wp plugin delete akismet hello 2>/dev/null || true
fi
OLD=$(wp option get home)
if [ "$OLD" != "https://$HOST" ]; then
	wp eval-file "$SITE/server/move.php" "$OLD" "https://$HOST"
	if [ "$HOST" = "$LIVE" ]; then wp option update blog_public 1; fi # search engines may come in now
fi

cat > /etc/caddy/Caddyfile <<X
{
	on_demand_tls {
		ask http://127.0.0.1:9123
	}
}
# Which other names may get a certificate, the first time someone comes in by one
http://127.0.0.1:9123 {
	bind 127.0.0.1
	@ours query domain=$LIVE domain=www.$LIVE domain=$TEMP
	respond @ours "yes" 200
	respond "no" 403
}
http://$IP {
	redir https://$HOST{uri} 302
}
$OTHERS {
	tls {
		on_demand
	}
	redir https://$HOST{uri} 302
}
$HOST {
	root * $WEB
	encode zstd gzip
	@no {
		path /xmlrpc.php /wp-config.php /readme.html /license.txt /wp-admin/install.php /.git* /.env*
	}
	respond @no 404
	@nophp path_regexp ^/wp-content/uploads/.*\.php
	respond @nophp 404
	@files path *.css *.js *.woff2 *.jpg *.jpeg *.png *.webp *.svg
	header @files Cache-Control "public, max-age=2592000"
	header X-Content-Type-Options nosniff
	header Referrer-Policy strict-origin-when-cross-origin
	header Strict-Transport-Security "max-age=31536000"
	php_fastcgi unix//run/php/php8.3-fpm.sock
	file_server
}
X
caddy validate --adapter caddyfile --config /etc/caddy/Caddyfile
systemctl reload caddy || systemctl restart caddy

install -m 755 "$SITE/server/fp-deploy" "$SITE/server/fp-password" "$SITE/server/fp-backup" "$SITE/server/fp-live" /usr/local/bin/
cat > /etc/cron.d/forest-park <<'X'
*/2 * * * * root flock -n /run/fp-deploy /usr/local/bin/fp-deploy >> /var/log/fp-deploy.log 2>&1
*/2 * * * * root flock -n /run/fp-live /usr/local/bin/fp-live >> /var/log/fp-live.log 2>&1
*/5 * * * * www-data php /var/www/forestpark/wp-cron.php >/dev/null 2>&1
40 3 * * * root /usr/local/bin/fp-backup
X
flock /run/fp-deploy /usr/local/bin/fp-deploy --now # the lock keeps the two-minute check from starting a second copy
echo "ready at https://$HOST"
