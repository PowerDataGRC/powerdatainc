/**
 * Builds the site logo files from the designer's SVG (e.g. PD-logo.svg):
 *   ../../assets/pd-logo.svg         full logo with tagline, transparent (footer)
 *   ../../assets/pd-logo-header.svg  without the tagline, transparent (header)
 *   ../../assets/pd-logo-card.png    full logo on its dark background, 960px wide (JSON-LD)
 *
 * The source sets its text in fonts a browser may not have (an embedded
 * HandelGothic BT face, plus Quicksand and Nunito). Every glyph is converted to
 * an outline, placed where Chromium lays it out, so the logo renders the same
 * everywhere with no font files. The source's own background box is dropped
 * for the transparent versions.
 *
 * Usage (from this folder; Playwright + Sharp come from ../../covers/render):
 *   npm install
 *   node build-logo.js /path/to/pd-logo.svg
 *
 * The displayed size on the site is set in style.css (.pd-logo-header,
 * .pd-logo-full), not by the source's canvas size.
 */
const fs = require('fs');
const os = require('os');
const path = require('path');
const opentype = require('opentype.js');

const RENDER = path.join(__dirname, '..', '..', 'covers', 'render');
const { chromium } = require(require.resolve('playwright', { paths: [RENDER] }));
const sharp = require(require.resolve('sharp', { paths: [RENDER] }));
const ASSETS = path.join(__dirname, '..', '..', 'assets');
const FS_DIR = path.join(__dirname, 'node_modules', '@fontsource');

const src = process.argv[2];
if (!src || !fs.existsSync(src)) {
	console.error('Usage: node build-logo.js /path/to/PD-logo.svg');
	process.exit(1);
}

// Fonts the source names but doesn't embed.
const webFonts = {
	Quicksand: { weight: 700, file: path.join(FS_DIR, 'quicksand/files/quicksand-latin-700-normal.woff') },
	Nunito: { weight: 900, file: path.join(FS_DIR, 'nunito/files/nunito-latin-900-normal.woff') },
};

(async () => {
	let svg = fs.readFileSync(src, 'utf8').replace(/<\?xml[^>]*>/, '');
	const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'pd-logo-'));

	// Embedded faces (data: URIs) → files opentype.js can read.
	const fonts = {};
	for (const m of svg.matchAll(/font-family:\s*"([^"]+)"[^}]*?src:\s*url\(data:[^;]+;(?:charset=[^;]+;)?base64,([A-Za-z0-9+/=]+)\)/g)) {
		const file = path.join(tmp, m[1].replace(/\W+/g, '-') + '.ttf');
		fs.writeFileSync(file, Buffer.from(m[2], 'base64'));
		fonts[m[1]] = opentype.loadSync(file);
	}
	const faces = Object.entries(webFonts).map(([name, f]) => {
		fonts[name] = opentype.loadSync(f.file);
		return `@font-face{font-family:"${name}";font-weight:${f.weight};src:url(file://${f.file})}`;
	}).join('');
	svg = svg.includes('</style>') ? svg.replace('</style>', faces + '</style>') : svg.replace('<defs>', `<defs><style>${faces}</style>`);

	const browser = await chromium.launch();
	const page = await browser.newPage();
	const html = path.join(tmp, 'source.html');
	fs.writeFileSync(html, `<html><body style="margin:0">${svg}</body></html>`);
	await page.goto('file://' + html);
	await page.evaluate(() => document.fonts.ready);

	// Transforms in the root SVG's user space; per-character positions and sizes.
	const layout = await page.evaluate(() => {
		const root = document.querySelector('svg');
		const ctm = (e) => { const c = root.getScreenCTM().inverse().multiply(e.getScreenCTM()); return [c.a, c.b, c.c, c.d, c.e, c.f]; };
		const shapes = [...root.querySelectorAll(':scope > path')].map((e) => ({ d: e.getAttribute('d'), fill: getComputedStyle(e).fill, ctm: ctm(e) }));
		const texts = [...root.querySelectorAll(':scope > text')].map((t) => {
			const sizes = [];
			const walk = (n, size) => {
				if (n.nodeType === 3) { for (const ch of n.data) sizes.push({ ch, size }); return; }
				const s = parseFloat(getComputedStyle(n).fontSize);
				n.childNodes.forEach((c) => walk(c, s));
			};
			walk(t, parseFloat(getComputedStyle(t).fontSize));
			const cs = getComputedStyle(t);
			return {
				family: cs.fontFamily.split(',')[0].replace(/["']/g, '').trim(),
				weight: +cs.fontWeight,
				fill: cs.fill,
				shadow: /filter/.test(t.getAttribute('style') || ''),
				ctm: ctm(t),
				chars: sizes.map((c, i) => { const p = t.getStartPositionOfChar(i); return { ...c, x: p.x, y: p.y }; }),
			};
		});
		return { shapes, texts };
	});

	const n = (v) => +v.toFixed(3);
	const mat = (c) => `matrix(${c.map(n).join(' ')})`;
	const shapes = layout.shapes.map((s) => `<path fill="${s.fill}" transform="${mat(s.ctm)}" d="${s.d}"/>`).join('');
	const texts = layout.texts.map((t) => {
		const font = fonts[t.family];
		if (!font) throw new Error(`No font file for "${t.family}"`);
		let d = '';
		for (const c of t.chars) if (c.ch.trim()) d += font.charToGlyph(c.ch).getPath(c.x, c.y, c.size).toPathData(2);
		// A bold request on a regular-only face: Chromium fakes it by emboldening ~1/30 of the size.
		const regularOnly = !font.tables.os2 || font.tables.os2.usWeightClass < 600;
		const bold = t.weight >= 600 && regularOnly ? ` stroke="${t.fill}" stroke-width="${n(t.chars[0].size / 30)}" stroke-linejoin="round"` : '';
		return `<path fill="${t.fill}"${bold}${t.shadow ? ' filter="url(#pd-shadow)"' : ''} transform="${mat(t.ctm)}" d="${d}"/>`;
	});
	const [wordmark, solutions, ...rest] = texts; // source order: PowerData, Solutions Inc., tagline

	const defs = '<defs><filter id="pd-shadow" x="-10%" y="-30%" width="130%" height="190%" color-interpolation-filters="sRGB"><feDropShadow dx="1" dy="3" stdDeviation="0" flood-color="#000" flood-opacity=".3"/></filter></defs>';
	const note = `<!-- PowerData Solutions logo, built by dev/logo/build-logo.js from ${path.basename(src)}. Text is outlined: no fonts needed. -->\n`;
	const fit = async (body) => {
		await page.setContent(`<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 320 90">${defs}<g id="g">${body}</g></svg>`);
		const b = await page.evaluate(() => { const r = document.getElementById('g').getBBox(); return [r.x, r.y, r.width, r.height]; });
		const vb = [b[0] - 2, b[1] - 2, b[2] + 5, b[3] + 7].map((v) => +v.toFixed(2)); // room for the 1,3 shadow
		return `${note}<svg xmlns="http://www.w3.org/2000/svg" viewBox="${vb.join(' ')}" width="${vb[2]}" height="${vb[3]}" role="img" aria-label="PowerData Solutions Inc.">${defs}${body}</svg>\n`;
	};
	const full = shapes + texts.join('');
	fs.writeFileSync(path.join(ASSETS, 'pd-logo.svg'), await fit(full));
	fs.writeFileSync(path.join(ASSETS, 'pd-logo-header.svg'), await fit(shapes + wordmark + solutions));

	// Card: the full logo on the source's dark gradient, framed around the
	// artwork itself (the source canvas and its background box can be any size).
	// Search engines show logos on white, so this version keeps a background.
	const bg = (svg.match(/<linearGradient id="pdBg"[\s\S]*?<\/linearGradient>/) || [''])[0];
	await page.setContent(`<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 2000 2000">${defs}<g id="g">${full}</g></svg>`);
	const bb = await page.evaluate(() => { const r = document.getElementById('g').getBBox(); return [r.x, r.y, r.width, r.height]; });
	const padX = bb[2] * 0.06, padY = bb[3] * 0.18;
	const cv = [bb[0] - padX, bb[1] - padY, bb[2] + padX * 2, bb[3] + padY * 2 + 3];
	const card = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="${cv.join(' ')}" width="960" height="${Math.round(960 * cv[3] / cv[2])}"><defs>${bg}</defs><rect x="${cv[0]}" y="${cv[1]}" width="${cv[2]}" height="${cv[3]}" fill="${bg ? 'url(#pdBg)' : '#0F1B2D'}"/>${defs}${full}</svg>`;
	await page.setContent(`<body style="margin:0">${card}</body>`);
	await sharp(await page.locator('svg').screenshot()).png({ compressionLevel: 9 }).toFile(path.join(ASSETS, 'pd-logo-card.png'));

	await browser.close();
	fs.rmSync(tmp, { recursive: true, force: true });
	console.log('wrote assets/pd-logo.svg, assets/pd-logo-header.svg, assets/pd-logo-card.png');
})().catch((e) => { console.error(e); process.exit(1); });
