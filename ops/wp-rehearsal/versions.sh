#!/usr/bin/env bash
# Works out the three Docker images the local rehearsal needs from what production
# runs now, and checks them against the "docker pull" permissions in
# .claude/settings.local.json (WORDPRESS-UPGRADE.md, checklist step 0).
#
#   versions.sh          report; exits 1 if a permission is missing or an image doesn't exist
#   versions.sh --env    print WP_IMAGE=, CLI_IMAGE=, DB_IMAGE= lines (used by setup.sh)
#
# Reads production over SSH (alias pd-hostinger); changes nothing anywhere.
set -euo pipefail
REPO="$(cd "$(dirname "$0")/../.." && pwd)"
SETTINGS="$REPO/.claude/settings.local.json"

read -r WP PHP CLI DB < <(ssh -o BatchMode=yes pd-hostinger 'cd ~/domains/powerdatainc.com/public_html &&
  echo "$(wp core version)" \
       "$(php -r "echo PHP_MAJOR_VERSION.\".\".PHP_MINOR_VERSION;")" \
       "$(wp cli version | cut -d" " -f2)" \
       "$(php -d disable_functions= "$(command -v wp)" db query "SELECT VERSION()" --skip-column-names | grep -oE "^[0-9]+\.[0-9]+")"')

WP_IMAGE="wordpress:$WP-php$PHP-apache"   # the site, at production's current version
CLI_IMAGE="wordpress:cli-$CLI-php$PHP"     # WP-CLI, the version production has
DB_IMAGE="mariadb:$DB"                     # the database, production's major.minor

if [ "${1:-}" = "--env" ]; then
  printf 'WP_IMAGE=%s\nCLI_IMAGE=%s\nDB_IMAGE=%s\n' "$WP_IMAGE" "$CLI_IMAGE" "$DB_IMAGE"
  exit 0
fi

echo "Production: WordPress $WP, PHP $PHP, WP-CLI $CLI, MariaDB $DB"
echo
bad=0
for img in "$WP_IMAGE" "$CLI_IMAGE" "$DB_IMAGE"; do
  repo="${img%%:*}"; tag="${img#*:}"
  if [ "$(curl -s -o /dev/null -w '%{http_code}' "https://hub.docker.com/v2/repositories/library/$repo/tags/$tag")" = 200 ]; then
    hub="exists on Docker Hub"
  else
    hub="NOT ON DOCKER HUB: pick the nearest tag by hand"; bad=1
  fi
  if [ -f "$SETTINGS" ] && grep -qF "\"Bash(docker pull $img)\"" "$SETTINGS"; then
    perm="allowed"
  else
    perm="NOT ALLOWED"; bad=1
  fi
  printf '  %-34s %-12s %s\n' "$img" "$perm" "$hub"
done

stale=$(grep -oE '"Bash\(docker pull [^)]*\)"' "$SETTINGS" 2>/dev/null \
  | grep -vF -e "pull $WP_IMAGE)" -e "pull $CLI_IMAGE)" -e "pull $DB_IMAGE)" || true)
if [ "$bad" = 1 ] || [ -n "$stale" ]; then
  echo
  echo "In $SETTINGS, the three \"docker pull\" lines under permissions.allow should be:"
  printf '      "Bash(docker pull %s)",\n' "$WP_IMAGE" "$CLI_IMAGE" "$DB_IMAGE"
  [ -n "$stale" ] && { echo "and these are no longer needed:"; echo "$stale" | sed 's/^/      /'; }
fi
[ "$bad" = 0 ] && echo && echo "OK: all three images exist and are allowed."
exit "$bad"
