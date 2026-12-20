// Kişiye Özel Baskı: masa saatleri (saat öğreten kadran, hayvan dostu, logolu).
// Renkli parçalar burada, gerçek ölçüsünde (mm) üretilir ve STL olarak yüklenir; sunucu ölçüleri kontrol eder.
// Fiyat burada sadece gösterim içindir; sunucu yeniden hesaplar.
import * as THREE from 'three';
import pc from 'polygon-clipping';
import { Stage } from './stage.js';
import * as IM from './imaging.js';
import { ColorPanel } from './colorpanel.js';
import * as G from './clockgeo.js';
import { loadFont, fontPicker } from './fonts.js';

const cfg = window.P3DP;
const TYPE = cfg && cfg.type;
const D = cfg && cfg.desk; // ürün ayarları
const P = cfg && cfg.deskparts; // kapsül ve taban
const C = cfg && cfg.clock; // saat öğreten kadranın kasası (fotoğraflı masa saatiyle ortak)

function ready(fn) {
	if (document.readyState !== 'loading') fn();
	else document.addEventListener('DOMContentLoaded', fn);
}
const fmt = (n) => (Math.round(n * 10) / 10).toLocaleString(cfg.locale);
const money = (n) => n.toLocaleString(cfg.locale, { maximumFractionDigits: 2 }) + ' ' + cfg.currency;

/* ---------- 2B şekiller (polygon-clipping: Polygon = [halka], halka = [[x,y],...]) ---------- */

const RAD = Math.PI / 180;
function ellipse(cx, cy, rx, ry, rot = 0, n = 72) {
	const r = [];
	const c = Math.cos(rot * RAD), s = Math.sin(rot * RAD);
	for (let i = 0; i < n; i++) {
		const t = (2 * Math.PI * i) / n;
		const x = rx * Math.cos(t), y = ry * Math.sin(t);
		r.push([cx + x * c - y * s, cy + x * s + y * c]);
	}
	r.push(r[0]);
	return [r];
}
const circle = (cx, cy, r, n = 72) => ellipse(cx, cy, r, r, 0, n);
function poly(pts) {
	const r = pts.map((p) => [p[0], p[1]]);
	r.push(r[0]);
	return [r];
}
const rect = (x0, y0, x1, y1) => poly([[x0, y0], [x1, y0], [x1, y1], [x0, y1]]);
function roundRect(x0, y0, x1, y1, rr) {
	const pts = [];
	const corner = (cx, cy, a0) => { for (let i = 0; i <= 8; i++) { const a = (a0 + (90 * i) / 8) * RAD; pts.push([cx + rr * Math.cos(a), cy + rr * Math.sin(a)]); } };
	corner(x1 - rr, y0 + rr, -90);
	corner(x1 - rr, y1 - rr, 0);
	corner(x0 + rr, y1 - rr, 90);
	corner(x0 + rr, y0 + rr, 180);
	return poly(pts);
}
/** Üçgen ya da çokgeni ağırlık merkezine doğru küçültür. */
function shrink(pts, k) {
	const cx = pts.reduce((a, p) => a + p[0], 0) / pts.length, cy = pts.reduce((a, p) => a + p[1], 0) / pts.length;
	return pts.map((p) => [cx + (p[0] - cx) * k, cy + (p[1] - cy) * k]);
}
/** İnce çubuk (bıyık, çizgi). */
function bar(x0, y0, x1, y1, w) {
	const dx = x1 - x0, dy = y1 - y0, l = Math.hypot(dx, dy) || 1;
	const nx = (-dy / l) * (w / 2), ny = (dx / l) * (w / 2);
	return poly([[x0 + nx, y0 + ny], [x1 + nx, y1 + ny], [x1 - nx, y1 - ny], [x0 - nx, y0 - ny]]);
}
const union = (...g) => (g.length ? pc.union(...g) : []);
const minus = (a, ...b) => (a.length && b.length ? pc.difference(a, ...b) : a);
const inter = (a, b) => (a.length && b.length ? pc.intersection(a, b) : []);
function scaleMP(mp, k) {
	return mp.map((pg) => pg.map((ring) => ring.map(([x, y]) => [x * k, y * k])));
}
function bboxMP(mp) {
	let x0 = Infinity, y0 = Infinity, x1 = -Infinity, y1 = -Infinity;
	for (const pg of mp) for (const ring of pg) for (const [x, y] of ring) {
		if (x < x0) x0 = x; if (x > x1) x1 = x; if (y < y0) y0 = y; if (y > y1) y1 = y;
	}
	return [x0, y0, x1, y1];
}

/** MultiPolygon → z0..z1 arası kapalı katı (üçgen pozisyonları). */
function extrudeMP(mp, z0, z1) {
	const shapes = [];
	for (const pg of mp) {
		const ring = (r) => {
			const pts = r.map(([x, y]) => new THREE.Vector2(x, y));
			if (pts.length > 1 && pts[0].equals(pts[pts.length - 1])) pts.pop();
			return pts;
		};
		const s = new THREE.Shape(ring(pg[0]));
		for (let i = 1; i < pg.length; i++) s.holes.push(new THREE.Path(ring(pg[i])));
		shapes.push(s);
	}
	if (!shapes.length) return new Float32Array(0);
	const geo = new THREE.ExtrudeGeometry(shapes, { depth: z1 - z0, bevelEnabled: false, curveSegments: 1 });
	geo.translate(0, 0, z0);
	const g = geo.index ? geo.toNonIndexed() : geo;
	return Float32Array.from(g.attributes.position.array);
}

/** İçinde dikdörtgen cep olan kutu (taban): x0..x1, y0..y1, z 0..h; cep üstten 'depth' derin. */
function pocketBox(x0, y0, x1, y1, h, p, depth) {
	const out = [];
	const q = (a, b, c, d) => out.push(...a, ...b, ...c, ...a, ...c, ...d);
	const O = [[x0, y0], [x1, y0], [x1, y1], [x0, y1]];
	const Hh = [[p[0], p[1]], [p[2], p[1]], [p[2], p[3]], [p[0], p[3]]];
	const zf = h - depth;
	q([x0, y0, 0], [x0, y1, 0], [x1, y1, 0], [x1, y0, 0]); // alt
	for (let i = 0; i < 4; i++) {
		const a = O[i], b = O[(i + 1) % 4], c = Hh[(i + 1) % 4], d = Hh[i];
		q([a[0], a[1], 0], [b[0], b[1], 0], [b[0], b[1], h], [a[0], a[1], h]); // dış duvar
		q([a[0], a[1], h], [b[0], b[1], h], [c[0], c[1], h], [d[0], d[1], h]); // üst (cep çevresi)
		q([d[0], d[1], h], [c[0], c[1], h], [c[0], c[1], zf], [d[0], d[1], zf]); // cep duvarı
	}
	q([Hh[0][0], Hh[0][1], zf], [Hh[1][0], Hh[1][1], zf], [Hh[2][0], Hh[2][1], zf], [Hh[3][0], Hh[3][1], zf]); // cep tabanı
	return new Float32Array(out);
}

/** Yazı maskesini (w x h kutuya sığacak) kabartma olarak üretir; merkez (cx, cy). */
function textRelief(text, maxW, maxH, cx, cy, z0, z1, font) {
	if (!text) return null;
	const m = IM.textMask(text, Math.min(600, Math.max(120, Math.ceil(maxW / 0.2))), font ? 'P3DPF-' + font : '');
	if (m.w < 2) return null;
	const cell = Math.min(maxW / m.w, maxH / m.h);
	return { positions: IM.gridMesh(m, cell, z0, z1, cx - (m.w * cell) / 2, cy - (m.h * cell) / 2), w: m.w * cell, h: m.h * cell };
}

/* ---------- STL ---------- */

function stlBlob(positions) {
	const n = positions.length / 9;
	const buf = new ArrayBuffer(84 + n * 50);
	const dv = new DataView(buf);
	const head = 'Personalized 3D Prints - desk clock';
	for (let i = 0; i < head.length; i++) dv.setUint8(i, head.charCodeAt(i));
	dv.setUint32(80, n, true);
	let o = 84;
	for (let t = 0; t < n; t++) {
		const p = positions.subarray(t * 9, t * 9 + 9);
		const ux = p[3] - p[0], uy = p[4] - p[1], uz = p[5] - p[2];
		const vx = p[6] - p[0], vy = p[7] - p[1], vz = p[8] - p[2];
		const nx = uy * vz - uz * vy, ny = uz * vx - ux * vz, nz = ux * vy - uy * vx;
		const l = Math.hypot(nx, ny, nz) || 1;
		dv.setFloat32(o, nx / l, true); dv.setFloat32(o + 4, ny / l, true); dv.setFloat32(o + 8, nz / l, true);
		for (let k = 0; k < 9; k++) dv.setFloat32(o + 12 + k * 4, p[k], true);
		dv.setUint16(o + 48, 0, true);
		o += 50;
	}
	return new Blob([buf], { type: 'model/stl' });
}

async function gzip(blob) {
	if (typeof CompressionStream === 'undefined') return blob;
	try {
		const out = await new Response(blob.stream().pipeThrough(new CompressionStream('gzip'))).blob();
		return new Blob([out], { type: 'application/gzip' });
	} catch (e) {
		return blob;
	}
}

/* ---------- Hayvanlar (170 mm yükseklik için çizildi; ayara göre ölçeklenir) ---------- */
// body: gövde dış hatları (birleşir, alt kenar y=0'da düz kesilir), light/dark: ön yüzdeki kabartmalar, clock: kapsülün merkezi.

const ANIMALS = {
	bear: {
		colors: ['#8b5e3c', '#ffffff', '#1c1c1c', '#4cc9f0'],
		clock: [0, 56],
		body: () => [ellipse(0, 55, 56, 62), ellipse(-28, 10, 22, 12), ellipse(28, 10, 22, 12), circle(0, 128, 36), circle(-27, 158, 12), circle(27, 158, 12), ellipse(-50, 72, 12, 24, -20), ellipse(50, 72, 12, 24, 20)],
		light: () => [ellipse(0, 120, 15, 11), circle(-27, 158, 6.5), circle(27, 158, 6.5), ellipse(-28, 15, 11, 5), ellipse(28, 15, 11, 5)],
		dark: () => [circle(-13, 136, 4.5), circle(13, 136, 4.5), ellipse(0, 124, 6, 4.5)],
	},
	cat: {
		colors: ['#f46036', '#ffffff', '#1c1c1c', '#7b2cbf'],
		clock: [0, 56],
		body: () => {
			const ear = [[-40, 132], [-12, 152], [-33, 170]];
			return [ellipse(0, 55, 52, 62), ellipse(0, 128, 40, 33), poly(ear), poly(ear.map(([x, y]) => [-x, y])), ellipse(50, 48, 9, 34, -25)];
		},
		light: () => {
			const ear = shrink([[-40, 132], [-12, 152], [-33, 170]], 0.5);
			return [ellipse(0, 116, 14, 9), poly(ear), poly(ear.map(([x, y]) => [-x, y]))];
		},
		dark: () => [ellipse(-14, 132, 4, 6), ellipse(14, 132, 4, 6), poly([[-4, 123], [4, 123], [0, 119]]),
			bar(-10, 117, -32, 121, 1.6), bar(-10, 114, -32, 110, 1.6), bar(10, 117, 32, 121, 1.6), bar(10, 114, 32, 110, 1.6)],
	},
	owl: {
		colors: ['#7b2cbf', '#ffd23f', '#1c1c1c', '#3bb273'],
		clock: [0, 58],
		body: () => {
			const tuft = [[-52, 128], [-22, 148], [-50, 170]];
			return [ellipse(0, 78, 58, 80), ellipse(-16, 6, 15, 7), ellipse(16, 6, 15, 7), poly(tuft), poly(tuft.map(([x, y]) => [-x, y])), ellipse(-54, 72, 14, 38), ellipse(54, 72, 14, 38)];
		},
		light: () => [circle(-21, 125, 17), circle(21, 125, 17), ellipse(-54, 72, 8, 29), ellipse(54, 72, 8, 29)],
		dark: () => [circle(-21, 125, 7), circle(21, 125, 7), poly([[-6, 117], [6, 117], [0, 108]])],
	},
	dino: {
		colors: ['#3bb273', '#ffd23f', '#1c1c1c', '#f46036'],
		clock: [0, 58],
		body: () => {
			const sp = [[[-26, 148], [-14, 152], [-24, 166]], [[-7, 154], [7, 156], [-1, 170]], [[14, 154], [26, 150], [24, 166]]];
			return [ellipse(0, 58, 54, 60), ellipse(8, 128, 40, 30), ellipse(-55, 30, 12, 32, 55), ellipse(-42, 86, 10, 6, 20), ellipse(42, 86, 10, 6, -20), ...sp.map(poly)];
		},
		light: () => [poly(shrink([[-26, 148], [-14, 152], [-24, 166]], 0.6)), poly(shrink([[-7, 154], [7, 156], [-1, 170]], 0.6)), poly(shrink([[14, 154], [26, 150], [24, 166]], 0.6)), circle(-18, 120, 5), circle(36, 118, 4)],
		dark: () => [circle(-6, 134, 5), circle(22, 134, 5), circle(30, 120, 2), circle(16, 120, 2)],
	},
};

/**
 * Mekanizma yuvası (arkadan): kare, her kenarında ikişer tutunma çıkıntısı (rib) var.
 * Önünde mil delikli ince duvar, onun önünde kadran cebi.
 */
function mechWindow(cx, cy) {
	const hw = P.mech_w / 2 + P.fit, hh = P.mech_h / 2 + P.fit, my = cy - P.mech_off;
	const box = rect(cx - hw, my - hh, cx + hw, my + hh);
	const r = +P.rib || 0;
	if (r <= 0) return box;
	const ribs = [];
	const rw = 1.6;
	for (const f of [-0.3, 0.3]) {
		const ux = cx + f * hw * 2, uy = my + f * hh * 2;
		ribs.push(rect(ux - rw / 2, my - hh - 1, ux + rw / 2, my - hh + r), rect(ux - rw / 2, my + hh - r, ux + rw / 2, my + hh + 1));
		ribs.push(rect(cx - hw - 1, uy - rw / 2, cx - hw + r, uy + rw / 2), rect(cx + hw - r, uy - rw / 2, cx + hw + 1, uy + rw / 2));
	}
	return minus(box, ...ribs);
}
const pocketR = () => P.dial / 2 + P.dial_fit;

/** Bütün z'leri verilen değerde olan üçgenleri (kapakları) çıkarır ya da sadece onları bırakır. */
function capFilter(pos, z, keepCaps) {
	const out = [];
	for (let i = 0; i < pos.length; i += 9) {
		const cap = Math.abs(pos[i + 2] - z) < 1e-6 && Math.abs(pos[i + 5] - z) < 1e-6 && Math.abs(pos[i + 8] - z) < 1e-6;
		if (cap === keepCaps) for (let k = 0; k < 9; k++) out.push(pos[i + k]);
	}
	return out;
}

/**
 * Gövde, tek parça kapalı katı: 0..hw arası mekanizma yuvası, hw..h1 arası mil delikli ön duvar,
 * h1..thick arası kadran cebi. Ara yüzlerdeki kapaklar atılır, yerine basamak halkaları eklenir.
 */
function bodyWithPocket(bodyMP, win, hole, pocket, hw, h1, thick) {
	const lower = capFilter(extrudeMP(minus(bodyMP, win), 0, hw), hw, false);
	const wall = capFilter(capFilter(extrudeMP(minus(bodyMP, hole), hw, h1), hw, false), h1, false);
	const upper = capFilter(extrudeMP(minus(bodyMP, pocket), h1, thick), h1, false);
	const back = capFilter(extrudeMP(minus(win, hole), hw, hw + 1), hw, true); // yuvanın tavanı (aşağı bakar)
	const step = capFilter(extrudeMP(minus(pocket, hole), h1 - 1, h1), h1, true); // cebin tabanı (yukarı bakar)
	return Float32Array.from([...lower, ...wall, ...upper, ...back, ...step]);
}

/** Ön yüz kabartması için tuval maskesi (rakamlar, çizgiler, isim). fw: çap mm. */
function dialMask(fw, cell, opt) {
	const N = Math.ceil(fw / cell);
	const cv = document.createElement('canvas');
	cv.width = cv.height = N;
	const x = cv.getContext('2d', { willReadFrequently: true });
	const s = N / fw; // px / mm
	const c = N / 2;
	const R = fw / 2;
	x.fillStyle = '#000';
	x.strokeStyle = '#000';
	x.textAlign = 'center';
	x.textBaseline = 'middle';
	const font = (mm, fam) => `${fam ? 'normal' : '900'} ${Math.round(mm * s)}px ${fam ? `"${fam}", ` : ''}"P3DPF-nunito", "Arial Black", Arial, sans-serif`;
	const at = (r, deg) => [c + Math.cos(deg * RAD) * r * s, c - Math.sin(deg * RAD) * r * s];
	x.font = font(R * opt.numSize);
	for (let h = 1; h <= 12; h++) {
		const [px, py] = at(R * opt.numR, 90 - h * 30);
		x.fillText(String(h), px, py + R * 0.012 * s);
	}
	if (opt.minutes) {
		x.font = font(R * 0.085);
		for (let m = 5; m <= 60; m += 5) {
			const [px, py] = at(R * 0.83, 90 - m * 6);
			x.fillText(String(m), px, py);
		}
	}
	for (let m = 0; m < 60; m++) {
		const big = m % 5 === 0;
		const [ax, ay] = at(R * (big ? 0.88 : 0.92), 90 - m * 6);
		const [bx, by] = at(R * 0.975, 90 - m * 6);
		x.lineWidth = (big ? 1.5 : 0.9) * s;
		x.beginPath();
		x.moveTo(ax, ay);
		x.lineTo(bx, by);
		x.stroke();
	}
	if (opt.name) {
		let fs = R * 0.13;
		x.font = font(fs, opt.fam);
		const w = x.measureText(opt.name).width;
		if (w > R * 0.95 * s) { fs *= (R * 0.95 * s) / w; x.font = font(fs, opt.fam); }
		x.fillText(opt.name, c, c + R * 0.33 * s);
	}
	const d = x.getImageData(0, 0, N, N).data;
	const mask = new Uint8Array(N * N);
	const rIn = opt.shaft / 2 + 3;
	for (let j = 0; j < N; j++) for (let i = 0; i < N; i++) {
		const mx = (i + 0.5) * cell - R, my = R - (j + 0.5) * cell;
		const rr = Math.hypot(mx, my);
		mask[j * N + i] = d[(j * N + i) * 4 + 3] > 110 && rr < R - 0.3 && rr > rIn ? 1 : 0;
	}
	return { w: N, h: N, mask };
}

/** Akrep ve yelkovan (önizleme; mekanizmayla gelir). */
function handsMesh(R) {
	const grp = new THREE.Group();
	const hm = new THREE.MeshStandardMaterial({ color: 0x1c1c1c, roughness: 0.5 });
	const hand = (len, w, z, ang) => {
		const sh = new THREE.Shape();
		sh.moveTo(-w / 2, -len * 0.18); sh.lineTo(w / 2, -len * 0.18); sh.lineTo(w * 0.3, len - 4); sh.lineTo(0, len); sh.lineTo(-w * 0.3, len - 4); sh.closePath();
		const m = new THREE.Mesh(new THREE.ExtrudeGeometry(sh, { depth: 1.2, bevelEnabled: false, curveSegments: 1 }), hm);
		m.position.z = z;
		m.rotation.z = ang;
		m.castShadow = true;
		m.userData.owned = true;
		return m;
	};
	const cap = new THREE.Mesh(new THREE.CylinderGeometry(3.5, 3.5, 2, 24), hm);
	cap.rotation.x = Math.PI / 2;
	cap.position.z = 4;
	cap.userData.owned = true;
	grp.add(hand(R * 0.52, Math.max(4, R * 0.07), 1, -((10 + 10 / 60) / 12) * Math.PI * 2), hand(R * 0.8, Math.max(3, R * 0.05), 2.4, -(10 / 60) * Math.PI * 2), cap);
	return grp;
}

/* ---------- Model üreticileri ---------- */
// Her biri { parts: [{label, colorIndex, positions}], preview: THREE.Group, dims: [g, y, d] mm } döner.

function makeMat(hex) {
	return new THREE.MeshStandardMaterial({ color: new THREE.Color(hex), roughness: 0.7, metalness: 0.0 });
}
function meshOf(pos, mat) {
	const g = new THREE.BufferGeometry();
	g.setAttribute('position', new THREE.BufferAttribute(pos, 3));
	g.computeVertexNormals();
	const m = new THREE.Mesh(g, mat);
	m.castShadow = true;
	m.receiveShadow = true;
	m.userData.owned = true;
	return m;
}

/** Figür (gövde + ön kabartmalar) ve yuvalı taban. Hayvan ve logolu saatte ortak. */
function figureWithBase(bodyMP, clockXY, details, nameText, nameColorIndex, state) {
	const parts = [];
	const thick = D.thick, relief = D.relief;
	const [cx, cy] = clockXY;
	const h1 = thick - P.dial_t;
	const hw = h1 - P.wall;
	const shaftHole = [circle(cx, cy, P.shaft / 2, 48)];
	parts.push({ label: 'govde', colorIndex: 0, positions: bodyWithPocket(bodyMP, mechWindow(cx, cy), shaftHole, [circle(cx, cy, pocketR(), 120)], hw, h1, thick) });
	const keepOut = [circle(cx, cy, pocketR() + 1)];
	for (const d of details) {
		const mp = minus(inter(d.mp, bodyMP), keepOut, rect(-1000, -10, 1000, P.slot + 1));
		if (mp.length) parts.push({ label: d.label, colorIndex: d.colorIndex, positions: extrudeMP(mp, thick, thick + relief) });
	}
	// Taban: gövdenin alt kenarı yuvaya oturur.
	const [bx0, , bx1, by1] = bboxMP(bodyMP);
	const foot = bboxMP(inter(bodyMP, rect(-1000, -1, 1000, P.slot + 0.5)));
	const slotL = foot[2] - foot[0] + 2 * P.slot_fit;
	const slotT = thick + 2 * P.slot_fit;
	const W = Math.max(slotL + 24, (bx1 - bx0) * 0.78);
	const Bd = P.base_depth, Hb = P.base_height;
	const dSlot = Bd * 0.62; // yuvanın ortası (önden)
	const Y0 = -10 - Bd; // baskı düzeninde taban figürün altında
	const sx = (foot[0] + foot[2]) / 2;
	parts.push({
		label: 'taban',
		colorIndex: state.baseColorIndex,
		positions: pocketBox(-W / 2, Y0, W / 2, Y0 + Bd, Hb, [sx - slotL / 2, Y0 + dSlot - slotT / 2, sx + slotL / 2, Y0 + dSlot + slotT / 2], P.slot),
	});
	const front = dSlot - slotT / 2 - 3;
	const name = textRelief(nameText, W - 12, Math.min(11, front - 4), 0, Y0 + front / 2 + 1, Hb, Hb + relief, state.font);
	if (name) parts.push({ label: 'isim', colorIndex: nameColorIndex, positions: name.positions });

	// Kadran: ayrı basılır (baskı düzeninde figürün sağında), gövdenin önündeki cebe oturur.
	const dR = P.dial / 2;
	const disc = minus([circle(0, 0, dR, 120)], [circle(0, 0, P.shaft / 2, 48)]);
	const dialBase = extrudeMP(disc, 0, P.dial_t);
	const cell = 0.25;
	const marks = IM.gridMesh(dialMask(P.dial, cell, { numR: 0.68, numSize: 0.24, minutes: false, shaft: P.shaft }), cell, P.dial_t, P.dial_t + P.dial_raise, -dR, -dR);
	const dx = bx1 + 10 + dR, dy = cy;
	const shift = (pos) => { const o = Float32Array.from(pos); for (let i = 0; i < o.length; i += 3) { o[i] += dx; o[i + 1] += dy; } return o; };
	const dialParts = [
		{ label: 'kadran', colorIndex: state.dialColors[0], positions: shift(dialBase), local: dialBase },
		{ label: 'kadran-rakam', colorIndex: state.dialColors[1], positions: shift(marks), local: marks },
	];
	parts.push(...dialParts);

	// Önizleme: figür dik, tabanın yuvasında.
	const grp = new THREE.Group();
	const lift = Hb - P.slot;
	for (const p of parts) {
		const m = meshOf(p.local || p.positions, state.mats[p.colorIndex]);
		if (p.local) {
			m.position.set(cx, cy + lift, -thick / 2 + h1);
		} else if (p.label === 'taban' || p.label === 'isim') {
			m.rotation.x = -Math.PI / 2;
			// (x, Y, z) → (x, z, -Y); taban derinliği d = Y - Y0, dünyada z = dSlot - d
			m.position.z = Y0 + dSlot;
		} else {
			m.position.set(0, lift, -thick / 2);
		}
		grp.add(m);
	}
	const hands = handsMesh(P.dial / 2);
	hands.position.set(cx, cy + lift, -thick / 2 + h1 + P.dial_t + P.dial_raise);
	grp.add(hands);
	// Mekanizma (arkadan yuvaya girer).
	const mech = G.mechMesh(P);
	mech.position.set(cx, cy + lift, -thick / 2 + hw);
	grp.add(mech);
	return { parts, preview: grp, dims: [Math.max(W, bx1 - bx0), by1 + lift, Bd] };
}

function buildAnimal(state) {
	const a = ANIMALS[state.animal];
	const k = D.height / 170;
	const clip = rect(-1000, 0, 1000, 1000);
	const body = scaleMP(inter(union(...a.body()), clip), k);
	const dark = scaleMP(union(...a.dark()), k);
	const light = minus(scaleMP(union(...a.light()), k), dark);
	return figureWithBase(body, [a.clock[0] * k, a.clock[1] * k], [
		{ label: 'acik-detay', colorIndex: 1, mp: light },
		{ label: 'koyu-detay', colorIndex: 2, mp: dark },
	], state.text, 2, state);
}

function buildLogo(state) {
	const W = D.width, H = D.height;
	const body = roundRect(-W / 2, 0, W / 2, H, 12);
	const clockXY = [0, H - 12 - P.dial / 2];
	const res = figureWithBase([body], clockXY, [], '', 1, state);
	const thick = D.thick, relief = D.relief;
	const lift = P.base_height - P.slot;
	const top = clockXY[1] - P.dial / 2 - 4;
	let bottom = P.slot + 3;
	// Slogan gövdenin altında (taban rengiyle).
	if (state.text) {
		const t = textRelief(state.text, W - 16, 9, 0, bottom + 4.5, thick, thick + relief, state.font);
		if (t) {
			res.parts.push({ label: 'yazi', colorIndex: 1, positions: t.positions });
			const m = meshOf(t.positions, state.mats[1]);
			m.position.set(0, lift, -thick / 2);
			res.preview.add(m);
			bottom += 12;
		}
	}
	// Logo kabartması (renk grupları ayrı parça).
	if (state.seg && !state.seg.empty) {
		const seg = state.seg;
		const u = IM.cropMask({ w: seg.w, h: seg.h, mask: Uint8Array.from(seg.labels, (v) => (v >= 0 ? 1 : 0)) });
		const bw = W - 16, bh = top - bottom;
		const cell = Math.min(bw / u.w, bh / u.h);
		const ox = -(u.w * cell) / 2, oy = bottom + (bh - u.h * cell) / 2;
		for (let i = 0; i < seg.colors.length; i++) {
			const mask = new Uint8Array(u.w * u.h);
			for (let y = 0; y < u.h; y++) for (let x = 0; x < u.w; x++) mask[y * u.w + x] = seg.labels[(y + u.y0) * seg.w + x + u.x0] === i ? 1 : 0;
			const pos = IM.gridMesh({ w: u.w, h: u.h, mask }, cell, thick, thick + relief, ox, oy);
			if (!pos.length) continue;
			res.parts.push({ label: `logo${i + 1}`, colorIndex: 2 + i, positions: pos });
			const m = meshOf(pos, state.mats[2 + i]);
			m.position.set(0, lift, -thick / 2);
			res.preview.add(m);
		}
	}
	return res;
}

/** Saat öğreten kadran: 12 renkli dilim (3 renk), kabartma rakamlar, dakikalar, çizgiler ve isim. */
function buildDial(state) {
	const half = C.shapes.round.half;
	const fw = C.shapes.round.grid.fw;
	const R = fw / 2;
	const rIn = C.shaft / 2;
	const parts = [];
	for (let k = 0; k < 3; k++) {
		const wedges = [];
		for (let h = 1 + k; h <= 12; h += 3) {
			const a0 = 90 - h * 30 - 15, pts = [];
			for (let i = 0; i <= 8; i++) { const a = (a0 + (30 * i) / 8) * RAD; pts.push([R * Math.cos(a), R * Math.sin(a)]); }
			for (let i = 8; i >= 0; i--) { const a = (a0 + (30 * i) / 8) * RAD; pts.push([rIn * Math.cos(a), rIn * Math.sin(a)]); }
			wedges.push(poly(pts));
		}
		parts.push({ label: `dilim${k + 1}`, colorIndex: k, positions: extrudeMP(wedges.map((w) => w), 0, D.plate) });
	}
	const cell = 0.3;
	const m = dialMask(fw, cell, { numR: 0.6, numSize: 0.2, minutes: true, name: state.text, fam: state.text ? 'P3DPF-' + state.font : '', shaft: C.shaft });
	parts.push({ label: 'rakamlar', colorIndex: 3, positions: IM.gridMesh(m, cell, D.plate, D.plate + D.raise, -R, -R) });

	// Önizleme: yuvarlak kasa (fotoğraflı masa saatiyle aynı), ayak, kadran ve akrep-yelkovan.
	const grp = new THREE.Group();
	const B = C.back, Z1 = B + C.depth, Z2 = Z1 + C.lip;
	const Ro = C.size * 5;
	const circ = (r) => { const p = []; for (let i = 0; i < 160; i++) { const t = (2 * Math.PI * i) / 160; p.push(new THREE.Vector2(r * Math.cos(t), r * Math.sin(t))); } return p; };
	const ring = (outer, hole) => { const s = new THREE.Shape(outer); s.holes.push(new THREE.Path(hole.slice().reverse())); return s; };
	const ext = (shape, depth, z) => {
		const g = new THREE.ExtrudeGeometry(shape, { depth, bevelEnabled: false, curveSegments: 1 });
		const mm = new THREE.Mesh(g, state.mats[4]);
		mm.position.z = z;
		mm.castShadow = true;
		mm.userData.owned = true;
		return mm;
	};
	grp.add(ext(ring(circ(Ro), G.windowPoly(C)), B, 0));
	grp.add(ext(ring(circ(Ro), circ(Ro - C.wall - C.ledge)), Z1 - B, B));
	grp.add(ext(ring(G.windowPoly(C, true), G.windowPoly(C)), Z1 - B, B));
	grp.add(ext(ring(circ(Ro), circ(Ro - C.wall)), C.lip, Z1));
	const mech = G.mechMesh(C);
	mech.position.z = Z1;
	grp.add(mech);
	for (const p of parts) {
		const mm = meshOf(p.positions, state.mats[p.colorIndex]);
		mm.position.z = Z1;
		grp.add(mm);
	}
	const hm = new THREE.MeshStandardMaterial({ color: 0x1c1c1c, roughness: 0.35 });
	const zf = Z1 + D.plate + D.raise;
	const hand = (len, w, z, ang) => {
		const s = new THREE.Shape();
		s.moveTo(-w / 2, -10); s.lineTo(w / 2, -10); s.lineTo(w * 0.3, len - 4); s.lineTo(0, len); s.lineTo(-w * 0.3, len - 4); s.closePath();
		const mm = ext(s, 1.2, z);
		mm.material = hm;
		mm.rotation.z = ang;
		return mm;
	};
	grp.add(hand(R * 0.5, 5, zf + 1, -((10 + 10 / 60) / 12) * Math.PI * 2), hand(R * 0.78, 4, zf + 2.4, -(10 / 60) * Math.PI * 2));
	if (C.leg) grp.add(G.legMesh(C, half[1], state.mats[4]));
	grp.rotation.x = -(C.tilt * Math.PI) / 180;
	return { parts, preview: grp, dims: [2 * half[0], 2 * half[1], B + C.depth + C.lip] };
}

/* ---------- Uygulama ---------- */

const ROLES = {
	deskdial: [__('Segment 1', 'personalized-3d-prints'), __('Segment 2', 'personalized-3d-prints'), __('Segment 3', 'personalized-3d-prints'), __('Numbers and text', 'personalized-3d-prints'), __('Case and stand', 'personalized-3d-prints')],
	deskanimal: [__('Body', 'personalized-3d-prints'), __('Light details and face', 'personalized-3d-prints'), __('Dark details, numbers and name', 'personalized-3d-prints'), __('Base', 'personalized-3d-prints')],
	desklogo: [__('Body and face', 'personalized-3d-prints'), __('Base, text and numbers', 'personalized-3d-prints'), __('Logo color 1', 'personalized-3d-prints'), __('Logo color 2', 'personalized-3d-prints'), __('Logo color 3', 'personalized-3d-prints')],
};

ready(() => {
	const root = document.querySelector(`[data-p3dp][data-type=${TYPE}]`);
	const stageHost = document.querySelector('[data-p3dp-stage]');
	if (!cfg || !D || !root || !stageHost || !ROLES[TYPE]) return;
	const $ = (s) => root.querySelector(s);
	const form = root.closest('form');
	const button = form && form.querySelector('.single_add_to_cart_button');
	const qtyEl = form && form.querySelector('input.qty');
	const el = {
		text: $('#p3dp_text'),
		file: $('#p3dp_file'),
		fileInfo: $('[data-p3dp-file-info]'),
		ncolors: $('#p3dp_ncolors'),
		error: $('[data-p3dp-error]'),
		dims: $('[data-p3dp-dims]'),
		total: $('[data-p3dp-total]'),
		hUpload: $('input[name=p3dp_upload]'),
		hColors: $('input[name=p3dp_colors]'),
		hAnimal: $('input[name=p3dp_animal]'),
	};
	const showError = (msg) => { el.error.hidden = !msg; el.error.textContent = msg || ''; };

	const defaults = {
		deskdial: ['#d7263d', '#ffd23f', '#4cc9f0', '#1c1c1c', '#ffffff'],
		deskanimal: ANIMALS.bear.colors,
		desklogo: ['#ffffff', '#1c1c1c', '#1d4ed8', '#d7263d', '#ffd23f'],
	};
	const state = {
		animal: 'bear',
		text: '',
		colors: defaults[TYPE].slice(),
		mats: [],
		baseColorIndex: TYPE === 'desklogo' ? 1 : 3,
		dialColors: TYPE === 'desklogo' ? [0, 1] : [1, 2],
		font: 'nunito',
		file: null,
		raster: null,
		seg: null,
		built: null,
		uploadedFor: null,
	};
	const ROLE = ROLES[TYPE];
	const nColors = () => (TYPE === 'desklogo' ? 2 + (state.seg && !state.seg.empty ? state.seg.colors.length : 0) : ROLE.length);
	state.mats = defaults[TYPE].map((h) => makeMat(h));

	const stage = new Stage(stageHost);
	stage.minFrame = 220;
	stage.setLoading(false);

	const invalidate = () => { state.uploadedFor = null; el.hUpload.value = ''; };
	const setTotal = () => {
		const qty = qtyEl ? Math.max(1, parseInt(qtyEl.value, 10) || 1) : 1;
		el.total.textContent = money(D.price * qty) + (qty > 1 ? ' (' + sprintf(/* translators: %d: quantity */ __('%d pcs', 'personalized-3d-prints'), qty) + ')' : '');
	};

	const panel = new ColorPanel($('[data-p3dp-colors]'), (t) => {
		t.forEach((x, i) => { state.colors[i] = x.hex; state.mats[i].color.set(x.hex); });
		el.hColors.value = JSON.stringify(state.colors.slice(0, nColors()));
		invalidate();
	});
	const syncPanel = () => {
		const n = nColors();
		panel.setTargets(ROLE.slice(0, n).map((label, i) => ({ label, hex: state.colors[i] })));
		el.hColors.value = JSON.stringify(state.colors.slice(0, n));
	};

	function build() {
		invalidate();
		showError('');
		let res;
		try {
			res = TYPE === 'deskdial' ? buildDial(state) : TYPE === 'deskanimal' ? buildAnimal(state) : buildLogo(state);
		} catch (e) {
			showError(__('The model could not be created. Please refresh the page.', 'personalized-3d-prints'));
			return;
		}
		state.built = res.parts;
		stage.clear();
		stage.content.add(res.preview);
		stage.content.position.set(0, 0, 0);
		const d = res.dims;
		stage.update(`${fmt(d[0] / 10)} × ${fmt(d[1] / 10)} cm`);
		el.dims.textContent = `${fmt(d[0] / 10)} × ${fmt(d[1] / 10)} cm, derinlik ${fmt(d[2] / 10)} cm`;
		syncPanel();
		setTotal();
		if (button) button.disabled = TYPE === 'desklogo' && !(state.seg && !state.seg.empty);
	}
	let t0 = 0;
	const rebuildSoon = () => { invalidate(); clearTimeout(t0); t0 = setTimeout(build, 250); };

	if (el.text) {
		el.text.addEventListener('input', () => {
			const max = D.max_chars;
			let v = el.text.value.replace(/\s+/g, ' ');
			if (TYPE !== 'desklogo') v = cfg.trUpper ? v.replace(/i/g, 'İ').replace(/ı/g, 'I').toLocaleUpperCase('tr-TR') : v.toLocaleUpperCase('en-US');
			state.text = v.trim().slice(0, max);
			rebuildSoon();
		});
	}
	root.querySelectorAll('[data-p3dp-animal]').forEach((b) => b.addEventListener('click', () => {
		state.animal = b.dataset.p3dpAnimal;
		el.hAnimal.value = state.animal;
		root.querySelectorAll('[data-p3dp-animal]').forEach((x) => x.classList.toggle('is-active', x === b));
		state.colors = ANIMALS[state.animal].colors.slice();
		state.colors.forEach((h, i) => state.mats[i].color.set(h));
		build();
	}));
	if (el.hAnimal) el.hAnimal.value = state.animal;

	function segmentNow() {
		const k = el.ncolors ? parseInt(el.ncolors.value, 10) || 1 : 1;
		const seg = IM.segment(state.raster, k === 1 ? 4 : k);
		if (k === 1 && !seg.empty) {
			for (let i = 0; i < seg.labels.length; i++) if (seg.labels[i] >= 0) seg.labels[i] = 0;
			seg.colors = seg.colors.slice(0, 1);
		}
		state.seg = seg;
		seg.colors.forEach((c, i) => { state.colors[2 + i] = IM.rgbToHex(c); state.mats[2 + i].color.set(state.colors[2 + i]); });
		if (seg.empty) showError(__('Nothing printable was found in the logo. Try a logo with a plain or transparent background.', 'personalized-3d-prints'));
	}
	if (el.file) {
		el.file.addEventListener('change', async () => {
			const f = el.file.files && el.file.files[0];
			showError('');
			if (!f) return;
			if (!/^image\/(png|jpeg)$/.test(f.type)) { showError(__('You can only upload JPG or PNG files.', 'personalized-3d-prints')); return; }
			if (f.size > cfg.maxUploadMb * 1024 * 1024) { showError(sprintf(/* translators: %s: size in MB */ __('The logo can be at most %s MB.', 'personalized-3d-prints'), cfg.maxUploadMb)); return; }
			try {
				const { img, url } = await IM.loadImageFile(f);
				URL.revokeObjectURL(url);
				if (Math.max(img.naturalWidth, img.naturalHeight) < cfg.minPixels) { showError(sprintf(/* translators: %d: pixels */ __('The logo is too small. It must be at least %d pixels.', 'personalized-3d-prints'), cfg.minPixels)); return; }
				state.file = f;
				state.raster = IM.rasterize(img, 240);
				if (el.fileInfo) el.fileInfo.textContent = `${f.name} · ${img.naturalWidth}×${img.naturalHeight} px`;
				segmentNow();
				build();
			} catch (e) {
				showError(e.message);
			}
		});
	}
	if (el.ncolors) el.ncolors.addEventListener('change', () => { if (state.raster) { segmentNow(); build(); } });
	if (qtyEl) ['input', 'change'].forEach((e) => qtyEl.addEventListener(e, setTotal));

	/* ----- Sepete eklerken dosyaları yükle ----- */
	let submitting = false;
	if (form) {
		form.addEventListener('submit', async (ev) => {
			if (submitting || state.uploadedFor) return;
			ev.preventDefault();
			if (TYPE === 'desklogo' && !(state.seg && !state.seg.empty)) { showError(__('Please upload your logo.', 'personalized-3d-prints')); return; }
			if (!state.built) return;
			if (button) { button.disabled = true; button.classList.add('loading'); }
			showError('');
			try {
				const fd = new FormData();
				fd.append('action', 'p3dp_upload');
				fd.append('type', TYPE);
				if (TYPE === 'desklogo' && state.file) fd.append('logo', state.file);
				for (let i = 0; i < state.built.length; i++) {
					const b = state.built[i];
					const blob = await gzip(stlBlob(b.positions));
					fd.append('stl_' + i, blob, b.label + (blob.type === 'application/gzip' ? '.stl.gz' : '.stl'));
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
					h.type = 'hidden'; h.name = 'add-to-cart'; h.value = button.value;
					form.appendChild(h);
				}
				submitting = true;
				form.submit();
			} catch (e) {
				showError(e.message);
				if (button) { button.disabled = false; button.classList.remove('loading'); }
			}
		});
	}

	const hFont = $('input[name=p3dp_font]');
	fontPicker($('[data-p3dp-fonts]'), hFont, (k) => { state.font = k; build(); });
	if (hFont) state.font = hFont.value;

	window.P3DPDesk = { state, stage, build, stlBlob };
	Promise.all([loadFont('nunito'), loadFont(state.font)]).then(build, build);
});
