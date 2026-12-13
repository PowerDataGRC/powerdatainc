# Plan: upgrade powerdatainc.com to WordPress 7.2 (issue #34)

**Status (2026-12-13):** preparation in progress. Nothing on the server has been upgraded yet.

| Done | Still to do before the upgrade |
|---|---|
| Plugin review (section 3). Genesis Simple Edits, Easy Google Fonts and MonsterInsights removed from the live site by the owner | Apply the rebuilt article on the live site, then retire Genesis Blocks and The Icon Block (section 3a) |
| The one article that used Genesis Blocks / The Icon Block rebuilt with core blocks (this PR) | Local rehearsal (section 5). Needs the permissions in section 5a and a data export from you |
| Questions for powerdata-marketing answered in [powerdata-marketing#108][q108] and [#109][p109] (section 4) | Decide whether the `.git` markers you created stay until the upgrade is done (section 4, item 2) |
| The publisher's must-use plugin now deploys from this repo to both sites ([#42][pr42]) | Merge #42, then run Test B on both sites |

## 1. Where things stand

| Item | Finding | How it was checked |
|---|---|---|
| Production WordPress | **7.1.5**, so this is a 7.1.5 → 7.2 upgrade | Feed `<generator>` tag |
| Production PHP | **8.3.37**. 7.2 supports PHP 7.4 to 8.6 and recommends 8.4 or 8.5. 8.3 is fine; no PHP change is needed for this upgrade | `x-powered-by` header; [7.2 server compatibility][hosting] |
| WordPress core in this repo | **7.0**, stale. The deploy never copies core, so the repo copy doesn't reflect the server | `public_html/wp-includes/version.php` |
| Theme | Custom Genesis child theme. Depends on **Pods** (author bio, article subtitle, related posts, project fields) and **All in One SEO** (share-image filters, the Cyber Insurance page script) | `grep` of the theme |
| Client portal | `portal/` loads WordPress itself (`portal/includes/config.php` requires `wp-load.php`), so it's **in scope** | Code |
| powerdata-marketing link | Publishes articles through the REST API with an application password, as an Author-role user. Sends only title, content, excerpt, slug, categories, tags, featured image and status: no Pods or AIOSEO fields | `scripts/publish.py`, [#108][q108] |
| REST login on production | Working: WORDPRESS-SETUP.md Test B returns `invalid_username` | Test B (made-up user, no secrets) |

## 2. What changes in 7.2 that could matter here

From the [7.2 release][release], the [December developer roundup][devnews] and [Miscellaneous developer changes][misc]:

| 7.2 change | Effect on this site |
|---|---|
| Application password data passed to create/update hooks is now unslashed | **None expected.** The marketing must-use plugin only uses `application_password_is_api_request`, which hasn't changed. Test B after the upgrade confirms it |
| New email to the user whenever an application password is created | Goes to the publisher account's email address, which is already the owner's mailbox. No change needed (section 4, item 4) |
| A `.git` **file or folder** in the site folder or any folder above it marks the site as a version-control checkout, which **turns off automatic updates** | **Applies now:** on 2026-12-13 the owner created `.git` markers in `public_html` and `public_html/staging`. Until they're removed, neither site updates anything by itself: not core, plugins, themes or translations. See section 4, item 2 |
| `WP_DEBUG` defaults to on when the environment type is `local` | Local test site only: expect PHP notices. `WP_DEBUG_DISPLAY` is set to false there |
| Script compression constants removed; `load-scripts.php` / `load-styles.php` deprecated | None for visitors. The admin area loads scripts individually |
| "Howdy" moved into the user menu; Appearance → Add Theme restored | Admin-only, cosmetic |
| Interactivity API and HTML API changes; PHP 8.6 support | The theme uses neither API |

## 3. Plugins

| Plugin | Status | Action |
|---|---|---|
| **All in One SEO** | In use: title, description, Open Graph tags, `llms.txt` | Keep |
| **LiteSpeed Cache** | In use: page cache. The deploy purges it after every release | Keep |
| **Pods** | In use: article subtitle, related posts, author bio, project pages | Keep |
| **Relevanssi** | In use, invisibly: replaces WordPress search results | Keep. Test search after the upgrade |
| **Genesis Blocks** | Used by one article only, now rebuilt (section 3a). Its CSS loads on every page today | **Retire before the upgrade** (owner's decision), after the rebuilt article is live |
| **The Icon Block** | Same single article | **Retire before the upgrade**, with Genesis Blocks |
| Genesis Simple Edits | **Removed** from the live site by the owner (2026-12-13) | Done. The repo's unused copy is deleted in this PR |
| Easy Google Fonts | **Removed** from the live site by the owner (2026-12-13) | Done. The repo's unused copy is deleted in this PR |
| MonsterInsights | **Removed** from the live site by the owner (2026-12-13). It was never connected to Google Analytics | Done |

### 3a. Retiring Genesis Blocks and The Icon Block

The article *Cybersecurity Plan for Small Businesses* (post 161, `/articles/cybersecurity-interactive-plan-for-small-businesses/`) was the only content using either plugin. It isn't published by powerdata-marketing (no ledger entry), so WordPress holds its only copy, and rebuilding it there conflicts with neither repo.

**What changed in the article:**
- **Core blocks only.** The two-column "Respond / Recover" box is a core Columns block. The four tips are core Group blocks with the icons as inline SVG, styled by the theme (`style.css`, "Article plan columns + tip cards").
- **Content fixes:**
  - The tips "Consider cyber insurance" and "Document and review regularly" repeated the text of the first two tips. They now have their own text; the insurance tip links to the Cyber Insurance Readiness page.
  - The empty blocks at the end are gone, along with typos such as "Recover Plans".
  - The "Recover" heading is darker green (`accent`), because white text on the old bright green was below the contrast minimum.
- **Unchanged:** title, slug, date, category, excerpt, SEO fields and comments. The script changes only the body.
- **Source of truth:** `public_html/wp-content/themes/powerdata-theme/article-cybersecurity-plan-blocks.html`. Edit it and re-run the script to change the article.

**Steps** (after this PR is merged and deployed). Run over SSH from `~/domains/powerdatainc.com/public_html`:

1. **Check:** run `wp eval-file wp-content/themes/powerdata-theme/dev/rebuild-cybersecurity-plan-article.php`. This changes nothing. It lists every post, page or reusable block, in any status, that still uses either plugin. Today it should list only post 161.
2. **Rebuild:** run the same command with `apply` at the end. The old body is saved first; `restore` instead of `apply` puts it back. The output should end with "No posts, pages or reusable blocks use Genesis Blocks or The Icon Block".
3. **Look at the article** in a private window. Then open it in the block editor: there should be no "This block contains unexpected or invalid content" warnings.
4. **Deactivate** both plugins (WP Admin → Plugins), purge LiteSpeed Cache, and check the Home page, an article and the rebuilt article. Then view the page source: `genesis-blocks` and `icon-block` no longer appear.
5. **Delete** both plugins after a few days without problems.

Removing Genesis Blocks also removes one of the stylesheets that load on every page and hold up the first paint (section 9).

## 4. The powerdata-marketing connection: answers from [#108][q108]

| # | Question | Answer and decision | Action |
|---|---|---|---|
| 1 | Is the `Authorization` header rule needed in `.htaccess`? | **No.** Hostinger's LiteSpeed passes the header to PHP by itself; Test B passes with the repo's `.htaccess`, which every deploy writes. The must-use plugin is what matters on this host. **Owner accepted:** the repo's `.htaccess` stays as it is, so the deploy keeps it intact through the upgrade. | ✔ Done: [powerdata-marketing#109][p109] (record 0027) says Hostinger needs no rule |
| 2 | Is there a `.git` that would stop automatic updates? | `ls` found none at first. On 2026-12-13 the owner **created `.git` markers** in `public_html` and `public_html/staging`. WordPress checks the site folder and every folder above it, so each marker turns off all automatic updates for its site. That can be useful during the upgrade, because nothing updates behind the rehearsal's back. Left in place, the sites also miss security releases | **You:** keep them until the upgrade is done, then delete both (section 7, step 8), or delete them now. The command below prints `bool(true)` while a marker is there and `bool(false)` once it's gone |
| 3 | Which server files does the publisher need? | Only `wp-content/mu-plugins/rest-application-passwords.php`. 7.2 keeps the filter it uses. **Owner decided** ([#109][p109], record 0027): **this repo is its source.** [#42][pr42] adds it unchanged, and both deploys copy that one file, which also gives staging its first copy | Merge #42, then run Test B on production, and on staging after its next deploy; both should answer `invalid_username`. powerdata-marketing then deletes its copy. Never sync `mu-plugins` with `--delete`: Hostinger keeps its own must-use plugins there |
| 4 | Who receives the new 7.2 email about application passwords? | The publisher is an **Author-role** account (the `WP_USER` secret). **Owner confirmed:** its email address is already the owner's mailbox, so the email reaches the owner | None. ✔ Recorded in powerdata-marketing ([#109][p109], record 0027) |
| 5 | Can publishing be tested on staging? | Not with a dry run, and not through `publish.yml` as it is. Staging also lacks the must-use plugin and a publisher user. **Owner deferred this.** | None now. The upgrade is verified on production with Test B, which needs no secrets |
| 6 | Is anything due to publish during the upgrade? | No. Daily publishing is off (`SCHEDULED_PUBLISH` unset). No article in the repo has a future date. Draft post 272 (`incident-learning-electric-utilities`) waits, and nothing publishes it automatically | Don't start a manual Publish run during the upgrade window. Check WP Admin → Posts → **Scheduled** for anything scheduled directly in WordPress |

WordPress's own `.git` check (item 2), which also looks in every folder above the site:

```bash
wp eval 'require_once ABSPATH . "wp-admin/includes/class-wp-automatic-updater.php"; var_dump( ( new WP_Automatic_Updater() )->is_vcs_checkout( ABSPATH ) );'
```

## 5. Test environment: local rehearsal

Staging is several releases behind production, and refreshing it takes owner time. So the rehearsal runs on a **local copy in Docker**, which Claude Code can build and test once it has the permissions in 5a. Staging stays optional.

**Layout** (outside the repo, so nothing private is committed):

```
~/.config/powerdatainc/local-wp/
  compose.yaml      WordPress 7.1.5 on PHP 8.3 (as production), MariaDB 11.4, WP-CLI
  .env              local-only database passwords, generated on first run
  data/             production export from step 5b: database, plugins, mu-plugins, uploads
```

The theme is mounted read-only from this repo (`public_html/wp-content/themes`), so the rehearsal tests exactly what's on `main`.

### 5a. Permissions Claude Code needs

| What | Why |
|---|---|
| Pull 3 official Docker images: `wordpress:7.1.5-php8.3-apache` (site), `wordpress:cli-2.12.0-php8.3` (WP-CLI, the version production has) and `mariadb:11.4` (database) | WP-CLI runs **inside its official image**, so no `wp-cli.phar` is downloaded to this computer (that was the download blocked earlier) |
| Run `docker compose` only for `~/.config/powerdatainc/local-wp/compose.yaml` | Start and stop the site, import the database, and run `wp core update --version=7.2`. That last command downloads WordPress 7.2 from wordpress.org inside the container |
| Read and write `~/.config/powerdatainc/` | Compose file, `.env`, export, test logs |

To grant exactly these, add this to `.claude/settings.local.json` in this repo. That file is personal and isn't committed:

```json
{
  "permissions": {
    "additionalDirectories": ["~/.config/powerdatainc"],
    "allow": [
      "Bash(docker pull wordpress:7.1.5-php8.3-apache)",
      "Bash(docker pull wordpress:cli-2.12.0-php8.3)",
      "Bash(docker pull mariadb:11.4)",
      "Bash(docker compose -f /home/max/.config/powerdatainc/local-wp/compose.yaml:*)",
      "Read(~/.config/powerdatainc/**)",
      "Edit(~/.config/powerdatainc/**)"
    ]
  }
}
```

Nothing else is needed: no `sudo`, no global installs, and no access to production. The local site listens only on `127.0.0.1:8080`.

### 5b. Production export (you run this; it contains personal data)

Over SSH, then copy the files down. Claude Code has no SSH access to production.

```bash
cd ~/domains/powerdatainc.com/public_html
wp db export ~/pd-export.sql
tar czf ~/pd-export-files.tgz wp-content/plugins wp-content/mu-plugins wp-content/uploads
```

On this computer:

```bash
mkdir -p ~/.config/powerdatainc/local-wp/data
scp -P PORT USER@HOST:'~/pd-export.sql ~/pd-export-files.tgz' ~/.config/powerdatainc/local-wp/data/
```

Then delete both files from the server (`rm ~/pd-export.sql ~/pd-export-files.tgz`). Delete the local copy when the upgrade is done.

### 5c. What the rehearsal does

1. **Set up the copy:** import the database, then `wp search-replace https://powerdatainc.com http://localhost:8080`.
2. **Local settings:** set `WP_ENVIRONMENT_TYPE` to `local` and the Turnstile keys to Cloudflare's test keys. Mail is caught, not sent.
3. **Baseline:** run the checklist (section 6) on **7.1.5**.
4. **Retire the plugins:** apply the article rebuild and deactivate Genesis Blocks and The Icon Block, as in 3a.
5. **Upgrade:** `wp core update --version=7.2 && wp core update-db`, then run the checklist again.
6. **Record the results** in a new section 10 of this file.

## 6. Test checklist (7.1.5 baseline, then 7.2)

| Area | Checks |
|---|---|
| Pages | Home, Consulting, Training, PRIAM, Cyber Insurance Readiness, Articles, a category page and a project page render with no PHP errors (`wp-content/debug.log`) |
| Header and menu | Logo; Consulting dropdown on desktop; indented submenu on mobile; anchor highlighting (About, Let's Talk) |
| Forms | Contact, enrollment and the Cyber Insurance question form send (Turnstile test keys locally); the Bookings button opens Microsoft Bookings |
| Comments | Tests 1–15 in `UPDATING.md` → "Comments and spam protection" |
| Articles | Subtitle, author bio, related articles (Pods); cover images; reading time; the rebuilt article (section 3a) |
| Retired plugins | No `genesis-blocks` or `icon-block` in any page source; no "invalid block" warnings in the editor |
| Search | A search returns relevant articles (Relevanssi) |
| SEO | Title, description and Open Graph tags; `/sitemap.xml`; `/llms.txt` (AIOSEO) |
| Icons | Browser-tab icon, `/favicon.ico` |
| Portal | portal.powerdatainc.com login (magic link email), file list; admin.powerdatainc.com login, clients, settings; the portal cron runs |
| Publisher (marketing) | WORDPRESS-SETUP.md Test B returns `invalid_username` |
| Admin | Dashboard, Posts and Pages lists, block editor, Pods admin, AIOSEO settings, LiteSpeed "Purge All", Media upload |
| Cache | Pages load logged out after a purge; logged-in users don't see cached pages |

## 7. Upgrade instructions for production (after the rehearsal passes)

1. **Pick a quiet time.** Tell anyone who edits content to stay out of WP Admin, and don't start a Publish run (section 4, item 6).
2. **Back up:** run `wp db export ~/backups/pre-7.2-$(date +%F).sql`, and take a full backup in hPanel (Websites → Backups). Confirm the backup files aren't empty.
3. **Update plugins first,** one at a time, checking the site between each. Each plugin's details should show **"Tested up to: 7.2"**.
4. **Upgrade core:** WP Admin → Dashboard → Updates → "Update to version 7.2", or over SSH from `~/domains/powerdatainc.com/public_html`:
   ```bash
   wp core update --version=7.2
   wp core update-db
   wp core version          # expect 7.2
   ```
5. **Purge the cache:** `wp litespeed-purge all`.
6. **Smoke test** in a private window: Home, one article (with the comment form), the rebuilt article, the Cyber Insurance page, search, a contact form, the portal login, and WORDPRESS-SETUP.md Test B.
7. **Rollback** if something breaks and can't be fixed quickly:
   ```bash
   wp core update --version=7.1.5 --force
   wp db import ~/backups/pre-7.2-YYYY-MM-DD.sql
   wp litespeed-purge all
   ```
8. **Afterwards:** delete the `.git` markers in `public_html` and `public_html/staging` (`rm -rf public_html/.git public_html/staging/.git` from `~/domains/powerdatainc.com`; check first that each is the empty marker you made, not a real repository), so automatic security updates resume. Then stop tracking the stale core copy in this repo (`git rm -r --cached public_html/wp-admin public_html/wp-includes` plus the root core files), since the deploy never uses it.

## 8. Order of work

1. ✔ Plugin review; three unused plugins removed; marketing questions answered ([#108][q108]) and recorded ([#109][p109]).
2. **This PR:** merge, then run section 3a (article rebuild, then retire both plugins).
3. Grant the permissions in 5a, and run the export in 5b.
4. Local rehearsal (5c), with the results recorded here.
5. Production upgrade (section 7).
6. Follow-ups that don't block the upgrade:
   - merge [#42][pr42] (the must-use plugin), then run Test B on both sites;
   - the `.git` markers: delete both once the upgrade is done (section 4, item 2);
   - untracking the core copy;
   - the page-speed fixes (#41), if they haven't been merged by then.

## 9. Other requests from 2026-12-13: what was done, and what was deferred

Each was done only if it didn't conflict with this repo or with powerdata-marketing, and didn't complicate or delay the upgrade.

| Request | Decision | Why |
|---|---|---|
| Add the Hostinger MCP server to the editor and connect it | **Added and connected** (the owner signed in on 2026-12-13): the hosted server `https://mcp.hostinger.com`, at Claude Code user scope. Its tools load in Claude Code sessions started after the sign-in | Config lives outside both repos, and sign-in is OAuth, so no token is stored anywhere. Once connected, it can also help the upgrade: backups, WordPress version, LiteSpeed purge |
| Turn on the website's AI option, then update pages and content | **Deferred until after the upgrade** | (1) The option belongs to the **Hostinger Tools** plugin, which would mean one more plugin to bring in and test on 7.2 while plugins are being retired. (2) Its `llms.txt` feature would compete with the one AIOSEO already serves. (3) Page bodies are kept in this repo (`page-*-blocks.html`) and articles in powerdata-marketing, so content edited in WordPress by an AI tool would drift from both. (4) The changes haven't been described yet. When they are, they go into the repo's block files (as the Cyber Insurance page did), or into powerdata-marketing for articles |
| Page speed test, mobile and desktop, and fix the biggest issues | **Test run; fixes in #41**, which can merge before or after the upgrade. Mobile Total Blocking Time (~280 ms) was the only metric outside "good": the fonts are now self-hosted, and duplicate stylesheet loads removed, bringing it to ~35 ms | Theme-only; no conflict with either repo, and nothing depends on the WordPress version. The full measurements are in #41 |
| No secrets in code | Followed: nothing in this PR or the speed PR holds a secret. The local site's database passwords are generated into `~/.config/powerdatainc/local-wp/.env`, outside the repo | |

**Settings only you can change in hPanel:** none are required for the upgrade. Optional: PHP 8.4 (Websites → Advanced → PHP Configuration), which 7.2 recommends. Change it after the upgrade, not at the same time, so a problem can be traced to one change.

[q108]: https://github.com/PowerDataInc/powerdata-marketing/issues/108
[p109]: https://github.com/PowerDataInc/powerdata-marketing/pull/109
[pr42]: https://github.com/PowerDataGRC/powerdatainc/pull/42
[release]: https://wordpress.org/news/2026/12/vince/
[hosting]: https://make.wordpress.org/hosting/handbook/compatibility/version/7-2/
[devnews]: https://developer.wordpress.org/news/2026/12/whats-new-for-developers-december-2026/
[misc]: https://make.wordpress.org/core/2026/11/19/miscellaneous-developer-changes-in-wordpress-7-2/
