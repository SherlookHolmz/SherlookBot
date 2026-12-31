#!/usr/bin/env bash
set -euo pipefail
umask 077
cd "$(dirname "$0")"
[[ $EUID -eq 0 ]] || { echo "Run as root on Debian/Ubuntu with Apache and PHP installed."; exit 1; }
for tool in php composer tar; do command -v "$tool" >/dev/null || { echo "Missing $tool"; exit 1; }; done
php -r 'foreach(["pdo_mysql","curl","mbstring","gd","bcmath","zip"] as $e) if(!extension_loaded($e)){fwrite(STDERR,"Missing PHP extension: $e\n");exit(1);}'
read -r -p "New application directory [/var/www/html/sherlockbot]: " target
target=${target:-/var/www/html/sherlockbot}
[[ "$target" =~ ^/var/www/html/[a-zA-Z0-9_-]+$ && ! -e "$target" ]] || { echo "Use a new directory directly under /var/www/html."; exit 1; }
read -r -p "Existing empty database name: " db
read -r -p "Database host [localhost]: " host
read -r -p "Database user: " dbuser
read -rs -p "Database password: " dbpass; echo
read -rs -p "Telegram bot token: " token; echo
read -r -p "Administrator Telegram ID: " admin
read -r -p "HTTPS domain (without scheme): " domain
read -r -p "Bot username (without @): " username
[[ "$db" =~ ^[a-zA-Z0-9_]+$ && "$admin" =~ ^[0-9]+$ && "$domain" =~ ^[a-zA-Z0-9.-]+$ && "$username" =~ ^[a-zA-Z0-9_]+$ && -n "$token" && -n "$dbpass" && -n "$dbuser" ]] || { echo "Invalid input."; exit 1; }
export SH_DB="$db" SH_HOST="${host:-localhost}" SH_USER="$dbuser" SH_PASS="$dbpass" SH_TOKEN="$token" SH_ADMIN="$admin" SH_DOMAIN="$domain" SH_BOT="$username"
php -r '$p=new PDO("mysql:host=".getenv("SH_HOST").";dbname=".getenv("SH_DB").";charset=utf8mb4",getenv("SH_USER"),getenv("SH_PASS"),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]); if((int)$p->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()")->fetchColumn()!==0){fwrite(STDERR,"Database must be empty. Use the migration procedure for existing installations.\n");exit(1);}'
mkdir -p "$target"
chgrp www-data "$target"
chmod 750 "$target"
umask 022
tar --exclude='./.git' --exclude='./.env*' --exclude='./config.php' --exclude='./vendor' --exclude='./storage/*' --exclude='./vpnbot/[0-9]*' -cf - . | tar -xf - -C "$target"
cd "$target"
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
php -r '$v=["dbhost"=>"SH_HOST","dbname"=>"SH_DB","usernamedb"=>"SH_USER","passworddb"=>"SH_PASS","APIKEY"=>"SH_TOKEN","adminnumber"=>"SH_ADMIN","domainhosts"=>"SH_DOMAIN","usernamebot"=>"SH_BOT"]; $s="<?php\n";foreach($v as $k=>$e)$s.="\$$k = ".var_export(getenv($e),true).";\n";$s.='$request_exec_timeout = null;'."\n".'$pdo = new PDO("mysql:host=$dbhost;dbname=$dbname;charset=utf8mb4",$usernamedb,$passworddb,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);'."\n";file_put_contents("config.php",$s);'
unset SH_PASS SH_TOKEN dbpass token
rm -rf install
mkdir -p storage lang/override
chown root:www-data config.php
chmod 640 config.php
chown -R www-data:www-data storage cronbot vpnbot lang/override
read -rs -p "New panel password (at least 12 characters): " panelpass; echo
[[ $(printf %s "$panelpass" | wc -c) -ge 12 ]] || { echo "Password too short."; exit 1; }
export SH_PANEL_PASS="$panelpass"
php -r 'define("SHERLOCK_STRICT_SCHEMA",true);require "db/bootstrap.php";$s=$pdo->prepare("UPDATE admin SET password=? WHERE id_admin=? AND rule=?");$s->execute([password_hash(getenv("SH_PANEL_PASS"),PASSWORD_DEFAULT),$adminnumber,"administrator"]);if($s->rowCount()!==1)exit(1);'
unset SH_PANEL_PASS panelpass
echo "Prepared $target. Configure an HTTPS Apache virtual host with this directory as DocumentRoot."
echo "Set a strong administrator password in the web panel and configure the webhook after HTTPS is ready."
echo "Schedule /usr/bin/php $target/cronbot/run.php once per minute as www-data."
