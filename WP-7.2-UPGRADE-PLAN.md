# Plan: upgrade powerdatainc.com to WordPress 7.2 (issue #34)

**Status:** plan, written 2026-12-12. Nothing here has been run yet. Sections 5–7 become the test record and upgrade instructions as the work is done.

## 1. Where things stand

| Item | Finding | How I checked |
|---|---|---|
| Production WordPress | **7.1.5**, so this is a 7.1.5 → 7.2 upgrade | Feed `<generator>` tag on powerdatainc.com |
| WordPress core in this repo | **7.0**, stale. Core files were committed before `.gitignore` excluded them, and the deploy never copies core, so the repo copy doesn't reflect the server. | `public_html/wp-includes/version.php` |
| Server requirements | 7.2 keeps the minimums of 7.0/7.1 (PHP 7.4+, MySQL/MariaDB 5.5.5+) and supports PHP up to 8.6. The recommendation is PHP 8.4 or 8.5. | [7.2 server compatibility][hosting] |
| Theme | Custom Genesis child theme. Its code depends on **Pods** (author bio, article subtitle, related posts, project fields) and **All in One SEO** (share-image filters, the Cyber Insurance page script). | `grep` of the theme |
| Client portal | `portal/` loads WordPress itself (`portal/includes/config.php` requires `wp-load.php`) for mail, options and nonces, so it's **in scope** | Code |
| powerdata-marketing link | Publishes articles through the REST API with an application password: `/users/me`, `/posts`, `/media`, plus category and tag lookups. Sends only title, content, excerpt, slug, categories, tags, featured image and status: no Pods or AIOSEO fields. | `scripts/publish.py`, `docs/WORDPRESS-SETUP.md` |
| REST login on production | Working today: Test B from WORDPRESS-SETUP.md returns `invalid_username` | Ran Test B (made-up user, no secrets) |

## 2. What changes in 7.2 that could matter here

From the [7.2 release][release], the [December developer roundup][devnews] and [Miscellaneous developer changes][misc]:

| 7.2 change | Effect on this site |
|---|---|
| Application password data passed to create/update hooks is now unslashed | **None expected.** The marketing must-use plugin only uses `application_password_is_api_request`, which hasn't changed. Covered by Test A/B anyway. |
| New email to the user whenever an application password is created | Harmless. The publisher account gets an email the next time a password is made. |
| A `.git` **file** (worktree or submodule) now marks the site as a version-control checkout, which **turns off automatic updates** | Check whether production's `public_html` contains any `.git` (question 2 in the appendix). Deploys use rsync, so there shouldn't be one. |
| `WP_DEBUG` defaults to on when the environment type is `local` | Local test site only: expect PHP notices on screen. Set `WP_DEBUG_DISPLAY` to false there. |
| Script compression constants removed; `load-scripts.php` / `load-styles.php` deprecated | None for visitors (LiteSpeed Cache handles compression). The admin area loads scripts individually. |
| "Howdy" moved into the user menu; Appearance → Add Theme restored | Admin-only, cosmetic. Nothing here edits those menus. |
| Interactivity API and HTML API changes; PHP 8.6 support | The theme uses neither API. Plugin authors need to confirm their support (section 3). |

## 3. Plugins: used or not?

Evidence is from the live HTML of the Home page, an article and the Cyber Insurance page, the rendered content of all 14 published posts and 7 pages (REST API), and the theme code.

| Plugin | In use? | Evidence | Recommendation |
|---|---|---|---|
| **All in One SEO** | Yes | Prints the title, description and Open Graph tags on every page. The theme filters its share-image tags. | Keep |
| **LiteSpeed Cache** | Yes | Page cache on the LiteSpeed server. `UPDATING.md` purge steps depend on it. | Keep |
| **Pods** | Yes | The theme reads Pods fields on every article (subtitle, related posts, author bio) and on project pages | Keep |
| **Relevanssi** | Yes, invisibly | No theme code, but it replaces WordPress search results automatically. It was installed and indexed on purpose during the article rollout. | Keep. Test search after the upgrade. |
| **Genesis Blocks** | Barely | Its CSS loads on every page, but its blocks appear in **one** article: *cybersecurity-interactive-plan-for-small-businesses* | Keep for the upgrade. Later: rebuild that article with core blocks, then remove the plugin (and stop loading its CSS everywhere). |
| **The Icon Block** | Barely | Same single article; its CSS loads site-wide | Same as Genesis Blocks |
| **Genesis Simple Edits** | No | It edits the Genesis footer and post info, but the theme replaces the footer and empties the credits, and articles use the theme's own layout | Remove after confirming its settings page holds nothing still shown (screenshot it first) |
| **Easy Google Fonts** | No | No trace of it in the pages. The theme loads its own fonts. | Remove. It's also committed in `wp-content/plugins/`, but the deploy doesn't copy plugins, so delete it from the repo too. |
| **MonsterInsights** (Google Analytics) | **No: not set up** | Every page says "MonsterInsights is not currently configured … No tracking code set" | Decide: connect it to Google Analytics if you want analytics, otherwise remove it. Today it records nothing. |

Removing plugins is separate from the upgrade. Do it in its own step, after the upgrade is stable, with a backup, so a problem can be traced to one change.

## 4. The powerdata-marketing connection

The publisher needs the six items in [WORDPRESS-SETUP.md][setup]: an Author user, an application password, GitHub secrets, the `Authorization` header reaching PHP, the must-use plugin, and the six categories. 7.2 doesn't change any of them. Two risks from this repo, though:

1. **The deploy overwrites `.htaccess`.** `deploy.yml` copies this repo's `public_html/.htaccess` to the server on every deploy. That file holds only the standard WordPress block. It has **no** `Authorization` rule (WORDPRESS-SETUP.md §2) and no LiteSpeed Cache block. REST logins work today anyway, so Hostinger's LiteSpeed is probably passing the header on its own. But that's not guaranteed to survive a server change, and LiteSpeed's own rules are wiped on each deploy. **Recommendation (separate PR):** add the `Authorization` rule to the repo's `.htaccess`, above `# BEGIN WordPress`, so it's version-controlled.
2. **The must-use plugin isn't in this repo.** It lives only on the server and in powerdata-marketing. That's fine while the deploy leaves `wp-content/mu-plugins/` alone, which it does. Just don't add mu-plugins to the rsync with `--delete`.

Questions that need answers from the marketing side are in the appendix, ready to post as an issue.

## 5. Test environment

**Recommendation: rehearse on staging first, and use a local copy for deeper checks.**

- **Staging** (https://staging.powerdatainc.com, `deploy-staging.yml`) runs on the same Hostinger server type, PHP and LiteSpeed as production, which a local copy can't match. Before using it: bring the `staging` branch up to date with `main` (it's 31 commits behind), and refresh staging's database from production so the content matches.
- **Local** (as the issue asks), with Docker (installed):
  1. Export production: `wp db export` over SSH, plus `wp-content/uploads` and `wp-content/plugins`, and `wp-content/mu-plugins`. This repo has no usable local backup (the `updraft` and `ai1wm-backups` folders here are empty).
  2. A `docker compose` file with `wordpress:php8.4-apache` (or the PHP version production runs) plus `mariadb`. Mount this repo's `public_html/wp-content/themes`, plus the exported plugins, mu-plugins and uploads.
  3. Import the database. Then `wp search-replace https://powerdatainc.com http://localhost:8080`, and set `CF_TURNSTILE_*` to Cloudflare's test keys and `WP_ENVIRONMENT_TYPE` to `local`.
  4. Start at **7.1.5**, run the checklist (section 6) for a baseline, upgrade to 7.2 with `wp core update --version=7.2 && wp core update-db`, and run it again.

  Note: my attempt to download WP-CLI here was blocked by this session's permission settings. Allow it, or run the commands yourself.

## 6. Test checklist (run on 7.1.5 for a baseline, then on 7.2)

| Area | Checks |
|---|---|
| Pages | Home, Consulting, Training, PRIAM, Cyber Insurance Readiness, Articles, a category page and a project page render with no PHP errors (watch `wp-content/debug.log`) |
| Header and menu | Logo; Consulting dropdown on desktop; indented submenu on mobile; anchor highlighting (About, Let's Talk) |
| Forms | Contact, enrollment and the Cyber Insurance question form send (Turnstile test keys locally); the Bookings button opens Microsoft Bookings |
| Comments (#33) | Tests 1–11 in `UPDATING.md` → "Comments and spam protection" |
| Articles | Subtitle, author bio, related articles (Pods); archived notice; cover images; reading time |
| The one Genesis Blocks / Icon Block article | Renders on the site, and opens in the block editor without "invalid block" warnings |
| Search | A search returns relevant articles (Relevanssi) |
| SEO | Title, description and Open Graph tags as in the #27 check; `/sitemap.xml` |
| Icons | Browser-tab icon, `/favicon.ico` |
| Portal | portal.powerdatainc.com login (magic link email arrives), file list; admin.powerdatainc.com login, clients, settings; the portal cron runs |
| Publisher (marketing) | WORDPRESS-SETUP.md Test B, then Test A, then the Publish workflow as a dry run, pointed at staging |
| Admin | Dashboard, Posts and Pages lists, the block editor, Pods admin, AIOSEO settings, LiteSpeed "Purge All", Media upload |
| Cache | Pages load logged out after a purge; logged-in users don't see cached pages |

## 7. Upgrade instructions for production (after staging passes)

1. **Pick a quiet time.** Tell anyone who edits content to stay out of WP Admin.
2. **Back up:** `wp db export ~/backups/pre-7.2-$(date +%F).sql`, and keep a copy of `public_html` (Hostinger's backup tool, or `tar` over SSH). Confirm the backup files are non-empty.
3. **Update plugins first**, one at a time, checking the site between each. In WP Admin → Plugins, each plugin's details should show **"Tested up to: 7.2"**. If a plugin that's in use doesn't, wait for its update or test it extra carefully on staging.
4. **Upgrade core:** WP Admin → Dashboard → Updates → "Update to version 7.2", or over SSH from `~/domains/powerdatainc.com/public_html`:
   ```bash
   wp core update --version=7.2
   wp core update-db
   wp core version          # expect 7.2
   ```
5. **Purge the cache:** `wp litespeed-purge all`.
6. **Smoke test** in a private window: Home, one article (with the comment form), the Cyber Insurance page, search, a contact form, the portal login, and WORDPRESS-SETUP.md Test B.
7. **Rollback** if something breaks and can't be fixed quickly:
   ```bash
   wp core update --version=7.1.5 --force
   wp db import ~/backups/pre-7.2-YYYY-MM-DD.sql
   wp litespeed-purge all
   ```
8. **Afterwards:** update this repo's stale core copy to 7.2, or better, stop tracking core (`git rm -r --cached public_html/wp-admin public_html/wp-includes` plus the root core files), since the deploy never uses it. Then do the plugin removals from section 3 as a separate change.

## 8. Order of work

1. Post the marketing questions (appendix) and wait for answers.
2. Refresh staging (branch and database).
3. Baseline tests on staging (7.1.5), then upgrade staging, then retest.
4. Local copy for anything staging can't show, such as a breaking error you don't want on a shared server.
5. Production upgrade (section 7).
6. Follow-ups: the `.htaccess` `Authorization` rule; plugin removals; the MonsterInsights decision.

---

## Appendix: draft issue for powerdata-marketing

**Title:** Questions before upgrading powerdatainc.com to WordPress 7.2

**Body:**

> powerdatainc.com is moving from WordPress 7.1.5 to 7.2 (PowerDataGRC/powerdatainc#34). WordPress 7.2 doesn't change the REST API or application-password behaviour that `publish.py` relies on: the must-use plugin's `application_password_is_api_request` filter is unaffected. These questions remain:
>
> 1. **Authorization header:** WORDPRESS-SETUP.md §2 says to add a `RewriteRule … E=HTTP_AUTHORIZATION` block to the site's `.htaccess`. The powerdatainc deploy overwrites `.htaccess` from that repo on every deploy, and the repo's copy doesn't contain the rule, yet Test B passes today. Was the rule ever needed on Hostinger, or does LiteSpeed pass the header itself? Should the rule be added to the powerdatainc repo's `.htaccess` so it's kept?
> 2. **Version control on the server:** WordPress 7.2 stops automatic updates if it finds a `.git` file or folder in the site. Does any process on Hostinger (an old `git pull` deploy, a submodule) leave a `.git` in `~/domains/powerdatainc.com/public_html`?
> 3. **Must-use plugin location:** is `wp-content/mu-plugins/rest-application-passwords.php` the only file the publisher needs on the server? Should the powerdatainc repo keep a copy, or is powerdata-marketing the only source?
> 4. **Publisher account:** which WordPress user does publishing use, and who should receive the new 7.2 email that's sent whenever an application password is created?
> 5. **Staging:** can the Publish workflow run against https://staging.powerdatainc.com (its own `WP_URL` / user / application password) for a dry run before production is upgraded?
> 6. **Timing:** are any scheduled publishes due during the upgrade window, so we can avoid them?

[release]: https://wordpress.org/news/2026/12/vince/
[hosting]: https://make.wordpress.org/hosting/handbook/compatibility/version/7-2/
[devnews]: https://developer.wordpress.org/news/2026/12/whats-new-for-developers-december-2026/
[misc]: https://make.wordpress.org/core/2026/11/19/miscellaneous-developer-changes-in-wordpress-7-2/
[setup]: https://github.com/PowerDataInc/powerdata-marketing/blob/main/docs/WORDPRESS-SETUP.md
