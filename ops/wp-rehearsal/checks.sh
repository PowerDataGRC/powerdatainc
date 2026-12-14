#!/usr/bin/env bash
# Local rehearsal checks (WORDPRESS-UPGRADE.md, "Checks"). Run before and after
# the upgrade; each line prints PASS or FAIL. Usage: ./checks.sh [label]
set -u
L="$(cd "$(dirname "$0")" && pwd)"
C="docker compose -f $L/compose.yaml"
set -a; [ -f "$L/.env" ] && . "$L/.env"; set +a
B=http://localhost:${WP_PORT:-8088}
J="$(mktemp -d)"; trap 'rm -rf "$J"' EXIT
fails=0
ok()   { printf 'PASS  %s\n' "$1"; }
bad()  { printf 'FAIL  %s  -- %s\n' "$1" "$2"; fails=$((fails+1)); }
chk()  { if eval "$2"; then ok "$1"; else bad "$1" "${3:-}"; fi; }
wp()   { $C run --rm -q -T cli wp "$@" 2>/dev/null; }
get()  { curl -s -o "$J/body" -w '%{http_code}' "$B$1"; }

echo "== ${1:-run} : WordPress $(wp core version) : $(date -u +%FT%TZ)"
$C exec -T wordpress sh -c ': > /var/www/html/wp-content/debug.log; chown 33:33 /var/www/html/wp-content/debug.log'

# Pages
for p in / /consulting/ /training/ /priam/ /cyber-insurance-readiness/ /articles/ \
         /articles/cybersecurity-interactive-plan-for-small-businesses/; do
  c=$(get "$p")
  chk "page $p ($c)" '[ "$c" = 200 ] && grep -q "</html>" "$J/body" && ! grep -qiE "fatal error|critical error|There has been" "$J/body"' "HTTP $c or error text"
done
cat_url=$(wp term list category --hide_empty=1 --field=url --number=1)
c=$(get "${cat_url#$B}"); chk "category page ${cat_url#$B} ($c)" '[ "$c" = 200 ]'
proj=$(wp post list --post_type=project --post_status=publish --field=url --posts_per_page=1)
if [ -n "$proj" ]; then c=$(get "${proj#$B}"); chk "project page ${proj#$B} ($c)" '[ "$c" = 200 ]'; fi

# Header and menu
get / >/dev/null
chk "header: logo and Consulting submenu" 'grep -q "custom-logo\|site-logo\|pd-logo" "$J/body" && grep -qi "sub-menu" "$J/body"'

# Retired plugins
for p in / /articles/cybersecurity-interactive-plan-for-small-businesses/; do
  get "$p" >/dev/null
  chk "no genesis-blocks / icon-block in $p" '! grep -qE "genesis-blocks|icon-block|outermost" "$J/body"'
done
chk "no content uses the retired blocks" '[ "$(wp db query "SELECT COUNT(*) FROM wp_posts WHERE post_type<>\"revision\" AND (post_content LIKE \"%<!-- wp:genesis-blocks/%\" OR post_content LIKE \"%<!-- wp:outermost/icon-block%\")" --skip-column-names)" = 0 ]'

# Articles (Pods fields, cover, rebuilt article)
art=/articles/cybersecurity-interactive-plan-for-small-businesses/
get "$art" >/dev/null
chk "rebuilt article: plan columns and 4 tip cards" 'grep -q "pd-plan-parts" "$J/body" && [ "$(grep -o "pd-tip-card" "$J/body" | wc -l)" -ge 4 ]'
latest=$(wp post list --post_type=post --post_status=publish --field=url --posts_per_page=1 --orderby=date --order=DESC)
get "${latest#$B}" >/dev/null
chk "latest article: featured image, author bio, related articles" 'grep -q "pd-article-featured-image" "$J/body" && grep -qiE "author-bio|pd-author" "$J/body" && grep -qiE "related" "$J/body"'
chk "latest article: comment form with Turnstile" 'grep -q "commentform" "$J/body" && grep -q "cf-turnstile" "$J/body"'

# Comments: Turnstile enforced on the server
pid=$(wp post list --post_type=post --post_status=publish --field=ID --posts_per_page=1 --orderby=date --order=DESC)
post_comment() { curl -s -o /dev/null -w '%{http_code}' "$B/wp-comments-post.php" \
  --data-urlencode "comment_post_ID=$pid" --data-urlencode "author=Rehearsal Test" \
  --data-urlencode "email=rehearsal@example.com" --data-urlencode "comment=Local rehearsal comment $1 $(date +%s%N)" \
  --data-urlencode "cf-turnstile-response=$2"; }
before=$(wp comment list --post_id="$pid" --status=all --format=count)
post_comment none "" >/dev/null;               n1=$(wp comment list --post_id="$pid" --status=all --format=count)
post_comment wrong "local-test:contact" >/dev/null; n2=$(wp comment list --post_id="$pid" --status=all --format=count)
post_comment good "local-test:comment" >/dev/null;  n3=$(wp comment list --post_id="$pid" --status=all --format=count)
chk "comments: missing and wrong-action tokens rejected" '[ "$n1" = "$before" ] && [ "$n2" = "$before" ]' "counts $before/$n1/$n2"
chk "comments: valid token accepted" '[ "$n3" = $((before+1)) ]' "count $before -> $n3"
wp comment list --post_id="$pid" --status=all --author_email=rehearsal@example.com --field=ID | xargs -r -I{} $C run --rm -q -T cli wp comment delete {} --force >/dev/null 2>&1

# Forms (contact, enrollment): nonces come from the page
get /consulting/ >/dev/null
cn=$(grep -o '"contactNonce":"[^"]*"' "$J/body" | cut -d'"' -f4); en=$(grep -o '"enrollNonce":"[^"]*"' "$J/body" | cut -d'"' -f4)
: > "$J/mail"; $C exec -T wordpress sh -c 'cat /var/www/html/wp-content/mail.log 2>/dev/null | wc -l' > "$J/m0"
r1=$(curl -s "$B/wp-admin/admin-ajax.php" -d action=pd_contact_form -d "nonce=$cn" -d pd_name=Rehearsal -d pd_email=rehearsal@example.com -d pd_message=Test -d "cf-turnstile-response=local-test:contact")
r2=$(curl -s "$B/wp-admin/admin-ajax.php" -d action=pd_contact_form -d "nonce=$cn" -d pd_name=Rehearsal -d pd_email=rehearsal@example.com -d pd_message=Test -d "cf-turnstile-response=local-test:enroll")
chk "contact form sends (valid token)" 'echo "$r1" | grep -q "\"success\":true"' "$r1"
chk "contact form rejects wrong action" 'echo "$r2" | grep -q "\"success\":false"' "$r2"
enr_fields=$(grep -o 'name="pd_[a-z_]*"' "$(get /training/ >/dev/null; echo "$J/body")" | sort -u | sed 's/name="\(.*\)"/-d \1=Rehearsal/' | tr '\n' ' ')
r3=$(eval curl -s "$B/wp-admin/admin-ajax.php" -d action=pd_enroll_form -d "nonce=$en" $enr_fields -d pd_email=rehearsal@example.com -d "cf-turnstile-response=local-test:enroll")
chk "enrollment form sends (valid token)" 'echo "$r3" | grep -q "\"success\":true"' "$r3"
mails=$($C exec -T wordpress sh -c 'wc -l < /var/www/html/wp-content/mail.log' 2>/dev/null)
chk "mail caught locally (not sent)" '[ "${mails:-0}" -gt "$(cat "$J/m0")" ]'

# Search
c=$(get "/?s=ransomware"); chk "search returns results ($c)" '[ "$c" = 200 ] && grep -qi "cybersecurity" "$J/body"'

# SEO (AIOSEO)
get / >/dev/null
chk "SEO: title, description, Open Graph" 'grep -q "<title>" "$J/body" && grep -q "name=\"description\"" "$J/body" && grep -q "property=\"og:title\"" "$J/body"'
c=$(curl -sL -o "$J/body" -w '%{http_code}' "$B/sitemap.xml"); chk "SEO: /sitemap.xml ($c)" '[ "$c" = 200 ] && grep -q "<sitemap\|<urlset\|xml-stylesheet" "$J/body"'
# /llms.txt is a static file AIOSEO writes into the site folder; not in the export.
echo "INFO  SEO: /llms.txt is a static file on production (check it there after the upgrade)"

# Icons
get / >/dev/null; chk "site icon tag" 'grep -q "rel=\"icon\"" "$J/body"'
c=$(curl -sL -o /dev/null -w '%{http_code}' "$B/favicon.ico"); chk "/favicon.ico ($c)" '[ "$c" = 200 ]'

# Portal (loads WordPress itself)
for p in /portal/login.php /portal/admin/index.php; do
  c=$(get "$p"); chk "portal $p ($c)" '{ [ "$c" = 200 ] || [ "$c" = 302 ]; } && ! grep -qiE "fatal error|critical error" "$J/body"'
done

# Publisher (powerdata-marketing) Test B
r=$(curl -s -u 'nobody-test:x' "$B/wp-json/wp/v2/users/me")
chk "publisher Test B: invalid_username" 'echo "$r" | grep -q invalid_username' "$r"

# Admin (logged-in cookies made by WP-CLI for the first administrator)
cookies=$(wp eval '
  $u = get_users(["role"=>"administrator","number"=>1])[0]; $exp = time()+3600;
  echo LOGGED_IN_COOKIE."=".wp_generate_auth_cookie($u->ID,$exp,"logged_in")."; ".AUTH_COOKIE."=".wp_generate_auth_cookie($u->ID,$exp,"auth");')
for p in /wp-admin/ /wp-admin/edit.php /wp-admin/edit.php?post_type=page "/wp-admin/post.php?post=161&action=edit" \
         /wp-admin/admin.php?page=pods /wp-admin/admin.php?page=aioseo-settings /wp-admin/admin.php?page=litespeed \
         /wp-admin/upload.php /wp-admin/site-health.php; do
  c=$(curl -s -o "$J/body" -w '%{http_code}' -b "$cookies" "$B$p")
  chk "admin $p ($c)" '[ "$c" = 200 ] && ! grep -qiE "fatal error|critical error|wp-die-message" "$J/body"'
done
img=$($C exec -T wordpress sh -c 'ls /var/www/html/wp-content/uploads/2026/*/*.png | head -n 1')
id=$(wp media import "$img" --porcelain)
chk "media upload (WP-CLI import of ${img##*/})" '[ -n "$id" ] && wp post delete "$id" --force >/dev/null' "import failed"

# Cache: logged-out pages are public; logged-in requests aren't marked cacheable
h=$(curl -s -D - -o /dev/null -b "$cookies" "$B/"); chk "logged-in page not publicly cacheable" '! echo "$h" | grep -qi "cache-control: public"'

# PHP errors during this run (known ones are listed in WORDPRESS-UPGRADE.md, "Known findings")
$C exec -T wordpress sh -c 'cat /var/www/html/wp-content/debug.log 2>/dev/null' > "$J/log"
grep -E "PHP (Fatal|Parse|Warning|Deprecated)" "$J/log" | sed -E 's/^\[[^]]*\] //' | sort | uniq -c | sort -rn | head -15 > "$J/errs"
chk "no PHP fatal errors" '! grep -q "PHP Fatal\|PHP Parse" "$J/log"'
if [ -s "$J/errs" ]; then echo "---- PHP warnings/deprecations (count, message):"; cat "$J/errs"; fi
echo "---- notices: $(grep -c 'PHP Notice' "$J/log")"
echo "== $fails failed"
exit $fails
