# Upgrading WordPress on powerdatainc.com

A reusable runbook for moving production to a new WordPress version. It holds the site inventory, the link to powerdata-marketing, the decisions already made, the checklists, and the local rehearsal tooling in `ops/wp-rehearsal/`. It was distilled from the 7.1.5 → 7.2 upgrade on 2026-12-13 (see the [log](#9-upgrade-log)).

**How to use it.**
1. Open an issue in this repo titled "Upgrade WordPress to X.Y".
2. Paste the [checklist](#5-checklist) into the issue, and tick items off as they're done.
3. Record findings and decisions in the issue, not in a separate plan file.
4. When the upgrade is done:
   - add a row to the [log](#9-upgrade-log);
   - update the [inventory](#2-inventory), the [standing decisions](#4-standing-decisions) and the [known findings](#8-known-findings-and-follow-ups) where anything changed;
   - close the issue.

**Roles.** Claude Code may do the following without asking:
- research the release;
- run read-only checks on production over SSH;
- export production into the local copy, streamed so that nothing is written on the server;
- run the rehearsal.

Claude Code asks before it changes anything on production. The owner decides when production is upgraded, and either does it or tells Claude Code to go ahead.

---

## 1. Rules

- **Never put secrets in code,** in this repo or in powerdata-marketing. Server-side values live in `wp-config.php` on the server, and GitHub secrets live in GitHub. Tell the owner anything they need to set in hPanel or WP Admin.
- **Rehearse locally first,** on a fresh copy of production in Docker (`ops/wp-rehearsal/`), with the same PHP version as production. Staging is several releases behind and isn't used for this.
- **Change one thing at a time.**
  - Upgrade WordPress on its own.
  - Change PHP (hPanel) in a separate step, never during a WordPress upgrade.
  - Retire plugins in a separate step, before the upgrade.
- **Keep the upgrade free of conflicts with powerdata-marketing.** If a step would need changes in either repo that complicate or delay the upgrade, defer it and record why.
- **Use an issue for each piece of work,** so there's a record.

## 2. Inventory

Re-check these at the start of each upgrade with the commands in [7](#7-command-reference). Values as of 2026-12-13.

### 2.1 Hosting

| Item | Value |
|---|---|
| Host | Hostinger shared hosting, **LiteSpeed** web server. SSH alias `pd-hostinger` in `~/.ssh/config` |
| Site folder | `~/domains/powerdatainc.com/public_html`. Staging is in `public_html/staging` (staging.powerdatainc.com); it was on 7.1.5 on 2026-12-13 |
| WordPress | **7.2** (db version 64486) |
| PHP | **8.3** (8.3.37). Check each release's supported and recommended range |
| WP-CLI | 2.12.0, `/usr/local/bin/wp` |
| **`exec()` is disabled** | `wp db export/import/query` fail with `Call to undefined function exec()`. Use `wpx` ([7](#7-command-reference)), which turns it back on for one command without changing any server setting |
| Backups | hPanel → Websites → Backups, plus `wpx db export` |
| Automatic updates | On (the `hostinger-auto-updates` must-use plugin). No `.git` in or above either site, which would turn them off ([4](#4-standing-decisions)) |
| Database | MariaDB **12.3**, table prefix `wp_`, about 20 MB |
| Uploads | About 290 MB |

### 2.2 Plugins

| Plugin | What it does here | Depends on it | How it's tested |
|---|---|---|---|
| **All in One SEO** | Title, description and Open Graph tags; sitemap; `/llms.txt`, which it writes as a **static file** in the site folder | Theme: share-image filters, the Cyber Insurance page script | SEO checks; `/llms.txt` on production |
| **LiteSpeed Cache** | Page cache. The deploy purges it after every release (`deploy.yml`) | Deploy workflow | Admin screen locally (the local server is Apache); purge on production |
| **Pods** | Article subtitle, related articles, author bio, project fields | Theme | Article checks, Pods admin |
| **Relevanssi** | Replaces WordPress search | Search | Search check |
| Genesis Blocks | **Inactive** since 2026-12-13; nothing uses it | none | "Retired plugins" check |
| The Icon Block | **Inactive** since 2026-12-13; nothing uses it | none | as above |

**Removed** 2026-12-13: Genesis Simple Edits, Easy Google Fonts and MonsterInsights (never connected to Analytics).

**Must-use plugins and drop-ins** (`wp-content/mu-plugins`):
- **`rest-application-passwords.php`**: needed by the powerdata-marketing publisher ([3](#3-the-powerdata-marketing-connection)). **This repo is its source**; both deploys copy that one file. Never sync `mu-plugins` with `--delete`.
- **`hostinger-auto-updates.php`** and **`hostinger-preview-domain.php`**: Hostinger's own. Leave them alone.
- **`object-cache.php`**: drop-in (LiteSpeed).

### 2.3 Theme, content and portal

- **Theme:** Genesis 3.6.2 (parent, not in this repo's deploy) with the `powerdata-theme` child. It deploys from `main` (`.github/workflows/deploy.yml`).
- **Page bodies** are kept in the theme as `page-*-blocks.html`, and the one hand-built article as `article-cybersecurity-plan-blocks.html`, with WP-CLI scripts in `dev/`. Content edited only in WordPress drifts from these files.
- **Articles** come from powerdata-marketing, apart from post 161 above.
- **Client portal:** `public_html/portal/`, served at portal.powerdatainc.com and admin.powerdatainc.com.
  - It loads WordPress through `wp-load.php`, so it's **in scope** for every upgrade.
  - Its client database is SQLite, in `wp-content/pd-portal-files/`. That folder is never exported.
- **Constants the theme reads from `wp-config.php`** (names only; the values are on the server):

  | Constants | Purpose |
  |---|---|
  | `CF_TURNSTILE_SITE_KEY`, `CF_TURNSTILE_SECRET_KEY`, optional `CF_TURNSTILE_HOSTNAMES` | Turnstile |
  | `POWERDATA_BOOKINGS_URL` | Bookings buttons |
  | `SENDPULSE_SMTP_USER`, `SENDPULSE_SMTP_PASS` | Mail |
  | `COOKIE_DOMAIN` | Portal |
- **The repo's copy of WordPress core** (`public_html/wp-admin`, `wp-includes` and the root files) is stale, and the deploy never uses it. Ignore it.

## 3. The powerdata-marketing connection

powerdata-marketing ([PowerDataInc/powerdata-marketing](https://github.com/PowerDataInc/powerdata-marketing)) publishes articles to this site. **Check it before every upgrade.** If anything below has changed, open an issue there with the questions, as was done in [#108](https://github.com/PowerDataInc/powerdata-marketing/issues/108).

| Item | What to know |
|---|---|
| **How it publishes** | `scripts/publish.py`, run by its `publish.yml` workflow. It uses the REST API with an **application password**, as an **Author-role** user (the `WP_USER` secret in the `powerdata`, `priam` and `bizcaster` GitHub Environments). It sends only title, content, excerpt, slug, categories, tags, featured image and status: no Pods or AIOSEO fields |
| **What it needs on the server** | Only the must-use plugin `rest-application-passwords.php`, which hooks `application_password_is_api_request`. Check that each release keeps that filter |
| **`.htaccess`** | **No `Authorization` rule** is needed: Hostinger's LiteSpeed passes the header to PHP. The deploy overwrites `.htaccess` with this repo's copy (record 0027, [#109](https://github.com/PowerDataInc/powerdata-marketing/pull/109)) |
| **Test B** (no secrets) | `curl -s -u 'nobody-test:x' https://powerdatainc.com/wp-json/wp/v2/users/me` must answer `invalid_username`. `rest_not_logged_in` means application-password login is broken. Source: powerdata-marketing `docs/WORDPRESS-SETUP.md` |
| **Emails about application passwords** | From 7.2, WordPress emails the account when an application password is created. The publisher account's address is the owner's mailbox, so no change is needed (record 0027) |
| **Publishing during the upgrade** | Daily publishing is controlled by the `SCHEDULED_PUBLISH` variable in powerdata-marketing (off on 2026-12-13). Don't start a manual Publish run during the upgrade window, and check WP Admin → Posts → **Scheduled** for anything scheduled directly in WordPress |
| **Staging** | Publishing can't be tested on staging yet: no staging environment in `publish.yml`, no publisher user there, and the ledger must never get staging rows. The owner deferred this |
| **Repos' roles** | This repo owns the site, its theme and the must-use plugin. powerdata-marketing owns the article content and the publisher. Neither repo should need changes for a routine upgrade |

## 4. Standing decisions

| Decision | Since | Source |
|---|---|---|
| Rehearse on a local Docker copy, not on staging | 2026-12-13 | 7.2 plan |
| `.htaccess` stays as this repo has it, with no `Authorization` rule | 2026-12-13 | powerdata-marketing record 0027 |
| This repo is the source of the publisher's must-use plugin; both deploys copy it | 2026-12-13 | record 0027, #42 |
| The publisher keeps its current address (the owner's mailbox) | 2026-12-13 | #108 |
| **Never create a `.git` file or folder** in or above `public_html`: WordPress then turns off every automatic update, security releases included | 2026-12-13 | 7.2 dev notes |
| Plugins whose blocks are in content are retired by **rebuilding that content with core blocks**, then deactivating, then deleting after a few quiet days | 2026-12-13 | #36 |
| PHP version changes are separate from WordPress upgrades | 2026-12-13 | 7.2 plan |
| The Hostinger **AI option** (Hostinger Tools plugin) stays off. It would add a plugin to test, its `llms.txt` would compete with AIOSEO's, and AI edits in WordPress would drift from the repo's block files. Revisit only with a described need | 2026-12-13 | 7.2 plan |
| The Hostinger MCP server is set up at Claude Code user scope (`https://mcp.hostinger.com`, OAuth sign-in through `/mcp`), and no token is stored anywhere | 2026-12-13 | 7.2 plan |

## 5. Checklist

**Before starting:** do step 0 below first, before pasting the rest of the checklist anywhere. If it fails, stop and ask the owner to update the permissions; Claude Code doesn't edit its own permissions.

Copy this into the upgrade issue. Replace `X.Y` with the target version.

```markdown
### 0. Permissions (before anything else)
- [ ] `ops/wp-rehearsal/versions.sh` prints "OK: all three images exist and are allowed". It reads production's WordPress, PHP, WP-CLI and MariaDB versions, derives the three images, and checks each against the three `docker pull` lines in `.claude/settings.local.json`. If it doesn't print OK, the owner replaces those three lines with the ones it prints (§6)
- [ ] The other permissions in §6 are present (SSH, compose, setup.sh, checks.sh, the `~/.config/powerdatainc` folder)
- [ ] Pull the three images with exactly the commands versions.sh lists (`docker pull <image>`), one per command, so each matches its permission line

### A. Research
- [ ] Read the release post, the developer notes ("Miscellaneous developer changes", field guide) and the hosting compatibility page for X.Y
- [ ] List each change that could touch this site and its effect (table: change | effect | how verified). Look especially for changes to application passwords, REST auth, `.git`/VCS checks, PHP support, editor blocks, and anything the theme, Pods, AIOSEO or the portal use
- [ ] PHP: production's version is supported by X.Y (no PHP change in this upgrade)

### B. Production inventory (read-only, over SSH)
- [ ] WordPress and PHP versions, plugin list with versions and available updates, must-use plugins
- [ ] Each active plugin's "Tested up to" (readme.txt); note any below X.Y
- [ ] No content uses blocks from inactive or soon-retired plugins (query in WORDPRESS-UPGRADE.md §7)
- [ ] No `.git` in or above either site (`is_vcs_checkout` prints `bool(false)`)
- [ ] Test B answers `invalid_username`
- [ ] Nothing scheduled to publish during the window (WP Admin → Posts → Scheduled; powerdata-marketing `SCHEDULED_PUBLISH`)

### C. powerdata-marketing
- [ ] Re-read §3 of WORDPRESS-UPGRADE.md against the release notes; if anything affects publishing, open an issue in powerdata-marketing with the questions
- [ ] The release keeps the `application_password_is_api_request` filter

### D. Local rehearsal
- [ ] Step 0 passed today (versions.sh OK; images pulled)
- [ ] `ops/wp-rehearsal/setup.sh` (fresh copy: removes the previous one, streams a new export, writes nothing on the server)
- [ ] `checks.sh baseline`: all pass (record the count)
- [ ] Plugin updates, if any: apply one at a time, then re-run checks
- [ ] `wp core update --version=X.Y && wp core update-db`; `wp core verify-checksums`
- [ ] `checks.sh "after X.Y"`: same result as the baseline, no new PHP warnings
- [ ] Visual: `visual/shots.js` + `visual/compare.py`: no differences, or each one explained
- [ ] Rollback rehearsal: back to the old version and the pre-upgrade database, checks pass, then forward again
- [ ] Results recorded in the issue

### E. Production (owner, or Claude Code on the owner's go-ahead)
- [ ] Quiet time; nobody editing in WP Admin; no Publish run
- [ ] Backups: hPanel full backup, and `wpx db export ~/backups/pre-X.Y-$(date +%F).sql`; both non-empty
- [ ] Plugin updates first, if any, one at a time
- [ ] Core: WP Admin → Updates, or `wp core update --version=X.Y && wp core update-db`
- [ ] Purge LiteSpeed Cache (`wp litespeed-purge all`)
- [ ] Verify: `wp core version`, `wp core verify-checksums`, db up to date; pages return 200; a comment form and the contact form work; search; `/sitemap.xml` and `/llms.txt`; portal login page; Test B
- [ ] If anything breaks and can't be fixed quickly: rollback (WORDPRESS-UPGRADE.md §7)

### F. Afterwards
- [ ] Staging: upgrade it too, or record that it stays behind
- [ ] Delete the local export: `docker compose -f ~/.config/powerdatainc/local-wp/compose.yaml down -v`, then `rm -r ~/.config/powerdatainc/local-wp/data`
- [ ] Update WORDPRESS-UPGRADE.md: inventory, decisions, known findings, log row
- [ ] Optional, separately: PHP version change in hPanel, if the release recommends a newer one
```

## 6. Local rehearsal tooling (`ops/wp-rehearsal/`)

| File | What it does |
|---|---|
| `versions.sh` | **Checklist step 0.** Reads production's WordPress, PHP, WP-CLI and MariaDB versions over SSH and derives the three images: `wordpress:<WP>-php<PHP>-apache`, `wordpress:cli-<CLI>-php<PHP>` and `mariadb:<major.minor>`. For each, it reports whether Docker Hub has it and whether `.claude/settings.local.json` allows `docker pull` of exactly that tag, then prints the lines to use and any stale ones. Exits 1 on any problem. With `--env`, prints the three tags for `setup.sh`. Changes nothing |
| `setup.sh` | **One step to a fresh local copy.** It:<br>1. copies the tooling to `~/.config/powerdatainc/local-wp/`;<br>2. generates `.env` with random local database passwords on the first run;<br>3. sets the three images from `versions.sh --env`, and stops if one hasn't been pulled (it never pulls by itself);<br>4. removes the previous local copy (`down -v`);<br>5. **streams** the database (through `php -d disable_functions=`) and `plugins`, `mu-plugins`, `uploads` and the Genesis parent theme over SSH, writing nothing on the server;<br>6. imports everything and rewrites URLs to `http://localhost:8088`. |
| `compose.yaml` | MariaDB, WordPress (Apache) and WP-CLI. It mounts the **theme and portal read-only from this repo**, so the rehearsal tests the working tree. Settings: `WP_ENVIRONMENT_TYPE=local`, debug log on and display off, `WP_CACHE` off, automatic updates off, and Cloudflare's Turnstile test keys. It listens on `127.0.0.1:8088`; set `WP_PORT` in `.env` to change that |
| `local-mu/zz-local-only.php` | A local-only must-use plugin. It writes all mail to `wp-content/mail.log` instead of sending it. It also answers Turnstile verification: a token `local-test:<action>` passes for that action, and anything else fails, so the theme's action and hostname checks really run |
| `local-mu/empty.htaccess` | Masks `portal/.htaccess` locally ([8](#8-known-findings-and-follow-ups), item 4) |
| `checks.sh [label]` | The checklist as a script: 41 checks, each printing PASS or FAIL, then the PHP warnings and deprecations from `debug.log`. Run it from `~/.config/powerdatainc/local-wp/` and save the output as `results-<label>.txt` |
| `visual/shots.js`, `visual/compare.py` | Full-page screenshots of Home, the rebuilt article, Consulting and Cyber Insurance Readiness, on desktop (1350 px) and mobile (412 px), for production and the local copy, followed by a pixel comparison. Uses the Playwright install in `powerdata-theme/covers/render`, and Pillow |

**What `checks.sh` covers:**
- **Pages:** 9 public pages, including a category page; the header and menu.
- **Retired plugins:** no trace of them in pages or content.
- **Articles:** the rebuilt article; Pods fields (subtitle, author bio, related articles).
- **Comments:** a missing or wrong-action token is rejected, and a valid one accepted.
- **Forms:** contact and enrollment send; a wrong action is rejected; mail is caught.
- **Search, SEO and icons:** Relevanssi search; SEO tags and sitemap; site icons.
- **Portal:** its login and admin entry pages.
- **Publisher:** Test B.
- **Admin:** 9 screens, including the block editor on post 161, Pods, AIOSEO, LiteSpeed and Site Health; a media import.
- **Cache:** logged-in pages aren't publicly cached.
- **PHP:** no fatal errors.

**Not covered locally:** check these on production after the upgrade.
- `/llms.txt` (a static file there);
- LiteSpeed's page cache (the local server is Apache);
- real Turnstile widgets and real mail;
- portal sign-in end to end (client data isn't exported, on purpose).

**Permissions** for `.claude/settings.local.json` in this repo. That file is personal and isn't committed. The three `docker pull` lines name **exact image tags**, so they go out of date whenever production's WordPress, PHP, WP-CLI or MariaDB version changes. `versions.sh` (step 0) says which three lines are current. The tags below are those for the next upgrade from 7.2 (production on 2026-12-13):

```json
{
  "permissions": {
    "additionalDirectories": ["~/.config/powerdatainc"],
    "allow": [
      "Bash(ssh pd-hostinger:*)",
      "Bash(docker pull wordpress:7.2-php8.3-apache)",
      "Bash(docker pull wordpress:cli-2.12.0-php8.3)",
      "Bash(docker pull mariadb:12.3)",
      "Bash(docker compose -f /home/max/.config/powerdatainc/local-wp/compose.yaml:*)",
      "Bash(/home/max/codeRepo/powerdatainc/ops/wp-rehearsal/setup.sh:*)",
      "Bash(/home/max/codeRepo/powerdatainc/ops/wp-rehearsal/versions.sh:*)",
      "Bash(/home/max/.config/powerdatainc/local-wp/checks.sh:*)",
      "Read(~/.config/powerdatainc/**)",
      "Edit(~/.config/powerdatainc/**)"
    ]
  }
}
```

The local copy contains personal data (users, comments, form uploads). It stays in `~/.config/powerdatainc/local-wp/`, readable by the owner only, and is deleted after the upgrade ([5](#5-checklist), step F).

## 7. Command reference

On production (`ssh pd-hostinger`, then `cd ~/domains/powerdatainc.com/public_html`):

```bash
# WP-CLI with exec() re-enabled for one command (needed for wp db ...)
wpx() { php -d disable_functions= "$(command -v wp)" "$@"; }

# Inventory
wp core version; wp core verify-checksums; wp core update-db --dry-run
wp plugin list --fields=name,status,version,update
for p in wp-content/plugins/*/readme.txt; do echo "$p: $(grep -m1 -i '^Tested up to' "$p")"; done

# Content still using a plugin's blocks (replace the block namespace)
wpx db query "SELECT ID, post_type, post_status, post_title FROM wp_posts WHERE post_type <> 'revision' AND post_content LIKE '%<!-- wp:genesis-blocks/%'"

# VCS check: must print bool(false), here and in staging/
wp eval 'require_once ABSPATH . "wp-admin/includes/class-wp-automatic-updater.php"; var_dump( ( new WP_Automatic_Updater() )->is_vcs_checkout( ABSPATH ) );'

# Backup, upgrade, purge
mkdir -p ~/backups && wpx db export ~/backups/pre-X.Y-$(date +%F).sql
wp core update --version=X.Y && wp core update-db
wp litespeed-purge all

# Rollback
wp core update --version=<old> --force
wpx db import ~/backups/pre-X.Y-YYYY-MM-DD.sql
wp litespeed-purge all
```

In the local copy, run WP-CLI through the compose file's `cli` service:
`docker compose -f ~/.config/powerdatainc/local-wp/compose.yaml run --rm cli wp …`. `exec()` works there, so plain `wp db …` is fine.

## 8. Known findings and follow-ups

None of these blocks an upgrade. Update this list each time.

| # | Finding | Status (2026-12-13) |
|---|---|---|
| 1 | **Pods** said "Tested up to: 7.1" when 7.2 shipped, with no update available. Everything that uses Pods passed on 7.2 | Re-check each upgrade |
| 2 | The theme uses the deprecated Genesis hook `genesis_footer_creds_text` (deprecated since Genesis 3.1). It's logged on every page view and still works | Theme follow-up: move to the replacement filter |
| 3 | `_load_textdomain_just_in_time` notices from Pods and from this theme (translations loaded too early) | Harmless; theme follow-up |
| 4 | `portal/.htaccess` uses `<DirectoryMatch>`, which LiteSpeed accepts and Apache rejects. It only matters if the site ever moves to Apache | Masked in the local copy |
| 5 | **Booking buttons fall back to the question form.** Production's `wp-config.php` defines `POWERDATA_BOOKING_URL`, but the theme reads `POWERDATA_BOOKINGS_URL` | **Open.** Rename the constant on the server (owner, or Claude Code on request) |
| 6 | `/favicon.ico` returned 404 on production: there was no file, and LiteSpeed answers before WordPress can redirect it | **Fixed in #44:** the theme ships `assets/favicon.ico`, and a rule at the top of `.htaccess` serves it |
| 7 | Staging is on 7.1.5 and lacks the must-use plugin until its next deploy (push to `staging`). Test B there answers `rest_not_logged_in` | Open |
| 8 | Genesis Blocks and The Icon Block are deactivated but not deleted | Delete after a few quiet days |
| 9 | The repo's copy of WordPress core is stale and unused | Untrack it: `git rm -r --cached public_html/wp-admin public_html/wp-includes` plus the root core files |

## 9. Upgrade log

| Date | From → to | Rehearsal | Production | Notes and links |
|---|---|---|---|---|
| 2026-12-13 | 7.1.5 → **7.2** | 41/41 checks pass before and after; 8 of 8 screenshots pixel-identical; rollback rehearsed | Upgraded by the owner; Claude Code verified the result (checksums, db 64486, pages, `llms.txt`, portal, Test B) | Issue #34. Prep: #36 (Genesis Blocks article rebuilt with core blocks; 3 plugins removed), #41 (self-hosted fonts), #42 (must-use plugin from this repo), #43 (export without `exec`). powerdata-marketing [#108](https://github.com/PowerDataInc/powerdata-marketing/issues/108), [#109](https://github.com/PowerDataInc/powerdata-marketing/pull/109). 7.2 changes reviewed: unslashed application-password hook data, the new email when an application password is created, `.git` anywhere above the site turns off automatic updates, `WP_DEBUG` defaults on for `local`, script-compression constants removed. None needed a change here. Sources: [release](https://wordpress.org/news/2026/12/vince/), [hosting compatibility](https://make.wordpress.org/hosting/handbook/compatibility/version/7-2/), [developer roundup](https://developer.wordpress.org/news/2026/12/whats-new-for-developers-december-2026/), [misc. developer changes](https://make.wordpress.org/core/2026/11/19/miscellaneous-developer-changes-in-wordpress-7-2/) |
