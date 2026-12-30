#!/usr/bin/env bash
# OpenCart shops for the end-to-end tests, on a Linux host with Docker. All containers use the host network.
#
#   shop.sh build [VERSION]   build the shop images
#   shop.sh up [VERSION]      start the shops and install OpenCart
#   shop.sh down              remove the containers, their data and the images
#
# VERSION is one of the versions in SHOPS below. Without it, the command does all of them.
# Settings: SHOP_NAME (default tm-opencart), SHOP_PORT (default 18220). MariaDB gets SHOP_PORT, the shops the next ports.
set -euo pipefail

NAME=${SHOP_NAME:-tm-opencart}
PORT=${SHOP_PORT:-18220}
ONLY=${2:-}
HERE=$(cd "$(dirname "$0")" && pwd)
# OpenCart version, port, PHP version
SHOPS=("4.1.0.4 $((PORT + 1)) 8.4" "4.0.2.3 $((PORT + 2)) 8.1" "3.0.5.1 $((PORT + 3)) 8.1" "3.0.3.9 $((PORT + 4)) 7.4")

each() {
	local shop
	for shop in "${SHOPS[@]}"; do
		[ -z "$ONLY" ] || [ "$ONLY" = "${shop%% *}" ] || continue
		# shellcheck disable=SC2086
		"$1" $shop
	done
}

build() {
	docker build -q --network host --label fleet=1 -t "$NAME:$1" --build-arg "OPENCART=$1" --build-arg "PHP=$3" "$HERE" >/dev/null
	echo "built $1"
}

start() {
	docker rm -fv "$NAME-$1" >/dev/null 2>&1 || true
	local db=oc_${1//./}
	sql "drop database if exists $db; create database $db"
	docker run -d --label fleet=1 --name "$NAME-$1" --network host --entrypoint bash "$NAME:$1" -c \
		"sed -i 's/^Listen 80\$/Listen 127.0.0.1:$2/' /etc/apache2/ports.conf; sed -i 's/:80>/:$2>/' /etc/apache2/sites-available/*.conf; exec apache2-foreground" >/dev/null
	docker exec -u www-data -w /var/www/html/install "$NAME-$1" php cli_install.php install --username admin --email demo@example.com \
		--password turmite-testbed-only --http_server "http://localhost:$2/" --db_driver mysqli --db_hostname 127.0.0.1 --db_username root \
		--db_password shop --db_database "$db" --db_port "$PORT" --db_prefix oc_ | tail -1
	docker exec "$NAME-$1" rm -rf /var/www/html/install
}

sql() { docker exec "$NAME-db" mariadb -h127.0.0.1 "-P$PORT" -uroot -pshop -e "$1"; }

database() {
	docker container inspect "$NAME-db" >/dev/null 2>&1 || docker run -d --label fleet=1 --name "$NAME-db" --network host --tmpfs /var/lib/mysql -e MARIADB_ROOT_PASSWORD=shop mariadb:11.4 \
		--port="$PORT" --bind-address=127.0.0.1 --innodb-flush-log-at-trx-commit=0 --sql-mode=NO_ENGINE_SUBSTITUTION >/dev/null
	for _ in $(seq 60); do
		sleep 1
		sql 'select 1' >/dev/null 2>&1 && return
	done
}

remove() {
	docker rm -fv "$NAME-$1" >/dev/null 2>&1 || true
	docker image rm "$NAME:$1" >/dev/null 2>&1 || true
}

case ${1:-} in
build) each build ;;
up)
	database
	each start
	;;
down)
	each remove
	docker rm -fv "$NAME-db" >/dev/null 2>&1 || true
	;;
*)
	sed -n '2,10p' "$0"
	exit 2
	;;
esac
