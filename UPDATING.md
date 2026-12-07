# Updating powerdatainc.com

How to make everyday changes to the live site: the logo, page text, menus, links and settings. For first-time setup see `public_html/wp-content/themes/powerdata-theme/INSTALL.md`. For publishing articles see the Editorial Guide (`…/powerdata-theme/EDITORIAL.md`).

## How changes reach the site

There are two kinds of change, and they travel differently.

| Kind | Examples | How it gets live |
|---|---|---|
| **Theme files** (in this repo) | logo, styles, footer links, page reference copies, PDFs, scripts | Merge a pull request into `main`. GitHub Actions copies the theme to Hostinger. |
| **WordPress content** (in the database) | page text, menus, articles, SEO fields | Edit in **WP Admin**. Live as soon as you click Update. |
| **Server settings** (`wp-config.php`, not in git) | Bookings URL, SMTP, Turnstile keys | Edit the file on Hostinger (File Manager or SSH). |

**Only `main` deploys.** The "Deploy to Hostinger" action (`.github/workflows/deploy.yml`) runs on every push to `main`. It copies `public_html/wp-content/themes/powerdata-theme/` and `public_html/portal/` to the server with `rsync --delete`. That means:

- Never edit theme files directly on the server. The next deploy overwrites or deletes them.
- A commit added to a branch **after** its pull request was merged never reaches the server. Start a new branch from `main` for each change (see below).

## The standard workflow for a theme change

```bash
cd ~/codeRepo/powerdatainc
git checkout main && git pull            # always start from the latest main
git checkout -b short-description        # e.g. update-logo, footer-links

# ... make the change ...

git add -A
git commit -m "What changed and why"
git push -u origin short-description
gh pr create --base main --fill          # or open the PR on GitHub
```

Then:

1. **Merge the pull request** on GitHub.
2. **Watch the deploy:** GitHub → **Actions** → "Deploy to Hostinger". Its last step, "Verify theme version on server", prints the version that's now live.
3. **Clear the cache:** in WP Admin's top bar, hover the **LiteSpeed** icon → **Purge All** (or **LiteSpeed Cache → Toolbox → Purge All**), or over SSH from `~/domains/powerdatainc.com/public_html`: `wp litespeed-purge all`.
4. **Check the site** in a private browser window. Your normal window may show old cached files.

### Bump the theme version when CSS or JS changes

Browsers keep `style.css` and `site.js` cached until the version number changes. If you edit either file (or anything else the theme loads with `?ver=`), raise the version in **both** places, keeping them the same:

- `public_html/wp-content/themes/powerdata-theme/functions.php`: `define( 'POWERDATA_VERSION', '1.2.6' );`
- `public_html/wp-content/themes/powerdata-theme/style.css`: the `Version:` line near the top

Use the next patch number: 1.2.6 → 1.2.7.

### Optional: preview on staging first

Pushing to the `staging` branch deploys to https://staging.powerdatainc.com (`deploy-staging.yml`). Staging falls behind `main` between previews, so bring it up to date before adding your branch:

```bash
git checkout staging && git pull
git merge origin/main                    # catch staging up with what's live
git merge short-description              # add your change
git push                                 # deploys to staging
git checkout short-description
```

Staging has its own database, so WP Admin content and menus there can differ from production.

---

## Change the logo

The site's logo files live in the theme and are built from the designer's SVG (made in Boxy SVG):

| File (in `powerdata-theme/assets/`) | Used for |
|---|---|
| `pd-logo-header.svg` | Header, without the tagline |
| `pd-logo.svg` | Footer, full logo with the tagline |
| `pd-logo-card.png` | The logo search engines show (JSON-LD), on a dark background |

The Customizer logo (**Appearance → Customize → Site Identity**) is **not** used. Uploading a logo there changes nothing.

### 1. Edit the source in Boxy SVG

The source is `~/PRIAM-marketing-out/business-card/pd-logo.svg`. Keep these in mind:

- **Canvas size doesn't matter.** An SVG scales to whatever size the site sets (step 4). Making the artwork bigger in Boxy SVG doesn't make it bigger on the site.
- Keep **"PowerData", "Solutions Inc." and the tagline as three separate text objects, in that order.** The header version is built by dropping the third (the tagline).
- **Fonts:** HandelGothic BT is embedded in the file. Quicksand (bold) and Nunito (black) aren't, and the build supplies them. Using any other font means adding it to `build-logo.js`.
- The **background rectangle** can stay; it's dropped automatically for the header and footer.
- Text has to be readable at about 7px tall in the header. Small text and dark red on navy are the first things to become hard to read.

### 2. Build the web files

One-time setup on a new computer:

```bash
cd ~/codeRepo/powerdatainc/public_html/wp-content/themes/powerdata-theme
(cd covers/render && npm install && npx playwright install chromium)
(cd dev/logo && npm install)
```

Then, on a new branch from `main` (see the standard workflow):

```bash
cd ~/codeRepo/powerdatainc/public_html/wp-content/themes/powerdata-theme/dev/logo
node build-logo.js ~/PRIAM-marketing-out/business-card/pd-logo.svg
```

This rewrites the three files in `assets/`. It turns all text into shapes, so the logo looks the same on every device, with no fonts needed.

### 3. Check it before committing

Open `assets/pd-logo-header.svg`, `assets/pd-logo.svg` and `assets/pd-logo-card.png` in a browser or image viewer. The logo's proportions can change freely: the theme reads each SVG's size itself.

### 4. Change how big it appears (optional)

The displayed size is set in `powerdata-theme/style.css`. Search for `.pd-logo-header`:

```css
.pd-logo-header { height: 38px; }                                    /* phones, and 921–1023px */
@media (min-width: 1024px) { .pd-logo-header { height: 44px; } }
@media (min-width: 1200px) { .pd-logo-header { height: 52px; } }
.pd-logo-full { width: min(100%, 390px); height: auto; }             /* footer */
```

Between 921 and 1023px the full desktop menu has to fit beside the logo. Going above about 40px there can push menu items onto a second line. Check that width after any size change: drag the browser narrower, or use the browser's device toolbar. If you change `style.css`, bump the theme version.

### 5. Commit, merge, purge

Commit `assets/pd-logo*` (and `style.css` if changed), open a PR, merge it, and purge the cache, as in the standard workflow. Search engines pick up `pd-logo-card.png` on their next crawl.

The browser-tab icon is separate: see **Change the site icon** below.

---

## Change the site icon

The site icon is the square "PD" shown in browser tabs and bookmarks, on phone home screens, and on the share cards. Like the logo, it ships with the theme. **Appearance → Customize → Site Identity → Site Icon** is **not** used.

| File (in `powerdata-theme/assets/`) | Used for |
|---|---|
| `pd-site-icon.svg` | Browsers that support SVG icons (sharp at any size) |
| `pd-site-icon-32.png` | Browser tabs, and `/favicon.ico` |
| `pd-site-icon-180.png` | iPhone/iPad home screen |
| `pd-site-icon-192.png` | Android home screen |
| `pd-site-icon-270.png` | Windows tiles |
| `pd-site-icon-512.png` | Full-size copy |
| `pd-siteicon.png` | The icon on the default LinkedIn share card and on the Cyber Insurance Readiness PDF and share card |

1. **Edit the source in Boxy SVG:** `~/PRIAM-marketing-out/business-card/pd-site-icon.svg`. Keep it square, and keep the letters as text in the embedded HandelGothic font; the build turns them into shapes. Check how it reads at 16–32px, since that's how most people will see it.
2. **Build**, on a new branch from `main` (one-time setup as for the logo):
   ```bash
   cd ~/codeRepo/powerdatainc/public_html/wp-content/themes/powerdata-theme/dev/logo
   node build-icon.js ~/PRIAM-marketing-out/business-card/pd-site-icon.svg
   ```
3. **Rebuild the cards that show the icon**, from the theme folder:
   ```bash
   cd ~/codeRepo/powerdatainc/public_html/wp-content/themes/powerdata-theme
   (cd covers/render && npm run render)     # default share card → assets/og-default.png
   node offers/render.js                     # Cyber Insurance PDF + share card
   git checkout -- covers/*.webp covers/covers.json   # the covers don't use the icon; drop the re-encoded copies
   ```
4. **Bump the theme version** (so browsers fetch the new icon), commit, open a PR, merge, and purge the cache.
5. **After the deploy**, re-run the Cyber Insurance page script (see "Page text" below) so the Media Library copy of the PDF is refreshed. Then refresh the LinkedIn previews (see "After changing any share image").

Browsers cache tab icons stubbornly. If the old icon still shows after a deploy, open the site in a private window, or close and reopen the tab.

---

## Other common updates

### Page text (Home, Consulting, Training, PRIAM, Cyber Insurance Readiness)

Each page's live text is in WordPress. The theme also keeps a reference copy (`powerdata-theme/page-*-blocks.html`) used to rebuild the page.

1. WP Admin → **Pages** → open the page → click the section → **⋮ → Edit as HTML**. Edit, then **Update**.
2. Make the same edit in the matching `page-*-blocks.html` and commit it, so the reference copy doesn't drift.

The **Cyber Insurance Readiness** page works the other way round: edit `page-cyber-insurance-readiness-blocks.html`, merge, then re-run its script on the server. The script replaces the whole page body, so **edits made in WP Admin are lost when it runs.** Make every change in the file:

```bash
cd ~/domains/powerdatainc.com/public_html
wp eval-file wp-content/themes/powerdata-theme/dev/create-cyber-insurance-readiness-page.php
```

House rules for page copy: no prices, no "SaaS", and PRIAM is "our platform" outside the PRIAM page.

### Menu items

WP Admin → **Appearance → Menus** → "Primary Navigation".

- **Add a page:** tick it under Pages → **Add to Menu** → drag it into place → **Save Menu**.
- **Make it a submenu item:** drag it slightly to the right, under its parent, so it shows as "sub item". It then appears as a dropdown on desktop and indented on mobile.
- **Link to a section of the home page:** use a Custom Link such as `/#contact`. The theme highlights only the section you're on.

The desktop menu has room for about six top-level items next to the logo. Put more under a parent as submenu items.

### Footer links and footer text

These are theme code, in `powerdata-theme/functions.php`, function `powerdata_custom_footer()`. Edit the `<li><a …>` lines there and follow the standard workflow.

### Booking link, email recipient, SMTP

| Setting | Where |
|---|---|
| Microsoft Bookings URL ("Book a 20-minute call" buttons) | `POWERDATA_BOOKINGS_URL` in `wp-config.php` on the server |
| Where form messages go (letstalk@) | `POWERDATA_MAIL_TO` in `functions.php` |
| SMTP login | `SENDPULSE_SMTP_USER` / `SENDPULSE_SMTP_PASS` in `~/priamtiv.wp-config-local.php` on the server |

`wp-config.php` changes apply immediately. Purge the cache afterwards.

### Cyber Insurance Readiness one-pager (PDF) and share image

1. Edit `powerdata-theme/offers/cyber-insurance-readiness.html` (PDF) or `…-og.html` (LinkedIn share image).
2. Rebuild: from the theme folder, `node offers/render.js`. It stops with an error if the PDF no longer fits on one page.
3. Commit, merge, then re-run the page script above. It refreshes the PDF in the Media Library, and the download link keeps the same address.

### After changing any share image

LinkedIn caches link previews. Paste the page URL into https://www.linkedin.com/post-inspector/ to refresh it.

### Article cover images

See `powerdata-theme/covers/DEVELOPERS.md`.

---

## If a change doesn't show up

1. **Is it on `main`?** On GitHub, check that the commit appears on the `main` branch. If it was pushed after its PR merged, open a new PR from that branch.
2. **Did the deploy succeed?** GitHub → Actions → "Deploy to Hostinger" should show a green check for that commit.
3. **Did the cache clear?** Purge LiteSpeed Cache and check in a private window.
4. **Styles or scripts unchanged?** The theme version wasn't bumped (see above).
5. **Content change (WP Admin) missing?** Theme deploys never change database content. Check you edited production's WP Admin, not staging's.
