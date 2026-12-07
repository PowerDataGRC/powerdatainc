/**
 * Builds the offer-page print and share assets from the HTML sources here:
 *   cyber-insurance-readiness.html    → cyber-insurance-readiness.pdf (US Letter, 1 page)
 *   cyber-insurance-readiness-og.html → ../assets/og-cyber-insurance-readiness.png (1200×627)
 *
 * Reuses the cover pipeline's Playwright + Sharp install:
 *   (cd covers/render && npm install && npx playwright install chromium)
 *   node offers/render.js            (from the theme root)
 */
const fs = require('fs');
const path = require('path');

const RENDER_DIR = path.join(__dirname, '..', 'covers', 'render');
const load = (mod) => require(require.resolve(mod, { paths: [RENDER_DIR] }));
const { chromium } = load('playwright');
const sharp = load('sharp');

const OFFERS = [
	{
		slug: 'cyber-insurance-readiness',
		pdf: path.join(__dirname, 'cyber-insurance-readiness.pdf'),
		og: path.join(__dirname, '..', 'assets', 'og-cyber-insurance-readiness.png'),
	},
];

(async () => {
	const browser = await chromium.launch();

	for (const o of OFFERS) {
		// One-pager PDF
		const page = await browser.newPage();
		await page.goto(`file://${path.join(__dirname, o.slug + '.html')}`, { waitUntil: 'networkidle' });
		await page.evaluate(() => document.fonts.ready);
		await page.emulateMedia({ media: 'print' });
		// .sheet is a fixed 8.5×11in box with overflow hidden, so overflow would be clipped silently.
		const over = await page.evaluate(() => { const s = document.querySelector('.sheet'); return s.scrollHeight - s.clientHeight; });
		if (over > 1) throw new Error(`${o.slug}: content overflows the Letter page by ${over}px`);
		await page.pdf({ path: o.pdf, format: 'Letter', printBackground: true, preferCSSPageSize: true });
		await page.close();
		console.log('wrote', path.relative(process.cwd(), o.pdf));

		// Share card
		const card = await browser.newPage({ viewport: { width: 1200, height: 627 }, deviceScaleFactor: 2 });
		await card.goto(`file://${path.join(__dirname, o.slug + '-og.html')}`, { waitUntil: 'networkidle' });
		await card.evaluate(() => document.fonts.ready);
		const shot = await card.locator('#card').screenshot();
		await sharp(shot).resize(1200, 627).png({ compressionLevel: 9 }).toFile(o.og);
		await card.close();
		console.log('wrote', path.relative(process.cwd(), o.og));
	}

	await browser.close();
})().catch((e) => { console.error(e); process.exit(1); });
