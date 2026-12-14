#!/usr/bin/env bash
# Builds a fresh local copy of production for an upgrade rehearsal (WORDPRESS-UPGRADE.md).
#   ops/wp-rehearsal/setup.sh
# Run versions.sh first and pull its three images (checklist step 0).
# Copies this folder's files to ~/.config/powerdatainc/local-wp/, creates .env with
# random local passwords (first run only), sets the images to match production
# (versions.sh --env), removes any previous local copy, streams the production
# database and files over SSH (nothing is written on the server), and loads them.
# The .env passwords are kept between runs.
set -euo pipefail
SRC="$(cd "$(dirname "$0")" && pwd)"
L="$HOME/.config/powerdatainc/local-wp"
SITE='~/domains/powerdatainc.com/public_html'
C="docker compose -f $L/compose.yaml"

mkdir -p "$L/data" "$L/local-mu"; chmod 700 "$L" "$L/data"
cp "$SRC/compose.yaml" "$SRC/checks.sh" "$L/"; cp "$SRC/local-mu/"* "$L/local-mu/"; chmod +x "$L/checks.sh"
if [ ! -f "$L/.env" ]; then
  ( umask 077; printf 'DB_PASSWORD=%s\nDB_ROOT_PASSWORD=%s\n' "$(openssl rand -hex 24)" "$(openssl rand -hex 24)" > "$L/.env" )
fi
# Images matching production (the same tags versions.sh checks against the permissions).
IMAGES=$("$SRC/versions.sh" --env)
sed -i '/^\(WP\|CLI\|DB\)_IMAGE=/d' "$L/.env"; echo "$IMAGES" >> "$L/.env"
echo "$IMAGES"
for img in $(echo "$IMAGES" | cut -d= -f2); do
  docker image inspect "$img" >/dev/null 2>&1 || { echo "Image $img isn't pulled yet. Pull it first: docker pull $img" >&2; exit 1; }
done
# A fresh copy every time: remove the previous containers and volumes, if any.
$C down -v 2>/dev/null || true

echo "Exporting production (streamed; nothing is written on the server)…"
( umask 077
  ssh -o BatchMode=yes pd-hostinger "cd $SITE && php -d disable_functions= \"\$(command -v wp)\" db export - --single-transaction --quiet" > "$L/data/pd-export.sql"
  ssh -o BatchMode=yes pd-hostinger "cd $SITE && tar czf - wp-content/plugins wp-content/mu-plugins wp-content/uploads wp-content/themes/genesis" > "$L/data/pd-export-files.tgz" )
tail -c 100 "$L/data/pd-export.sql" | grep -q "Dump completed" || { echo "Database export incomplete" >&2; exit 1; }
ls -lh "$L/data"

$C up -d --pull never
until curl -s -o /dev/null http://localhost:"$(grep -oP '^WP_PORT=\K.*' "$L/.env" || echo 8088)"/; do sleep 2; done
$C run --rm -q -T --user root --entrypoint sh cli -c '
  cd /var/www/html && tar xzf /data/pd-export-files.tgz &&
  chown -R 33:33 wp-content/plugins wp-content/uploads wp-content/themes/genesis &&
  find wp-content/mu-plugins -maxdepth 1 -type f ! -name zz-local-only.php -exec chown 33:33 {} + &&
  install -o 33 -g 33 -m 600 /data/pd-export.sql /var/www/html/pd-export.sql'
$C run --rm -q -T cli sh -c '
  wp db import pd-export.sql --skip-optimization && rm pd-export.sql
  HOME_URL=$(wp eval "echo WP_HOME;")
  wp search-replace https://powerdatainc.com "$HOME_URL" --all-tables --skip-columns=guid --format=count
  wp search-replace https://www.powerdatainc.com "$HOME_URL" --all-tables --skip-columns=guid --format=count
  wp search-replace "https:\/\/powerdatainc.com" "$(echo "$HOME_URL" | sed "s#/#\\\\/#g")" --all-tables --skip-columns=guid --format=count
  wp plugin delete akismet hello --quiet || true    # added by the Docker image; not on production
  wp rewrite flush
  wp core version; wp plugin list --fields=name,status,version' 2>&1 | grep -v "^Notice\|^Deprecated\|^$"
echo "Ready: run $L/checks.sh baseline"
