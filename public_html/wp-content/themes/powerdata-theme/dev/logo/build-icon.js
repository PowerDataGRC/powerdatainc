/**
 * Builds the site icon (browser tab, home-screen, Windows tile) from the
 * designer's square SVG (e.g. pd-site-icon.svg, made in Boxy SVG):
 *   ../../assets/pd-site-icon.svg          the icon with its letters outlined (no font)
 *   ../../assets/pd-site-icon-{32,180,192,270,512}.png
 *   ../../assets/pd-siteicon.png           512px copy used on the share cards and PDF
 *                                          (re-run covers/render and offers/render.js after)
 *
 * Each <text> is replaced in place by a <path> of its glyph outlines, keeping
 * its transform and filter, so the rest of the artwork is untouched. The
 * embedded @font-face (tens of KB) is then removed.
 *
 * Usage (from this folder, after npm install; see build-logo.js):
 *   node build-icon.js /path/to/pd-site-icon.svg
 */
const fs = require('fs');
const os = require('os');
const path = require('path');
const opentype = require('opentype.js');

const RENDER = path.join(__dirname, '..', '..', 'covers', 'render');
const { chromium } = require(require.resolve('playwright', { paths: [RENDER] }));
const sharp = require(require.resolve('sharp', { paths: [RENDER] }));
const ASSETS = path.join(__dirname, '..', '..', 'assets');
const SIZES = [32, 180, 192, 270, 512]; // what WordPress's site-icon tags ask for, plus a full-size copy

const src = process.argv[2];
if (!src || !fs.existsSync(src)) {
	console.error('Usage: node build-icon.js /path/to/pd-site-icon.svg');
	process.exit(1);
}

(async () => {
	const svg = fs.readFileSync(src, 'utf8').replace(/<\?xml[^>]*>\s*/, '');
	const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'pd-icon-'));

	const fonts = {};
	for (const m of svg.matchAll(/font-family:\s*"([^"]+)"[^}]*?src:\s*url\(data:[^;]+;(?:charset=[^;]+;)?base64,([A-Za-z0-9+/=]+)\)/g)) {
		const file = path.join(tmp, m[1].replace(/\W+/g, '-') + '.ttf');
		fs.writeFileSync(file, Buffer.from(m[2], 'base64'));
		fonts[m[1]] = opentype.loadSync(file);
	}

	const browser = await chromium.launch();
	const page = await browser.newPage();
	const html = path.join(tmp, 'icon.html');
	fs.writeFileSync(html, `<html><body style="margin:0">${svg}</body></html>`);
	await page.goto('file://' + html);
	await page.evaluate(() => document.fonts.ready);

	// Per-character positions in each text's own coordinates (its transform stays on the element).
	const texts = await page.evaluate(() => [...document.querySelectorAll('svg text')].map((t) => {
		const cs = getComputedStyle(t);
		const chars = [];
		const size = parseFloat(cs.fontSize);
		const str = t.textContent;
		for (let i = 0; i < t.getNumberOfChars(); i++) {
			const p = t.getStartPositionOfChar(i);
			chars.push({ ch: str[i], x: p.x, y: p.y, size });
		}
		return {
			family: cs.fontFamily.split(',')[0].replace(/["']/g, '').trim(),
			weight: +cs.fontWeight,
			fill: cs.fill,
			filter: (t.getAttribute('style') || '').match(/filter:\s*url\((?:&quot;|")?#([\w-]+)/)?.[1] || '',
			transform: t.getAttribute('transform') || '',
			chars,
		};
	}));

	let i = 0;
	let out = svg.replace(/<text\b[\s\S]*?<\/text>/g, () => {
		const t = texts[i++];
		const font = fonts[t.family];
		if (!font) throw new Error(`No embedded font for "${t.family}"`);
		let d = '';
		for (const c of t.chars) if (c.ch.trim()) d += font.charToGlyph(c.ch).getPath(c.x, c.y, c.size).toPathData(2);
		const regularOnly = !font.tables.os2 || font.tables.os2.usWeightClass < 600;
		const bold = t.weight >= 600 && regularOnly ? ` stroke="${t.fill}" stroke-width="${+(t.chars[0].size / 30).toFixed(3)}" stroke-linejoin="round"` : '';
		return `<path fill="${t.fill}"${bold}${t.filter ? ` filter="url(#${t.filter})"` : ''}${t.transform ? ` transform="${t.transform}"` : ''} d="${d}"/>`;
	});
	out = out
		.replace(/<style[^>]*>@font-face[\s\S]*?<\/style>/g, '')          // embedded font no longer needed
		.replace(/<bx:export>[\s\S]*?<\/bx:export>\s*/g, '')               // Boxy SVG export settings
		.replace(/\s(?:bx:[\w-]+|xmlns:bx)="[^"]*"/g, '');                 // Boxy SVG attributes
	out = `<!-- PowerData site icon, built by dev/logo/build-icon.js from ${path.basename(src)}. Letters outlined: no fonts needed. -->\n` + out;
	fs.writeFileSync(path.join(ASSETS, 'pd-site-icon.svg'), out);

	// PNGs, rendered from the outlined SVG at 2× then downscaled for clean edges.
	const big = await browser.newPage({ viewport: { width: 512, height: 512 }, deviceScaleFactor: 2 });
	await big.goto('file://' + path.join(ASSETS, 'pd-site-icon.svg'));
	const shot = await big.screenshot({ clip: { x: 0, y: 0, width: 512, height: 512 } });
	for (const s of SIZES) {
		await sharp(shot).resize(s, s).png({ compressionLevel: 9 }).toFile(path.join(ASSETS, `pd-site-icon-${s}.png`));
	}
	fs.copyFileSync(path.join(ASSETS, 'pd-site-icon-512.png'), path.join(ASSETS, 'pd-siteicon.png'));

	await browser.close();
	fs.rmSync(tmp, { recursive: true, force: true });
	console.log(`wrote assets/pd-site-icon.svg, assets/pd-site-icon-{${SIZES.join(',')}}.png, assets/pd-siteicon.png`);
})().catch((e) => { console.error(e); process.exit(1); });
