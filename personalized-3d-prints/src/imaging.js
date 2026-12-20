// Görselden 3D'ye: arka planı ayıklama, renkleri gruplama, maske ve ızgara tabanlı katı model üretimi.

/** Bir File'ı HTMLImageElement olarak yükler. */
export function loadImageFile(file) {
	return new Promise((resolve, reject) => {
		const url = URL.createObjectURL(file);
		const img = new Image();
		img.onload = () => resolve({ img, url });
		img.onerror = () => {
			URL.revokeObjectURL(url);
			reject(new Error(__('The image could not be read.', 'personalized-3d-prints')));
		};
		img.src = url;
	});
}

/** Görseli en uzun kenarı `cells` olacak şekilde küçültüp RGBA verisini döner. */
export function rasterize(img, cells) {
	const r = Math.min(1, cells / Math.max(img.naturalWidth, img.naturalHeight));
	const w = Math.max(1, Math.round(img.naturalWidth * r));
	const h = Math.max(1, Math.round(img.naturalHeight * r));
	const c = document.createElement('canvas');
	c.width = w;
	c.height = h;
	const ctx = c.getContext('2d', { willReadFrequently: true });
	ctx.drawImage(img, 0, 0, w, h);
	return { w, h, data: ctx.getImageData(0, 0, w, h).data };
}

/** Yazıyı kalın yazı tipiyle çizip maske üretir (anahtarlıkta isim için). */
export function textMask(text, cells, family = '') {
	const font = family ? `normal 200px "${family}", "Arial Black", Arial, sans-serif` : '900 200px "Arial Rounded MT Bold", "Arial Black", "Helvetica Neue", Arial, sans-serif';
	const c = document.createElement('canvas');
	const ctx = c.getContext('2d', { willReadFrequently: true });
	ctx.font = font;
	const m = ctx.measureText(text);
	const tw = Math.ceil(m.width) + 80;
	const th = 320; // el yazısı fontlarının uzun kuyrukları için pay
	const r = Math.min(1, cells / Math.max(tw, th));
	c.width = Math.max(1, Math.round(tw * r));
	c.height = Math.max(1, Math.round(th * r));
	ctx.scale(r, r);
	ctx.font = font;
	ctx.textBaseline = 'middle';
	ctx.fillStyle = '#000';
	ctx.fillText(text, 40, th / 2 + 6);
	const d = ctx.getImageData(0, 0, c.width, c.height).data;
	const mask = new Uint8Array(c.width * c.height);
	for (let i = 0; i < mask.length; i++) mask[i] = d[i * 4 + 3] > 110 ? 1 : 0;
	return cropMask({ w: c.width, h: c.height, mask });
}

function dist2(a, b) {
	const dr = a[0] - b[0], dg = a[1] - b[1], db = a[2] - b[2];
	return dr * dr + dg * dg + db * db;
}

/**
 * Logoyu renk bölgelerine ayırır.
 * Saydam PNG'lerde saydam kısımlar, diğerlerinde kenar rengine yakın pikseller arka plan sayılır.
 * @returns {{w,h,labels:Int16Array,colors:number[][],bgRemoved:boolean}}
 */
export function segment(raster, k) {
	const { w, h, data } = raster;
	const n = w * h;
	let transparent = 0;
	for (let i = 0; i < n; i++) if (data[i * 4 + 3] < 128) transparent++;
	const fg = new Uint8Array(n);
	if (transparent > n * 0.02) {
		for (let i = 0; i < n; i++) fg[i] = data[i * 4 + 3] >= 128 ? 1 : 0;
	} else {
		// Kenar piksellerinin ortanca rengi arka plan.
		const border = [];
		for (let x = 0; x < w; x++) { border.push(x, (h - 1) * w + x); }
		for (let y = 0; y < h; y++) { border.push(y * w, y * w + w - 1); }
		const ch = [0, 1, 2].map((c) => border.map((i) => data[i * 4 + c]).sort((a, b) => a - b)[border.length >> 1]);
		const t = 48 * 48;
		for (let i = 0; i < n; i++) {
			fg[i] = dist2([data[i * 4], data[i * 4 + 1], data[i * 4 + 2]], ch) > t ? 1 : 0;
		}
	}

	// k-means (renk grupları)
	const pts = [];
	for (let i = 0; i < n; i++) if (fg[i]) pts.push(i);
	const labels = new Int16Array(n).fill(-1);
	if (!pts.length) return { w, h, labels, colors: [], empty: true };
	const px = (i) => [data[i * 4], data[i * 4 + 1], data[i * 4 + 2]];
	const step = Math.max(1, Math.floor(pts.length / 6000));
	const sample = [];
	for (let i = 0; i < pts.length; i += step) sample.push(px(pts[i]));
	// Başlangıç merkezleri: logoda en çok kullanılan renkler (küçük kenar pikselleri hariç), birbirinden en uzak olanlar.
	const hist = new Map();
	for (const i of pts) {
		const key = (data[i * 4] >> 4) << 8 | (data[i * 4 + 1] >> 4) << 4 | (data[i * 4 + 2] >> 4);
		const e = hist.get(key) || { n: 0, r: 0, g: 0, b: 0 };
		e.n++; e.r += data[i * 4]; e.g += data[i * 4 + 1]; e.b += data[i * 4 + 2];
		hist.set(key, e);
	}
	const bins = Array.from(hist.values()).filter((e) => e.n >= pts.length * 0.01).sort((a, b) => b.n - a.n)
		.map((e) => [e.r / e.n, e.g / e.n, e.b / e.n]);
	if (!bins.length) bins.push(sample[0]);
	const centers = [bins[0]];
	while (centers.length < k) {
		let best = null, bd = -1;
		for (const p of bins) {
			const d = Math.min(...centers.map((c) => dist2(p, c)));
			if (d > bd) { bd = d; best = p; }
		}
		if (!best || bd < 30 * 30) break; // daha fazla ayrı renk yok
		centers.push(best.slice());
	}
	for (let it = 0; it < 12; it++) {
		const sum = centers.map(() => [0, 0, 0, 0]);
		for (const p of sample) {
			let bi = 0, bd = Infinity;
			centers.forEach((c, ci) => { const d = dist2(p, c); if (d < bd) { bd = d; bi = ci; } });
			sum[bi][0] += p[0]; sum[bi][1] += p[1]; sum[bi][2] += p[2]; sum[bi][3]++;
		}
		sum.forEach((s, ci) => { if (s[3]) centers[ci] = [s[0] / s[3], s[1] / s[3], s[2] / s[3]]; });
	}
	for (const i of pts) {
		const p = px(i);
		let bi = 0, bd = Infinity;
		centers.forEach((c, ci) => { const d = dist2(p, c); if (d < bd) { bd = d; bi = ci; } });
		labels[i] = bi;
	}
	majorityFilter(labels, w, h);
	// Boş kalan grupları at, büyükten küçüğe sırala.
	const counts = centers.map(() => 0);
	for (let i = 0; i < n; i++) if (labels[i] >= 0) counts[labels[i]]++;
	// Çok küçük gruplar (genelde kenar yumuşatma pikselleri) en yakın büyük gruba katılır.
	const total = counts.reduce((a, b) => a + b, 0);
	const big = centers.map((_, i) => i).filter((i) => counts[i] >= total * 0.04);
	if (big.length) {
		const merge = centers.map((c, i) => (big.includes(i) ? i : big.reduce((b, j) => (dist2(c, centers[j]) < dist2(c, centers[b]) ? j : b), big[0])));
		for (let i = 0; i < n; i++) if (labels[i] >= 0) labels[i] = merge[labels[i]];
		counts.fill(0);
		for (let i = 0; i < n; i++) if (labels[i] >= 0) counts[labels[i]]++;
	}
	const order = centers.map((_, i) => i).filter((i) => counts[i] > 0).sort((a, b) => counts[b] - counts[a]);
	const remap = new Int16Array(centers.length).fill(-1);
	order.forEach((old, ni) => { remap[old] = ni; });
	for (let i = 0; i < n; i++) if (labels[i] >= 0) labels[i] = remap[labels[i]];
	const colors = order.map((i) => centers[i].map(Math.round));
	return { w, h, labels, colors };
}

/** Tek piksellik kırıntıları temizler (3x3 çoğunluk). */
function majorityFilter(labels, w, h) {
	const src = labels.slice();
	for (let y = 0; y < h; y++) {
		for (let x = 0; x < w; x++) {
			const tally = new Map();
			for (let dy = -1; dy <= 1; dy++) for (let dx = -1; dx <= 1; dx++) {
				const xx = x + dx, yy = y + dy;
				const v = xx < 0 || yy < 0 || xx >= w || yy >= h ? -1 : src[yy * w + xx];
				tally.set(v, (tally.get(v) || 0) + 1);
			}
			let best = src[y * w + x], bc = 0;
			tally.forEach((c, v) => { if (c > bc) { bc = c; best = v; } });
			if (bc >= 6) labels[y * w + x] = best;
		}
	}
}

/** Etiketlerden tek bir renk grubunun maskesi. */
export function labelMask(seg, label) {
	const m = new Uint8Array(seg.w * seg.h);
	for (let i = 0; i < m.length; i++) m[i] = label === 'any' ? (seg.labels[i] >= 0 ? 1 : 0) : (seg.labels[i] === label ? 1 : 0);
	return m;
}

/** Maskeyi boş kenarlardan kırpar. */
export function cropMask({ w, h, mask }) {
	let x0 = w, y0 = h, x1 = -1, y1 = -1;
	for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) if (mask[y * w + x]) {
		if (x < x0) x0 = x; if (x > x1) x1 = x; if (y < y0) y0 = y; if (y > y1) y1 = y;
	}
	if (x1 < 0) return { w: 1, h: 1, mask: new Uint8Array(1) };
	const nw = x1 - x0 + 1, nh = y1 - y0 + 1;
	const out = new Uint8Array(nw * nh);
	for (let y = 0; y < nh; y++) for (let x = 0; x < nw; x++) out[y * nw + x] = mask[(y + y0) * w + x + x0];
	return { w: nw, h: nh, mask: out, x0, y0 };
}

/** Maskeyi kenarlarından boşluk ekleyerek büyük bir tuvale yerleştirir. */
export function padMask(m, pl, pt, pr, pb) {
	const w = m.w + pl + pr, h = m.h + pt + pb;
	const out = new Uint8Array(w * h);
	for (let y = 0; y < m.h; y++) for (let x = 0; x < m.w; x++) out[(y + pt) * w + x + pl] = m.mask[y * m.w + x];
	return { w, h, mask: out };
}

/** Yaklaşık öklid uzaklığıyla genişletme (chamfer 3-4). */
export function dilate(m, radius) {
	const { w, h, mask } = m;
	const INF = 1e9;
	const d = new Float32Array(w * h);
	for (let i = 0; i < d.length; i++) d[i] = mask[i] ? 0 : INF;
	for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
		const i = y * w + x;
		if (x > 0) d[i] = Math.min(d[i], d[i - 1] + 1);
		if (y > 0) {
			d[i] = Math.min(d[i], d[i - w] + 1);
			if (x > 0) d[i] = Math.min(d[i], d[i - w - 1] + 1.414);
			if (x < w - 1) d[i] = Math.min(d[i], d[i - w + 1] + 1.414);
		}
	}
	for (let y = h - 1; y >= 0; y--) for (let x = w - 1; x >= 0; x--) {
		const i = y * w + x;
		if (x < w - 1) d[i] = Math.min(d[i], d[i + 1] + 1);
		if (y < h - 1) {
			d[i] = Math.min(d[i], d[i + w] + 1);
			if (x < w - 1) d[i] = Math.min(d[i], d[i + w + 1] + 1.414);
			if (x > 0) d[i] = Math.min(d[i], d[i + w - 1] + 1.414);
		}
	}
	const out = new Uint8Array(w * h);
	for (let i = 0; i < out.length; i++) out[i] = d[i] <= radius ? 1 : 0;
	return { w, h, mask: out };
}

/** Delikli halka (anahtarlık kulağı) maskeye eklenir. */
export function addTab(m, cx, cy, r, hole) {
	const { w, h, mask } = m;
	for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
		const d = Math.hypot(x + 0.5 - cx, y + 0.5 - cy);
		if (d <= r) mask[y * w + x] = 1;
	}
	for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
		if (Math.hypot(x + 0.5 - cx, y + 0.5 - cy) <= hole) mask[y * w + x] = 0;
	}
}

/**
 * Maskeden katı (kapalı) üçgen ağı üretir. Hücre boyu `cell` mm, z0..z1 kalınlık.
 * Model düzlemi XY (Y yukarı), ön yüz +Z. Merkez (ox, oy) mm kaydırması.
 * @returns {Float32Array} pozisyonlar (her üçgen 3 köşe)
 */
export function gridMesh(m, cell, z0, z1, ox = 0, oy = 0) {
	const { w, h } = m;
	// Sadece köşeden değen hücreler (çapraz) manifold olmayan kenar yaratır: aradaki boşluğu doldur.
	const mask = m.mask.slice();
	for (let pass = 0, changed = true; changed && pass < 20; pass++) {
		changed = false;
		for (let y = 0; y < h - 1; y++) for (let x = 0; x < w - 1; x++) {
			const a = mask[y * w + x], b = mask[y * w + x + 1], c = mask[(y + 1) * w + x], d = mask[(y + 1) * w + x + 1];
			if (a && d && !b && !c) { mask[y * w + x + 1] = 1; changed = true; }
			else if (b && c && !a && !d) { mask[y * w + x] = 1; changed = true; }
		}
	}
	const out = [];
	const X = (i) => i * cell + ox;
	const Y = (j) => (h - j) * cell + oy; // satır 0 en üstte
	const quad = (a, b, c, d) => { out.push(...a, ...b, ...c, ...a, ...c, ...d); };
	const at = (x, y) => (x >= 0 && y >= 0 && x < w && y < h ? mask[y * w + x] : 0);
	// Hücre başına üst/alt yüz: bütün köşeler yan duvarlarla ortak olur, model su geçirmez (watertight) kalır.
	for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
		if (!mask[y * w + x]) continue;
		const x0 = X(x), x1 = X(x + 1), ya = Y(y), yb = Y(y + 1);
		quad([x0, yb, z1], [x1, yb, z1], [x1, ya, z1], [x0, ya, z1]); // üst (+z)
		quad([x0, ya, z0], [x1, ya, z0], [x1, yb, z0], [x0, yb, z0]); // alt (-z)
	}
	for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
		if (!mask[y * w + x]) continue;
		const xa = X(x), xb = X(x + 1), ya = Y(y), yb = Y(y + 1);
		if (!at(x - 1, y)) quad([xa, ya, z0], [xa, yb, z0], [xa, yb, z1], [xa, ya, z1]);
		if (!at(x + 1, y)) quad([xb, yb, z0], [xb, ya, z0], [xb, ya, z1], [xb, yb, z1]);
		if (!at(x, y - 1)) quad([xb, ya, z0], [xa, ya, z0], [xa, ya, z1], [xb, ya, z1]);
		if (!at(x, y + 1)) quad([xa, yb, z0], [xb, yb, z0], [xb, yb, z1], [xa, yb, z1]);
	}
	return new Float32Array(out);
}

export function rgbToHex(c) {
	return '#' + c.map((v) => Math.max(0, Math.min(255, Math.round(v))).toString(16).padStart(2, '0')).join('');
}
