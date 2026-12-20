// Kişiye Özel Baskı tasarım ekranı: harf/isim, logo ve anahtarlık.
// Fiyat burada sadece gösterim içindir; sunucu aynı kurallarla yeniden hesaplar.
import * as THREE from 'three';
import { STLLoader } from 'three/examples/jsm/loaders/STLLoader.js';
import { mergeVertices } from 'three/examples/jsm/utils/BufferGeometryUtils.js';
import { Stage } from './stage.js';
import * as IM from './imaging.js';
import { ColorPanel } from './colorpanel.js';
import { fam, loadFont, fontPicker } from './fonts.js';

const cfg = window.P3DP;

function ready(fn) {
	if (document.readyState !== 'loading') fn();
	else document.addEventListener('DOMContentLoaded', fn);
}

const fmtNum = (n, d = 1) => (Math.round(n * 10 ** d) / 10 ** d).toLocaleString(cfg.locale);
const money = (n) => n.toLocaleString(cfg.locale, { maximumFractionDigits: 2 }) + ' ' + cfg.currency;

function bandPrice(bands, size) {
	const b = bands.slice().sort((a, c) => a.max - c.max);
	for (const x of b) if (size <= Number(x.max) + 1e-4) return Number(x.price);
	return Number(b[b.length - 1].price);
}

function debounce(fn, ms) {
	let t;
	return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); };
}

function material(hex) {
	return new THREE.MeshStandardMaterial({ color: new THREE.Color(hex), roughness: 0.42, metalness: 0.02 });
}

function meshFromPositions(pos, hex) {
	const g = new THREE.BufferGeometry();
	g.setAttribute('position', new THREE.BufferAttribute(pos, 3));
	g.computeVertexNormals();
	const m = new THREE.Mesh(g, material(hex));
	m.castShadow = true;
	m.userData.owned = true;
	return m;
}

/** Binary STL (yüzey normalleriyle). */
function stlBlob(positions) {
	const n = positions.length / 9;
	const buf = new ArrayBuffer(84 + n * 50);
	const dv = new DataView(buf);
	const head = 'Personalized 3D Prints';
	for (let i = 0; i < head.length; i++) dv.setUint8(i, head.charCodeAt(i));
	dv.setUint32(80, n, true);
	let o = 84;
	for (let t = 0; t < n; t++) {
		const p = positions.subarray(t * 9, t * 9 + 9);
		const ux = p[3] - p[0], uy = p[4] - p[1], uz = p[5] - p[2];
		const vx = p[6] - p[0], vy = p[7] - p[1], vz = p[8] - p[2];
		let nx = uy * vz - uz * vy, ny = uz * vx - ux * vz, nz = ux * vy - uy * vx;
		const l = Math.hypot(nx, ny, nz) || 1;
		dv.setFloat32(o, nx / l, true); dv.setFloat32(o + 4, ny / l, true); dv.setFloat32(o + 8, nz / l, true);
		for (let k = 0; k < 9; k++) dv.setFloat32(o + 12 + k * 4, p[k], true);
		dv.setUint16(o + 48, 0, true);
		o += 50;
	}
	return new Blob([buf], { type: 'model/stl' });
}

/** Yükleme boyutunu küçültmek için gzip (destekleyen tarayıcılarda). */
async function gzip(blob) {
	if (typeof CompressionStream === 'undefined') return blob;
	try {
		const out = await new Response(blob.stream().pipeThrough(new CompressionStream('gzip'))).blob();
		return new Blob([out], { type: 'application/gzip' });
	} catch (e) {
		return blob;
	}
}

/* ---------- Ana uygulama ---------- */

ready(() => {
	const root = document.querySelector('[data-p3dp]');
	const stageHost = document.querySelector('[data-p3dp-stage]');
	if (!cfg || !root || !stageHost) return;

	const type = cfg.type;
	const tcfg = cfg[type];
	const $ = (s) => root.querySelector(s);
	const form = root.closest('form');
	const button = form && form.querySelector('.single_add_to_cart_button');
	const qtyEl = form && form.querySelector('input.qty');
	const el = {
		text: $('#p3dp_text'),
		file: $('#p3dp_file'),
		fileInfo: $('[data-p3dp-file-info]'),
		size: $('#p3dp_size'),
		range: $('#p3dp_size_range'),
		sizeLabel: $('[data-p3dp-size-label]'),
		ncolors: $('#p3dp_ncolors'),
		colors: $('[data-p3dp-colors]'),
		plateColors: $('[data-p3dp-plate-color]'),
		perLetter: $('#p3dp_per_letter'),
		error: $('[data-p3dp-error]'),
		count: $('[data-p3dp-count]'),
		unit: $('[data-p3dp-unit]'),
		dims: $('[data-p3dp-dims]'),
		total: $('[data-p3dp-total]'),
		hColors: $('input[name=p3dp_colors]'),
		hPlate: $('input[name=p3dp_plate_color]'),
		hUpload: $('input[name=p3dp_upload]'),
		hDims: $('input[name=p3dp_dims]'),
		sourceRadios: root.querySelectorAll('input[name=p3dp_source]'),
	};

	const stage = new Stage(stageHost);
	stage.minFrame = type === 'keychain' ? 100 : type === 'logo' ? 180 : 300;
	stage.setLoading(false);

	const state = {
		colors: [],
		plateColor: (cfg.palette.find((p) => /beyaz/i.test(p.name)) || cfg.palette[0]).hex,
		raster: null,
		seg: null,
		file: null,
		built: [], // {positions, hex, label}
		dimsMm: [0, 0],
		valid: false,
		uploadedFor: null,
		font: 'nunito',
	};
	const orientRadios = root.querySelectorAll('input[name=p3dp_orient]');
	const orient = () => { const r = root.querySelector('input[name=p3dp_orient]:checked'); return r ? r.value : 'yatay'; };
	const sizeVal = () => {
		const v = parseFloat(String(el.size.value).replace(',', '.'));
		return isNaN(v) ? tcfg.min : v;
	};
	const source = () => {
		const r = Array.from(el.sourceRadios).find((x) => x.checked);
		return r ? r.value : type === 'logo' ? 'logo' : 'text';
	};
	// Anahtarlık: tasarım fiyatı (logo tarifesi ya da harf başı en küçük harf fiyatı) + zincir.
	const shapePrice = () => {
		const size = sizeVal();
		if (type !== 'keychain') return bandPrice(tcfg.bands, size);
		const chain = Number(tcfg.chain || 0);
		if (source() === 'text') {
			const n = Array.from(((el.text && el.text.value) || '').replace(/\s+/g, '')).length;
			return n * bandPrice(cfg.text.bands, Number(cfg.text.min)) + chain;
		}
		return bandPrice(cfg.logo.bands, size) + chain;
	};
	const showError = (msg) => {
		el.error.hidden = !msg;
		el.error.textContent = msg || '';
	};

	// Renk panelleri
	const colorPanel = new ColorPanel(el.colors, (targets) => {
		if (type === 'text') {
			const per = el.perLetter && el.perLetter.checked;
			state.colors = per ? targets.slice(1).map((t) => t.hex) : state.colors.map(() => targets[0].hex);
			if (!state.colors.length) state.colors = [targets[0].hex];
		} else {
			state.colors = targets.map((t) => t.hex);
		}
		recolor();
	});
	let platePanel = null;
	if (el.plateColors) {
		platePanel = new ColorPanel(el.plateColors, (t) => { state.plateColor = t[0].hex; recolor(); });
		platePanel.setTargets([{ label: __('Base', 'personalized-3d-prints'), hex: state.plateColor }]);
	}

	function recolor() {
		stage.content.traverse((o) => {
			if (!o.isMesh || o.userData.colorIndex === undefined) return;
			const hex = o.userData.colorIndex === 'plate' ? state.plateColor : state.colors[o.userData.colorIndex];
			if (hex) o.material.color.set(hex);
		});
		state.built.forEach((b) => { b.hex = b.colorIndex === 'plate' ? state.plateColor : state.colors[b.colorIndex]; });
		syncHidden();
		invalidateUpload();
	}

	function syncHidden() {
		el.hColors.value = JSON.stringify(state.colors);
		if (el.hPlate) el.hPlate.value = state.plateColor;
		el.hDims.value = state.dimsMm.map((v) => v.toFixed(1)).join('x');
	}

	function invalidateUpload() {
		state.uploadedFor = null;
		el.hUpload.value = '';
	}

	/* ----- Harf / isim ----- */
	const set = cfg.text && cfg.text.set;
	const loader = new STLLoader();
	const geoCache = new Map();
	function letterGeo(ch) {
		if (!geoCache.has(ch)) {
			const info = set.letters[ch];
			geoCache.set(ch, fetch(set.meshBase + info.s + '.stl')
				.then((r) => r.arrayBuffer())
				.then((buf) => {
					let g = loader.parse(buf);
					g.deleteAttribute('normal');
					g = mergeVertices(g, 0.5);
					g.computeVertexNormals();
					return g;
				}));
		}
		return geoCache.get(ch);
	}
	const normalizeText = (raw) => raw.replace(/\s+/g, ' ').trim().toLocaleUpperCase(cfg.trUpper ? 'tr-TR' : 'en-US');

	let buildSeq = 0;
	async function buildText() {
		const seq = ++buildSeq;
		const text = normalizeText(el.text.value);
		const chars = Array.from(text);
		const missing = [...new Set(chars.filter((c) => c !== ' ' && !set.letters[c]))];
		const letters = chars.filter((c) => c !== ' ' && set.letters[c]);
		const size = sizeVal();
		const errs = [];
		if (missing.length) errs.push(__('These characters cannot be printed:', 'personalized-3d-prints') + ' ' + missing.join(' '));
		if (chars.length > tcfg.maxChars) errs.push(sprintf(/* translators: %d: maximum characters */ __('You can type at most %d characters.', 'personalized-3d-prints'), tcfg.maxChars));

		// Renk hedefleri: harf sayısı değiştikçe mevcut renkleri koru.
		const base = state.colors[0] || tcfg.defaultColor;
		while (state.colors.length < letters.length) state.colors.push(el.perLetter && el.perLetter.checked ? base : base);
		state.colors.length = letters.length;
		const per = el.perLetter && el.perLetter.checked;
		if (!per) state.colors = state.colors.map(() => base);
		colorPanel.setTargets(per
			? [{ label: __('All', 'personalized-3d-prints'), hex: base, all: true }].concat(letters.map((c, i) => ({ label: c, hex: state.colors[i] })))
			: [{ label: __('Color', 'personalized-3d-prints'), hex: base, all: true }]);

		const scale = (size * 10) / set.refHeight;
		const gap = set.refHeight * 0.06;
		const space = set.refHeight * 0.45;
		stage.setLoading(letters.length > 0);
		const geos = await Promise.all(letters.map(letterGeo));
		if (seq !== buildSeq) return;
		stage.clear();
		const group = new THREE.Group();
		let x = 0, li = 0, first = true;
		for (const c of chars) {
			if (c === ' ') { x += space; continue; }
			if (!set.letters[c]) continue;
			if (!first) x += gap;
			first = false;
			const info = set.letters[c];
			const m = new THREE.Mesh(geos[li], material(state.colors[li]));
			m.castShadow = true;
			m.userData.colorIndex = li;
			m.position.set(x, info.y0, 0);
			group.add(m);
			x += info.w;
			li++;
		}
		group.scale.setScalar(scale);
		stage.content.add(group);
		stage.content.position.set(0, 0, 0);
		const box = new THREE.Box3().setFromObject(group);
		const sz = box.getSize(new THREE.Vector3());
		state.dimsMm = [sz.x, sz.y];
		stage.setLoading(false);
		stage.update(letters.length ? sprintf(/* translators: 1: width, 2: letter height */ __('Width %1$s cm · Letter height %2$s cm', 'personalized-3d-prints'), fmtNum(sz.x / 10), fmtNum(size)) : '');

		state.valid = letters.length > 0 && !errs.length;
		showError(errs.join(' '));
		const unit = bandPrice(tcfg.bands, size);
		el.count.textContent = letters.length;
		el.unit.textContent = money(unit);
		el.dims.textContent = letters.length ? `${fmtNum(sz.x / 10)} × ${fmtNum(sz.y / 10)} cm` : '-';
		setTotal(letters.length ? unit * letters.length : 0);
		syncHidden();
	}

	/* ----- Logo ve anahtarlık ----- */
	async function onFile() {
		const f = el.file.files[0];
		state.file = null;
		state.raster = null;
		if (!f) return rebuild();
		const maxB = cfg.maxUploadMb * 1024 * 1024;
		if (!/^image\/(png|jpeg)$/.test(f.type)) {
			el.file.value = '';
			showError(__('You can only upload JPG or PNG files.', 'personalized-3d-prints'));
			return;
		}
		if (f.size > maxB) {
			el.file.value = '';
			showError(sprintf(/* translators: %s: size in MB */ __('The file can be at most %s MB.', 'personalized-3d-prints'), cfg.maxUploadMb));
			return;
		}
		try {
			const { img } = await IM.loadImageFile(f);
			if (Math.max(img.naturalWidth, img.naturalHeight) < cfg.minPixels) {
				el.file.value = '';
				showError(sprintf(/* translators: %d: pixels */ __('The image is too small. It must be at least %d pixels wide or high.', 'personalized-3d-prints'), cfg.minPixels));
				return;
			}
			state.file = f;
			state.raster = IM.rasterize(img, tcfg.cells);
			if (el.fileInfo) el.fileInfo.textContent = `${f.name} · ${img.naturalWidth}×${img.naturalHeight} px · ${(f.size / 1024 / 1024).toFixed(1)} MB`;
			state.seg = null;
			state.colors = [];
			rebuild();
		} catch (e) {
			showError(e.message);
		}
	}

	function segmentNow() {
		const k = el.ncolors ? parseInt(el.ncolors.value, 10) || 1 : 1;
		const seg = IM.segment(state.raster, k === 1 ? 4 : k); // tek renkte en baskın rengi öner
		if (k === 1 && !seg.empty) {
			// Tek renk: bütün logo tek parça.
			for (let i = 0; i < seg.labels.length; i++) if (seg.labels[i] >= 0) seg.labels[i] = 0;
			seg.colors = seg.colors.slice(0, 1);
		}
		state.seg = seg;
		state.segK = k;
		state.colors = seg.colors.map((c, i) => state.colors[i] || IM.rgbToHex(c));
	}

	function setTotal(v) {
		const qty = qtyEl ? Math.max(1, parseInt(qtyEl.value, 10) || 1) : 1;
		el.total.textContent = v ? money(v * qty) + (qty > 1 ? ' (' + sprintf(/* translators: %d: quantity */ __('%d pcs', 'personalized-3d-prints'), qty) + ')' : '') : '-';
		if (button) button.disabled = !state.valid;
	}

	function buildShape() {
		const size = sizeVal();
		const src = type === 'logo' ? 'logo' : source();
		root.classList.toggle('is-source-text', src === 'text');
		root.classList.toggle('is-source-logo', src === 'logo');
		stage.clear();
		stage.content.position.set(0, 0, 0);
		state.built = [];
		let regions; // {w,h,labels,colors}
		const errs = [];

		if (src === 'logo') {
			if (!state.raster) {
				state.valid = false;
				stage.update('');
				showError('');
				el.dims.textContent = '-';
				setTotal(0);
				colorPanel.setTargets([]);
				return;
			}
			const k = el.ncolors ? parseInt(el.ncolors.value, 10) || 1 : 1;
			if (!state.seg || state.segK !== k) segmentNow();
			if (state.seg.empty || !state.seg.colors.length) {
				errs.push(__('No shape separate from the background was found in the logo. Try an image with a plain or transparent background.', 'personalized-3d-prints'));
			}
			regions = state.seg;
		} else {
			const t = el.text.value.trim();
			if (!t) {
				state.valid = false;
				stage.update('');
				el.dims.textContent = '-';
				setTotal(0);
				colorPanel.setTargets([{ label: __('Text', 'personalized-3d-prints'), hex: state.colors[0] || tcfg.defaultColor }]);
				return;
			}
			const m = IM.textMask(t, tcfg.cells, type === 'keychain' ? fam(state.font) : '');
			regions = { w: m.w, h: m.h, labels: Int16Array.from(m.mask, (v) => (v ? 0 : -1)), colors: [[30, 30, 30]] };
			state.colors = [state.colors[0] || tcfg.defaultColor];
		}

		if (!errs.length) {
			const n = regions.colors.length;
			colorPanel.setTargets(regions.colors.map((_, i) => ({ label: n > 1 ? sprintf(/* translators: %d: color number */ __('Color %d', 'personalized-3d-prints'), i + 1) : src === 'text' ? __('Text', 'personalized-3d-prints') : __('Logo', 'personalized-3d-prints'), hex: state.colors[i] })));
			if (type === 'keychain' && src === 'text' && orient() === 'dikey') {
				// Dikey anahtarlık: tasarım saat yönünde 90° döner, yazı yukarıdan aşağı okunur, halka üstte kalır.
				const { w, h, labels } = regions;
				const rot = new Int16Array(w * h);
				for (let y = 0; y < w; y++) for (let x = 0; x < h; x++) rot[y * h + x] = labels[(h - 1 - x) * w + y];
				regions = { ...regions, w: h, h: w, labels: rot };
			}
			const union = IM.cropMask({ w: regions.w, h: regions.h, mask: Uint8Array.from(regions.labels, (v) => (v >= 0 ? 1 : 0)) });
			// Etiketleri kırpılmış alana taşı.
			const crop = (lab) => {
				const out = new Uint8Array(union.w * union.h);
				for (let y = 0; y < union.h; y++) for (let x = 0; x < union.w; x++) {
					out[y * union.w + x] = regions.labels[(y + union.y0) * regions.w + x + union.x0] === lab ? 1 : 0;
				}
				return out;
			};

			if (type === 'logo') {
				const cell = (size * 10) / Math.max(union.w, union.h);
				const ox = (-union.w * cell) / 2;
				for (let i = 0; i < n; i++) {
					const pos = IM.gridMesh({ w: union.w, h: union.h, mask: crop(i) }, cell, 0, tcfg.thickness, ox, 0);
					state.built.push({ positions: pos, colorIndex: i, label: `renk${i + 1}` });
				}
				state.dimsMm = [union.w * cell, union.h * cell];
			} else {
				// Anahtarlık: taban plaka (yazı/logo etrafı) + delikli kulak + üstte kabartma.
				const big = Math.max(union.w, union.h);
				const pad = Math.round(big * 0.08) + 2;
				const tabR = Math.max(6, Math.round(big * 0.12));
				const top = pad + Math.round(tabR * 1.5);
				const padded = IM.padMask(union, pad, top, pad, pad);
				const plate = IM.dilate(padded, pad * 0.85);
				const hx = padded.w / 2, hy = top - pad * 0.85 - tabR * 0.25;
				IM.addTab(plate, hx, hy, tabR, tabR * 0.5);
				const pc = IM.cropMask(plate);
				const cell = (size * 10) / Math.max(pc.w, pc.h);
				const ox = (-pc.w * cell) / 2;
				state.built.push({ positions: IM.gridMesh(pc, cell, 0, tcfg.plate, ox, 0), colorIndex: 'plate', label: 'taban' });
				for (let i = 0; i < n; i++) {
					const lm = IM.padMask({ w: union.w, h: union.h, mask: crop(i) }, pad, top, pad, pad);
					// plaka kırpmasıyla hizala
					const cm = new Uint8Array(pc.w * pc.h);
					for (let y = 0; y < pc.h; y++) for (let x = 0; x < pc.w; x++) cm[y * pc.w + x] = lm.mask[(y + pc.y0) * lm.w + x + pc.x0] || 0;
					state.built.push({ positions: IM.gridMesh({ w: pc.w, h: pc.h, mask: cm }, cell, tcfg.plate, tcfg.plate + tcfg.relief, ox, 0), colorIndex: i, label: `kabartma${i + 1}` });
				}
				state.dimsMm = [pc.w * cell, pc.h * cell];
				// Halka ve zincir (sadece önizleme)
				const holeX = ox + (hx - pc.x0) * cell;
				const holeY = (pc.h - (hy - pc.y0)) * cell;
				addKeyring(holeX, holeY, tabR * 0.5 * cell);
			}
			state.built.forEach((b) => {
				b.hex = b.colorIndex === 'plate' ? state.plateColor : state.colors[b.colorIndex];
				const m = meshFromPositions(b.positions, b.hex);
				m.userData.colorIndex = b.colorIndex;
				stage.content.add(m);
			});
		}

		const [w, h] = state.dimsMm;
		stage.update(state.built.length ? `${fmtNum(w / 10)} × ${fmtNum(h / 10)} cm` : '');
		state.valid = state.built.length > 0 && !errs.length;
		showError(errs.join(' '));
		const price = shapePrice();
		el.unit.textContent = money(price);
		el.dims.textContent = state.built.length ? `${fmtNum(w / 10)} × ${fmtNum(h / 10)} cm` : '-';
		setTotal(state.valid ? price : 0);
		syncHidden();
	}

	function addKeyring(x, y, holeR) {
		const steel = new THREE.MeshStandardMaterial({ color: 0xd9dce1, metalness: 1, roughness: 0.22 });
		const ring = new THREE.Group();
		const wire = 0.9;
		const R = Math.max(7, holeR * 2.4);
		const zc = tcfg.plate / 2;
		const t1 = new THREE.Mesh(new THREE.TorusGeometry(R, wire, 12, 48), steel);
		t1.rotation.y = Math.PI / 2;
		t1.position.set(x, y + R - holeR * 0.6, zc);
		ring.add(t1);
		let cy = y + 2 * R - holeR * 0.6;
		for (let i = 0; i < 3; i++) {
			const link = new THREE.Mesh(new THREE.TorusGeometry(3.2, 0.8, 10, 24), steel);
			link.scale.set(1, 1.7, 1);
			if (i % 2 === 0) link.rotation.y = Math.PI / 2;
			link.position.set(x, cy + 4.4, zc);
			ring.add(link);
			cy += 8;
		}
		const big = new THREE.Mesh(new THREE.TorusGeometry(13, 1.1, 14, 64), steel);
		big.position.set(x, cy + 12.5, zc);
		ring.add(big);
		ring.traverse((o) => { if (o.isMesh) { o.castShadow = true; o.userData.owned = true; } });
		stage.content.add(ring);
	}

	const rebuild = debounce(() => {
		invalidateUpload();
		if (type === 'text') buildText();
		else buildShape();
	}, 60);

	/* ----- Boyut ve olaylar ----- */
	function syncSize(src, dst) {
		dst.value = src.value;
		el.sizeLabel.textContent = fmtNum(sizeVal());
		rebuild();
	}
	el.size.addEventListener('input', () => syncSize(el.size, el.range));
	el.range.addEventListener('input', () => syncSize(el.range, el.size));
	if (el.text) el.text.addEventListener('input', rebuild);
	if (el.file) el.file.addEventListener('change', onFile);
	if (el.ncolors) el.ncolors.addEventListener('change', () => { state.colors = []; rebuild(); });
	if (el.perLetter) el.perLetter.addEventListener('change', rebuild);
	el.sourceRadios.forEach((r) => r.addEventListener('change', () => { state.colors = []; rebuild(); }));
	orientRadios.forEach((r) => r.addEventListener('change', rebuild));
	const hFont = $('input[name=p3dp_font]');
	if (hFont) {
		fontPicker($('[data-p3dp-fonts]'), hFont, (k) => { state.font = k; rebuild(); });
		state.font = hFont.value;
		loadFont(state.font).then(() => rebuild());
	}
	if (qtyEl) ['input', 'change'].forEach((e) => qtyEl.addEventListener(e, () => setTotal(type === 'text'
		? bandPrice(tcfg.bands, sizeVal()) * (parseInt(el.count.textContent, 10) || 0)
		: state.valid ? shapePrice() : 0)));

	/* ----- Sepete eklerken dosyaları yükle ----- */
	let submitting = false;
	if (form) {
		form.addEventListener('submit', async (ev) => {
			if (submitting) return;
			if (!state.valid) { ev.preventDefault(); return; }
			if (state.uploadedFor) return; // yüklendi, normal gönder
			ev.preventDefault();
			if (button) { button.disabled = true; button.classList.add('loading'); }
			showError('');
			try {
				const fd = new FormData();
				fd.append('action', 'p3dp_upload');
				fd.append('type', type);
				if (type !== 'text' && source() === 'logo' && state.file) fd.append('logo', state.file);
				for (let i = 0; i < state.built.length; i++) {
					const b = state.built[i];
					const blob = await gzip(stlBlob(b.positions));
					fd.append('stl_' + i, blob, (b.label || 'parca' + i) + (blob.type === 'application/gzip' ? '.stl.gz' : '.stl'));
				}
				const shot = await (await fetch(stage.snapshot())).blob();
				fd.append('preview', shot, 'onizleme.png');
				const res = await fetch(cfg.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
				const json = await res.json().catch(() => null);
				if (!json || !json.success) throw new Error((json && json.data && json.data.message) || __('The files could not be uploaded, please try again.', 'personalized-3d-prints'));
				el.hUpload.value = json.data.token;
				state.uploadedFor = json.data.token;
				if (!form.querySelector('input[name="add-to-cart"]') && button && button.name === 'add-to-cart') {
					const h = document.createElement('input');
					h.type = 'hidden';
					h.name = 'add-to-cart';
					h.value = button.value;
					form.appendChild(h);
				}
				submitting = true;
				form.submit();
			} catch (e) {
				if (type === 'text') { // harf siparişinde önizleme olmadan da devam et
					submitting = true;
					if (!form.querySelector('input[name="add-to-cart"]') && button) {
						const h = document.createElement('input');
						h.type = 'hidden'; h.name = 'add-to-cart'; h.value = button.value; form.appendChild(h);
					}
					form.submit();
					return;
				}
				showError(e.message);
				if (button) { button.disabled = false; button.classList.remove('loading'); }
			}
		});
	}

	el.sizeLabel.textContent = fmtNum(sizeVal());
	if (type === 'text') state.colors = [tcfg.defaultColor];
	rebuild();
});
