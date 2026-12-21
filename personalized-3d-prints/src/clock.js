// Kişiye Özel Baskı: fotoğraflı duvar saati tasarım ekranı.
// Kadran "3D boyama" ile basılır: gri ton → yükseklik (sunucudaki tabloyla aynı), yükseklik → filament karışım rengi.
// Fiyat burada sadece gösterim içindir; sunucu yeniden hesaplar.
import * as THREE from 'three';
import { Stage } from './stage.js';
import { ColorPanel } from './colorpanel.js';
import * as G from './clockgeo.js';

const cfg = window.P3DP;
const C = cfg && cfg.clock;

function ready(fn) {
	if (document.readyState !== 'loading') fn();
	else document.addEventListener('DOMContentLoaded', fn);
}
const fmt = (n) => (Math.round(n * 100) / 100).toLocaleString(cfg.locale);

/* ---------- Şekil (sunucudaki P3DP_Clock ile aynı) ---------- */

function sunR(theta) {
	return C.size * 5 - C.wave + C.wave * Math.cos(C.waves * theta);
}

function inside(shape, x, y, inset) {
	if (shape === 'round') return x * x + y * y <= (C.size * 5 - inset) ** 2;
	if (shape === 'sun') return Math.hypot(x, y) <= sunR(Math.atan2(y, x)) - inset;
	let [a, b] = C.shapes[shape].half;
	a -= inset; b -= inset;
	const r = Math.max(0, C.corner - inset);
	const ax = Math.abs(x), ay = Math.abs(y);
	if (ax > a || ay > b) return false;
	const qx = ax - (a - r), qy = ay - (b - r);
	return qx <= 0 || qy <= 0 || qx * qx + qy * qy <= r * r;
}

function radius(shape, theta, inset) {
	if (shape === 'round') return C.size * 5 - inset;
	if (shape === 'sun') return sunR(theta) - inset;
	const cx = Math.cos(theta), cy = Math.sin(theta);
	let lo = 0, hi = C.size * 10;
	for (let i = 0; i < 32; i++) {
		const m = (lo + hi) / 2;
		if (inside(shape, m * cx, m * cy, inset)) lo = m; else hi = m;
	}
	return lo;
}

function outline(shape, inset) {
	const n = shape === 'sun' ? Math.max(480, C.waves * 24) : 360;
	const pts = [];
	for (let i = 0; i < n; i++) {
		const t = (2 * Math.PI * i) / n;
		const r = radius(shape, t, inset);
		pts.push(new THREE.Vector2(r * Math.cos(t), r * Math.sin(t)));
	}
	return pts;
}

const windowPoly = (sleeve = false) => G.windowPoly(C, sleeve);

/* ---------- 3D boyama: yükseklik → görünen renk ---------- */

function hexRgb(h) {
	const n = parseInt(h.slice(1), 16);
	return [((n >> 16) & 255) / 255, ((n >> 8) & 255) / 255, (n & 255) / 255];
}

function composite(h) {
	const f = C.filaments;
	let col = hexRgb(f[0].hex);
	for (let k = 1; k < 4; k++) {
		const end = k < 3 ? f[k + 1].from : Infinity;
		const t = Math.max(0, Math.min(h, end) - f[k].from);
		if (t <= 0) break;
		const al = Math.min(1, t / f[k].td);
		const fc = hexRgb(f[k].hex);
		col = col.map((v, i) => v * (1 - al) + fc[i] * al);
	}
	return col;
}

// Gri değer → ekranda görünecek renk (sRGB 0-255).
const COLOR_LUT = (() => {
	const out = new Uint8ClampedArray(256 * 3);
	if (!C) return out;
	for (let g = 0; g < 256; g++) {
		const c = composite(C.lut[g]);
		out[g * 3] = Math.round(c[0] * 255);
		out[g * 3 + 1] = Math.round(c[1] * 255);
		out[g * 3 + 2] = Math.round(c[2] * 255);
	}
	return out;
})();
const FACE_TOP = C ? Math.max(...C.lut) : 3;

/* ---------- Uygulama ---------- */

ready(() => {
	const root = document.querySelector(`[data-p3dp][data-type=${cfg.type === 'deskphoto' ? 'deskphoto' : 'clock'}]`);
	const stageHost = document.querySelector('[data-p3dp-stage]');
	if (!C || !root || !stageHost) return;

	const $ = (s) => root.querySelector(s);
	const form = root.closest('form');
	const button = form && form.querySelector('.single_add_to_cart_button');
	const el = {
		file: $('#p3dp_file'),
		fileInfo: $('[data-p3dp-file-info]'),
		edit: $('[data-p3dp-edit]'),
		editor: $('[data-p3dp-editor]'),
		zoom: $('[data-p3dp-zoom]'),
		rotate: $('[data-p3dp-rotate]'),
		bright: $('[data-p3dp-bright]'),
		contrast: $('[data-p3dp-contrast]'),
		fit: $('[data-p3dp-fit]'),
		rot90: $('[data-p3dp-rot90]'),
		ticks: $('[data-p3dp-ticks]'),
		hands: $('[data-p3dp-hands]'),
		error: $('[data-p3dp-error]'),
		dims: $('[data-p3dp-dims]'),
		hUpload: $('input[name=p3dp_upload]'),
		hShape: $('input[name=p3dp_shape]'),
		hCase: $('input[name=p3dp_case_color]'),
		hHand: $('input[name=p3dp_hand_color]'),
	};
	const showError = (msg) => { el.error.hidden = !msg; el.error.textContent = msg || ''; };

	const state = {
		shape: 'round',
		img: null, // küçültülmüş fotoğraf (canvas)
		photoBlob: null,
		photoName: '',
		ox: 0, oy: 0, // mm, ekran ekseni (y aşağı)
		kFit: 1, zoom: 1, rot: 0,
		bright: 0, contrast: 1, ticks: true,
		caseColor: C.defaultCase,
		handColor: C.hands[0].hex,
		uploadedFor: null,
	};
	el.hShape.value = state.shape;
	el.hCase.value = state.caseColor;
	el.hHand.value = state.handColor;

	const stage = new Stage(stageHost);
	stage.minFrame = 300;
	stage.setLoading(false);

	const grid = () => C.shapes[state.shape].grid;
	const invalidate = () => { state.uploadedFor = null; el.hUpload.value = ''; };

	/* ----- Kadran resmi (gri) ----- */
	const grayCanvas = document.createElement('canvas');
	const colorCanvas = document.createElement('canvas');

	function drawTicks(ctx, g) {
		const inset = C.faceInset;
		ctx.save();
		ctx.setTransform(1 / g.cell, 0, 0, 1 / g.cell, (g.w - 1) / 2 + 0.5, (g.h - 1) / 2 + 0.5); // mm, y aşağı
		ctx.fillStyle = '#000';
		for (let i = 0; i < 12; i++) {
			const a = (i / 12) * Math.PI * 2; // 12'den saat yönünde
			const major = i % 3 === 0;
			const theta = Math.atan2(Math.cos(a), Math.sin(a)); // y yukarı açı
			const rEdge = radius(state.shape, theta, inset) - 5;
			const len = major ? 14 : 9;
			const w = major ? 4.5 : 2.6;
			ctx.save();
			ctx.rotate(a);
			ctx.beginPath();
			if (ctx.roundRect) ctx.roundRect(-w / 2, -rEdge, w, len, w / 2);
			else ctx.rect(-w / 2, -rEdge, w, len);
			ctx.fill();
			ctx.restore();
		}
		ctx.restore();
	}

	function placeholder(ctx, g) {
		const W = g.w, H = g.h;
		const grd = ctx.createRadialGradient(W / 2, H * 0.4, 10, W / 2, H / 2, Math.max(W, H) * 0.6);
		grd.addColorStop(0, '#ffffff');
		grd.addColorStop(1, '#9a9a9a');
		ctx.fillStyle = grd;
		ctx.fillRect(0, 0, W, H);
		ctx.fillStyle = '#555';
		ctx.font = `600 ${Math.round(W / 14)}px sans-serif`;
		ctx.textAlign = 'center';
		ctx.fillText(__('Your photo', 'personalized-3d-prints'), W / 2, H * 0.68);
	}

	/** Basılacak gri resim: W x H, her piksel ön yüzde bir nokta (cell mm). */
	function renderGray() {
		const g = grid();
		const cv = grayCanvas;
		cv.width = g.w; cv.height = g.h;
		const ctx = cv.getContext('2d', { willReadFrequently: true });
		ctx.setTransform(1, 0, 0, 1, 0, 0);
		ctx.fillStyle = '#fff';
		ctx.fillRect(0, 0, g.w, g.h);
		if (state.img) {
			const k = state.kFit * state.zoom;
			ctx.translate((g.w - 1) / 2 + 0.5 + state.ox / g.cell, (g.h - 1) / 2 + 0.5 + state.oy / g.cell);
			ctx.rotate(state.rot);
			ctx.scale(k / g.cell, k / g.cell);
			ctx.imageSmoothingQuality = 'high';
			ctx.drawImage(state.img, -state.img.width / 2, -state.img.height / 2);
			ctx.setTransform(1, 0, 0, 1, 0, 0);
		} else {
			placeholder(ctx, g);
		}
		const id = ctx.getImageData(0, 0, g.w, g.h);
		const d = id.data;
		const b = state.img ? state.bright : 0, c = state.img ? state.contrast : 1;
		for (let i = 0; i < d.length; i += 4) {
			let v = 0.2126 * d[i] + 0.7152 * d[i + 1] + 0.0722 * d[i + 2];
			v = (v - 128) * c + 128 + b;
			v = v < 0 ? 0 : v > 255 ? 255 : Math.round(v);
			d[i] = d[i + 1] = d[i + 2] = v;
			d[i + 3] = 255;
		}
		ctx.putImageData(id, 0, 0);
		if (state.ticks) drawTicks(ctx, g);
		return cv;
	}

	/** Önizleme rengi: her gri değerin filament karışımındaki görünüşü. */
	function renderColor() {
		const g = grid();
		const gray = grayCanvas.getContext('2d', { willReadFrequently: true }).getImageData(0, 0, g.w, g.h);
		colorCanvas.width = g.w; colorCanvas.height = g.h;
		const ctx = colorCanvas.getContext('2d');
		const out = ctx.createImageData(g.w, g.h);
		const s = gray.data, d = out.data;
		for (let i = 0; i < s.length; i += 4) {
			const v = s[i] * 3;
			d[i] = COLOR_LUT[v]; d[i + 1] = COLOR_LUT[v + 1]; d[i + 2] = COLOR_LUT[v + 2]; d[i + 3] = 255;
		}
		ctx.putImageData(out, 0, 0);
	}

	/* ----- 3D model ----- */
	let faceTex = null;
	const mats = {
		case: new THREE.MeshStandardMaterial({ color: state.caseColor, roughness: 0.55, metalness: 0.02 }),
		faceSide: new THREE.MeshStandardMaterial({ color: C.filaments[0].hex, roughness: 0.6 }),
		face: new THREE.MeshStandardMaterial({ color: 0xffffff, roughness: 0.75 }),
		hand: new THREE.MeshStandardMaterial({ color: state.handColor, roughness: 0.35, metalness: 0.2 }),
		mech: new THREE.MeshStandardMaterial({ color: 0x2a2a2c, roughness: 0.6 }),
		slot: new THREE.MeshStandardMaterial({ color: 0x18181a, roughness: 0.8, side: THREE.DoubleSide }),
		metal: new THREE.MeshStandardMaterial({ color: 0xd0d0d4, roughness: 0.25, metalness: 0.9 }),
	};

	function extrude(shape, depth, mat, z) {
		const geo = new THREE.ExtrudeGeometry(shape, { depth, bevelEnabled: false, curveSegments: 1 });
		const m = new THREE.Mesh(geo, mat);
		m.position.z = z;
		m.castShadow = true;
		m.receiveShadow = true;
		m.userData.owned = true;
		return m;
	}

	function ringShape(outer, hole) {
		const s = new THREE.Shape(outer);
		s.holes.push(new THREE.Path(hole.slice().reverse()));
		return s;
	}

	function handShape(len, wBase, wTip, tail) {
		const s = new THREE.Shape();
		s.moveTo(-wBase / 2, -tail);
		s.lineTo(wBase / 2, -tail);
		s.lineTo(wTip / 2, len - wTip);
		s.lineTo(0, len);
		s.lineTo(-wTip / 2, len - wTip);
		s.closePath();
		return s;
	}

	function buildModel() {
		stage.clear();
		const grp = new THREE.Group();
		const B = C.back, Z1 = B + C.depth, Z2 = Z1 + C.lip;
		const sh = state.shape;
		const outer = outline(sh, 0);
		const pocket = outline(sh, C.wall);
		const cavity = outline(sh, C.wall + C.ledge);
		const faceOut = outline(sh, C.faceInset);

		// Kasa: arka (pencereli), iç duvar, ön çerçeve.
		grp.add(extrude(ringShape(outer, windowPoly()), B, mats.case, 0));
		grp.add(extrude(ringShape(outer, cavity), Z1 - B, mats.case, B));
		// Mekanizma yuvası: arkadan ön yüze kadar uzanan kovan; mekanizma içine sıkı geçer.
		grp.add(extrude(ringShape(windowPoly(true), windowPoly()), Z1 - B, mats.case, B));
		grp.add(extrude(ringShape(outer, pocket), C.lip, mats.case, Z1));

		// Ön yüz: kenarı beyaz, önü fotoğrafın filament görünüşü.
		const face = extrude(new THREE.Shape(faceOut), FACE_TOP, [mats.face, mats.faceSide], Z1);
		grp.add(face);

		// Akrep ve yelkovan (10:10), orta kapak.
		const g = C.shapes[sh].grid;
		const minR = Math.min(g.fw, g.fh) / 2;
		const zf = Z1 + FACE_TOP;
		const hour = extrude(handShape(minR * 0.52, 7, 4.5, 14), 1.2, mats.hand, zf + 1.2);
		hour.rotation.z = -((10 + 10 / 60) / 12) * Math.PI * 2;
		const minute = extrude(handShape(minR * 0.8, 5.5, 3, 16), 1.2, mats.hand, zf + 2.6);
		minute.rotation.z = -(10 / 60) * Math.PI * 2;
		const cap = new THREE.Mesh(new THREE.CylinderGeometry(4.2, 4.2, 2.2, 32), mats.hand);
		cap.rotation.x = Math.PI / 2;
		cap.position.z = zf + 4.3;
		cap.userData.owned = true;
		grp.add(hour, minute, cap);

		// Mekanizma (arkadaki pencereden görünür): kapaksız kalem pil yuvası, kontaklar, askı.
		const mech = G.mechMesh(C, { hook: !C.desk });
		mech.position.z = Z1;
		grp.add(mech);

		if (C.leg) {
			grp.add(G.legMesh(C, C.shapes[sh].half[1], mats.case));
			grp.rotation.x = -(C.tilt * Math.PI) / 180;
		}

		stage.content.add(grp);
		stage.content.position.set(0, 0, 0);
		const d = C.shapes[sh].dims;
		stage.update(`${fmt(d[0] / 10)} × ${fmt(d[1] / 10)} cm`);
		el.dims.textContent = `${fmt(d[0] / 10)} × ${fmt(d[1] / 10)} cm, ` + sprintf(/* translators: %s: thickness */ __('thickness %s cm', 'personalized-3d-prints'), fmt(d[2] / 10));
		updateFace();
	}

	function updateFace() {
		const g = grid();
		renderGray();
		renderColor();
		if (!faceTex || faceTex.image !== colorCanvas || faceTex.userData.w !== g.w || faceTex.userData.h !== g.h) {
			if (faceTex) faceTex.dispose();
			faceTex = new THREE.CanvasTexture(colorCanvas);
			faceTex.colorSpace = THREE.SRGBColorSpace;
			faceTex.anisotropy = 4;
			faceTex.userData = { w: g.w, h: g.h };
			faceTex.repeat.set(1 / (g.w * g.cell), 1 / (g.h * g.cell));
			faceTex.offset.set(0.5, 0.5);
			mats.face.map = faceTex;
			mats.face.needsUpdate = true;
		}
		faceTex.needsUpdate = true;
		drawEditor();
	}

	let raf = 0;
	const scheduleFace = () => {
		invalidate();
		if (raf) return;
		raf = requestAnimationFrame(() => { raf = 0; updateFace(); });
	};

	/* ----- Yerleştirme ekranı ----- */
	const ed = el.editor;
	const edCtx = ed.getContext('2d');
	const edView = () => {
		const [a, b] = C.shapes[state.shape].half;
		return Math.max(a, b) * 2 * 1.12; // mm
	};
	function edSize() {
		const css = ed.clientWidth || 360;
		const dpr = Math.min(window.devicePixelRatio || 1, 2);
		if (ed.width !== Math.round(css * dpr)) { ed.width = Math.round(css * dpr); ed.height = Math.round(css * dpr); }
		return ed.width;
	}
	function pathOf(pts, s, c) {
		edCtx.moveTo(c + pts[0].x * s, c - pts[0].y * s);
		for (let i = 1; i < pts.length; i++) edCtx.lineTo(c + pts[i].x * s, c - pts[i].y * s);
		edCtx.closePath();
	}
	function drawEditor() {
		if (el.edit.hidden || !state.img) return;
		const N = edSize();
		const s = N / edView(); // px / mm
		const c = N / 2;
		const ctx = edCtx;
		ctx.setTransform(1, 0, 0, 1, 0, 0);
		ctx.fillStyle = '#2b2b2e';
		ctx.fillRect(0, 0, N, N);
		const k = state.kFit * state.zoom;
		ctx.save();
		ctx.translate(c + state.ox * s, c + state.oy * s);
		ctx.rotate(state.rot);
		ctx.scale(k * s, k * s);
		ctx.drawImage(state.img, -state.img.width / 2, -state.img.height / 2);
		ctx.restore();
		// Basılan alanın dışını karart.
		const face = outline(state.shape, C.faceInset);
		ctx.beginPath();
		ctx.rect(0, 0, N, N);
		pathOf(face, s, c);
		ctx.fillStyle = 'rgba(20,20,24,.62)';
		ctx.fill('evenodd');
		ctx.beginPath();
		pathOf(face, s, c);
		ctx.setLineDash([8, 6]);
		ctx.lineWidth = 2;
		ctx.strokeStyle = '#fff';
		ctx.stroke();
		ctx.setLineDash([]);
		ctx.beginPath();
		pathOf(outline(state.shape, 0), s, c);
		ctx.lineWidth = 1;
		ctx.strokeStyle = 'rgba(255,255,255,.45)';
		ctx.stroke();
		ctx.beginPath();
		ctx.arc(c, c, 4, 0, Math.PI * 2);
		ctx.fillStyle = '#fff';
		ctx.fill();
	}

	function fit() {
		if (!state.img) return;
		const g = grid();
		const iw = state.img.width, ih = state.img.height;
		const cs = Math.abs(Math.cos(state.rot)), sn = Math.abs(Math.sin(state.rot));
		state.kFit = Math.max(g.fw / (iw * cs + ih * sn), g.fh / (iw * sn + ih * cs));
		state.ox = 0; state.oy = 0; state.zoom = 1;
		el.zoom.value = 1;
		scheduleFace();
	}

	// Sürükleme, iki parmakla büyütme, tekerlek.
	const pts = new Map();
	let pinch = null;
	ed.addEventListener('pointerdown', (e) => {
		ed.setPointerCapture(e.pointerId);
		pts.set(e.pointerId, { x: e.clientX, y: e.clientY });
		if (pts.size === 2) {
			const [p, q] = [...pts.values()];
			pinch = { d: Math.hypot(p.x - q.x, p.y - q.y), zoom: state.zoom };
		}
	});
	ed.addEventListener('pointermove', (e) => {
		const prev = pts.get(e.pointerId);
		if (!prev) return;
		const cur = { x: e.clientX, y: e.clientY };
		pts.set(e.pointerId, cur);
		const mmPerCss = edView() / (ed.clientWidth || 360);
		if (pts.size === 1) {
			state.ox += (cur.x - prev.x) * mmPerCss;
			state.oy += (cur.y - prev.y) * mmPerCss;
		} else if (pts.size === 2 && pinch) {
			const [p, q] = [...pts.values()];
			state.zoom = Math.min(4, Math.max(0.2, (pinch.zoom * Math.hypot(p.x - q.x, p.y - q.y)) / pinch.d));
			el.zoom.value = state.zoom;
		}
		scheduleFace();
	});
	const up = (e) => { pts.delete(e.pointerId); if (pts.size < 2) pinch = null; };
	ed.addEventListener('pointerup', up);
	ed.addEventListener('pointercancel', up);
	ed.addEventListener('wheel', (e) => {
		e.preventDefault();
		state.zoom = Math.min(4, Math.max(0.2, state.zoom * Math.exp(-e.deltaY * 0.0012)));
		el.zoom.value = state.zoom;
		scheduleFace();
	}, { passive: false });
	el.zoom.addEventListener('input', () => { state.zoom = parseFloat(el.zoom.value); scheduleFace(); });
	el.rotate.addEventListener('input', () => { state.rot = (parseFloat(el.rotate.value) * Math.PI) / 180; scheduleFace(); });
	el.bright.addEventListener('input', () => { state.bright = parseFloat(el.bright.value); scheduleFace(); });
	el.contrast.addEventListener('input', () => { state.contrast = parseFloat(el.contrast.value); scheduleFace(); });
	el.ticks.addEventListener('change', () => { state.ticks = el.ticks.checked; scheduleFace(); });
	el.fit.addEventListener('click', fit);
	el.rot90.addEventListener('click', () => {
		let d = Math.round((state.rot * 180) / Math.PI) + 90;
		if (d > 180) d -= 360;
		el.rotate.value = d;
		state.rot = (d * Math.PI) / 180;
		fit();
	});
	new ResizeObserver(() => drawEditor()).observe(ed);

	/* ----- Fotoğraf ----- */
	el.file.addEventListener('change', async () => {
		const f = el.file.files && el.file.files[0];
		showError('');
		if (!f) return;
		if (!/^image\/(png|jpeg)$/.test(f.type)) { showError(__('You can only upload JPG or PNG files.', 'personalized-3d-prints')); return; }
		if (f.size > 30 * 1024 * 1024) { showError(__('The photo can be at most 30 MB.', 'personalized-3d-prints')); return; }
		stage.setLoading(true);
		try {
			const url = URL.createObjectURL(f);
			const img = new Image();
			img.src = url;
			await img.decode();
			URL.revokeObjectURL(url);
			const max = 2400;
			const sc = Math.min(1, max / Math.max(img.naturalWidth, img.naturalHeight));
			const cv = document.createElement('canvas');
			cv.width = Math.round(img.naturalWidth * sc);
			cv.height = Math.round(img.naturalHeight * sc);
			const cx = cv.getContext('2d');
			cx.imageSmoothingQuality = 'high';
			cx.drawImage(img, 0, 0, cv.width, cv.height);
			state.img = cv;
			state.photoName = f.name;
			state.photoBlob = await new Promise((res) => cv.toBlob(res, 'image/jpeg', 0.9));
			state.rot = 0; el.rotate.value = 0;
			state.bright = 0; el.bright.value = 0;
			state.contrast = 1; el.contrast.value = 1;
			el.edit.hidden = false;
			const small = Math.max(img.naturalWidth, img.naturalHeight) < 800;
			el.fileInfo.textContent = small
				? sprintf(/* translators: %s: image size in pixels */ __('The photo is small (%s). It can be printed, but a larger photo gives a sharper result.', 'personalized-3d-prints'), `${img.naturalWidth}×${img.naturalHeight}`)
				: sprintf(/* translators: %s: file name */ __('%s uploaded. Place it on the face below.', 'personalized-3d-prints'), f.name);
			fit();
		} catch (e) {
			showError(__('The photo could not be opened. Try another JPG or PNG.', 'personalized-3d-prints'));
		}
		stage.setLoading(false);
	});

	/* ----- Şekil ve renkler ----- */
	root.querySelectorAll('[data-p3dp-shape]').forEach((b) => b.addEventListener('click', () => {
		state.shape = b.dataset.p3dpShape;
		el.hShape.value = state.shape;
		root.querySelectorAll('[data-p3dp-shape]').forEach((x) => x.classList.toggle('is-active', x === b));
		invalidate();
		if (state.img) {
			const g = grid();
			const keep = state.zoom;
			fit();
			state.zoom = keep; el.zoom.value = keep;
		}
		buildModel();
	}));

	const casePanel = new ColorPanel($('[data-p3dp-case-color]'), (t) => {
		state.caseColor = t[0].hex;
		el.hCase.value = state.caseColor;
		mats.case.color.set(state.caseColor);
		invalidate();
	});
	casePanel.setTargets([{ label: __('Case', 'personalized-3d-prints'), hex: state.caseColor }]);

	el.hands.querySelectorAll('button').forEach((b) => b.addEventListener('click', () => {
		state.handColor = b.dataset.hex;
		el.hHand.value = state.handColor;
		el.hands.querySelectorAll('button').forEach((x) => x.classList.toggle('is-active', x === b));
		mats.hand.color.set(state.handColor);
		invalidate();
	}));

	/* ----- Sepete eklerken dosyaları yükle ----- */
	let submitting = false;
	if (form) {
		form.addEventListener('submit', async (ev) => {
			if (submitting) return;
			if (state.uploadedFor) return;
			ev.preventDefault();
			if (!state.img) { showError(__('Please upload your photo.', 'personalized-3d-prints')); el.file.focus(); return; }
			if (button) { button.disabled = true; button.classList.add('loading'); }
			showError('');
			try {
				updateFace();
				const face = await new Promise((res) => grayCanvas.toBlob(res, 'image/png'));
				const fd = new FormData();
				fd.append('action', 'p3dp_upload');
				fd.append('type', cfg.type === 'deskphoto' ? 'deskphoto' : 'clock');
				fd.append('shape', state.shape);
				fd.append('face', face, 'face.png');
				fd.append('photo', state.photoBlob, 'photo.jpg');
				fd.append('photo_name', state.photoName);
				const shot = await (await fetch(stage.snapshot())).blob();
				fd.append('preview', shot, 'preview.png');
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

	// Test ve ürün görseli için dışarıdan erişim.
	window.P3DPClock = { state, stage, buildModel, updateFace, fit, grayCanvas };
	buildModel();
});
