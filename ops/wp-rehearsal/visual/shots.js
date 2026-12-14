// Full-page screenshots of key pages on production and the local copy, desktop and
// mobile, for visual/compare.py. Uses the Playwright install in covers/render:
//   node shots.js ~/codeRepo/powerdatainc/public_html/wp-content/themes/powerdata-theme/covers/render <out-dir>
const { chromium } = require(process.argv[2] + '/node_modules/playwright');
const out = process.argv[3];
const pages = { home: '/', article: '/articles/cybersecurity-interactive-plan-for-small-businesses/', consulting: '/consulting/', insurance: '/cyber-insurance-readiness/' };
const sites = { prod: 'https://powerdatainc.com', local: 'http://localhost:' + (process.env.WP_PORT || 8088) };
const sizes = { desktop: { width: 1350, height: 940 }, mobile: { width: 412, height: 823 } };
(async () => {
  const b = await chromium.launch();
  for (const [sz, vp] of Object.entries(sizes)) for (const [site, base] of Object.entries(sites)) {
    const ctx = await b.newContext({ viewport: vp, isMobile: sz === 'mobile', deviceScaleFactor: 1 });
    // Block Turnstile and analytics so both sides render the same.
    await ctx.route(/challenges\.cloudflare\.com|googletagmanager|google-analytics/, r => r.abort());
    const p = await ctx.newPage();
    for (const [name, path] of Object.entries(pages)) {
      await p.goto(base + path, { waitUntil: 'networkidle' });
      await p.evaluate(() => document.fonts.ready);
      const h = await p.evaluate(() => document.documentElement.scrollHeight);
      await p.screenshot({ path: `${out}/${name}-${sz}-${site}.png`, fullPage: true });
      console.log(`${name} ${sz} ${site} height=${h}`);
    }
    await ctx.close();
  }
  await b.close();
})();
