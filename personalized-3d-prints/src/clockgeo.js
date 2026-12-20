// Saat kasası ortak geometrisi (sunucudaki P3DP_Clock::window_poly ve leg_poly ile aynı).
import * as THREE from 'three';

/** Mekanizma yuvasının içi (altta ayak kanalıyla) ya da dışı (sleeve=true), saat yönünün tersine. */
export function windowPoly(C, sleeve = false) {
	const V = (x, y) => new THREE.Vector2(x, y);
	const hw = C.mech_w / 2 + C.fit, hh = C.mech_h / 2 + C.fit, cy = -C.mech_off;
	const nw = C.leg ? C.leg_w / 2 + C.leg_fit : 0, nd = C.leg ? C.leg_t + 2 * C.leg_fit : 0;
	const bot = cy - hh;
	if (sleeve) {
		const e = C.sleeve;
		return [V(-hw - e, bot - nd - e), V(hw + e, bot - nd - e), V(hw + e, cy + hh + e), V(-hw - e, cy + hh + e)];
	}
	const p = [V(-hw, bot)];
	if (nd > 0) p.push(V(-nw, bot), V(-nw, bot - nd), V(nw, bot - nd), V(nw, bot));
	p.push(V(hw, bot), V(hw, cy + hh), V(-hw, cy + hh));
	return p;
}

/**
 * Masa saati ayağının yandan profili: [u, v] noktaları.
 * u: saatin en altından arka yüz boyunca yukarı, v: arka yüzden geriye (mm). b: şeklin yarı yüksekliği.
 */
export function legPoly(C, b) {
	const hh = C.mech_h / 2 + C.fit, cy = -C.mech_off;
	const ut = (cy - hh) - (C.leg_t / 2 + C.leg_fit) + b;
	const a = (C.tilt * Math.PI) / 180;
	const h = C.leg_t / 2;
	const A = [ut, -C.leg_ins], E = [ut, C.leg_gap];
	const ey = E[0] * Math.cos(a) - E[1] * Math.sin(a);
	const ez = E[0] * Math.sin(a) + E[1] * Math.cos(a);
	const k = ez + ey * Math.tan((C.leg_angle * Math.PI) / 180);
	const F = [k * Math.sin(a), k * Math.cos(a)];
	const d2 = [F[0] - E[0], F[1] - E[1]];
	const l2 = Math.hypot(d2[0], d2[1]);
	let n2 = [d2[1] / l2, -d2[0] / l2];
	if (n2[0] < 0) n2 = [-n2[0], -n2[1]];
	const T = [Math.sin(a), Math.cos(a)];
	const isect = (p, d, q, e) => {
		const den = d[0] * e[1] - d[1] * e[0];
		const t = ((q[0] - p[0]) * e[1] - (q[1] - p[1]) * e[0]) / den;
		return [p[0] + t * d[0], p[1] + t * d[1]];
	};
	const side = (sg) => {
		const p1 = [A[0] + sg * h, A[1]];
		const p2 = [E[0] + sg * h * n2[0], E[1] + sg * h * n2[1]];
		return [p1, isect(p1, [0, 1], p2, d2), isect(p2, d2, [0, 0], T)];
	};
	const P = side(1), M = side(-1);
	return [P[0], P[1], P[2], M[2], M[1], M[0]];
}

/** Ayak ağı: profil (u, v) → y = u - b, z = -v; x boyunca leg_w genişliğinde, ortada. */
export function legMesh(C, b, mat) {
	const prof = new THREE.Shape(legPoly(C, b).map(([u, v]) => new THREE.Vector2(-v, u - b)));
	const geo = new THREE.ExtrudeGeometry(prof, { depth: C.leg_w, bevelEnabled: false, curveSegments: 1 });
	const leg = new THREE.Mesh(geo, mat);
	leg.rotation.y = -Math.PI / 2;
	leg.position.x = C.leg_w / 2;
	leg.castShadow = true;
	leg.userData.owned = true;
	return leg;
}

/**
 * Standart kare kuvars mekanizma önizlemesi: pil kapağı yok, kalem pil yuvası açık görünür.
 * Grup kökü mil ekseninde ve mekanizmanın ön yüzünde; gövde z = -mech_d..0, y merkezi -mech_off.
 */
export function mechMesh(C, opt = {}) {
	const mats = {
		mech: new THREE.MeshStandardMaterial({ color: 0x2a2a2c, roughness: 0.6 }),
		slot: new THREE.MeshStandardMaterial({ color: 0x18181a, roughness: 0.8, side: THREE.DoubleSide }),
		metal: new THREE.MeshStandardMaterial({ color: 0xd0d0d4, roughness: 0.25, metalness: 0.9 }),
	};
	const grp = new THREE.Group();
	grp.userData.owned = true;
	const own = (m) => { m.userData.owned = true; m.castShadow = true; grp.add(m); return m; };
	const mz0 = -C.mech_d, my = -C.mech_off;
	const slotLen = Math.min(52, C.mech_h - 6);
	const slotW = 15, frameD = Math.min(7.8, C.mech_d - 3);
	const box = (w, h, dx = 0, dy = 0) => [new THREE.Vector2(-w / 2 + dx, -h / 2 + dy), new THREE.Vector2(w / 2 + dx, -h / 2 + dy), new THREE.Vector2(w / 2 + dx, h / 2 + dy), new THREE.Vector2(-w / 2 + dx, h / 2 + dy)];
	const back = new THREE.Shape(box(C.mech_w, C.mech_h));
	back.holes.push(new THREE.Path(box(slotW, slotLen, 0, -2).reverse()));
	const frame = own(new THREE.Mesh(new THREE.ExtrudeGeometry(back, { depth: frameD, bevelEnabled: false }), mats.mech));
	frame.position.set(0, my, mz0);
	const body = own(new THREE.Mesh(new THREE.BoxGeometry(C.mech_w, C.mech_h, C.mech_d - frameD), mats.mech));
	body.position.set(0, my, mz0 + frameD + (C.mech_d - frameD) / 2);
	const trough = own(new THREE.Mesh(new THREE.CylinderGeometry(slotW / 2, slotW / 2, slotLen, 28, 1, true, -Math.PI / 2, Math.PI), mats.slot));
	trough.position.set(0, my - 2, mz0);
	const floor = own(new THREE.Mesh(new THREE.PlaneGeometry(slotW, slotLen), mats.slot));
	floor.position.set(0, my - 2, mz0 + frameD - 0.05);
	const spring = own(new THREE.Mesh(new THREE.TorusGeometry(3.2, 0.6, 8, 20), mats.metal));
	spring.rotation.x = Math.PI / 2;
	spring.position.set(0, my - 2 - slotLen / 2 + 1.5, mz0 + 4);
	const plate = own(new THREE.Mesh(new THREE.BoxGeometry(6, 0.8, 5), mats.metal));
	plate.position.set(0, my - 2 + slotLen / 2 - 0.6, mz0 + 4);
	// "+" ve "-" işaretleri: pilin yönü görünsün.
	const plus = own(new THREE.Mesh(new THREE.BoxGeometry(3, 0.7, 0.3), mats.metal));
	plus.position.set(slotW / 2 + 4, my - 2 + slotLen / 2 - 4, mz0 - 0.15);
	const plus2 = own(new THREE.Mesh(new THREE.BoxGeometry(0.7, 3, 0.3), mats.metal));
	plus2.position.copy(plus.position);
	const minus = own(new THREE.Mesh(new THREE.BoxGeometry(3, 0.7, 0.3), mats.metal));
	minus.position.set(slotW / 2 + 4, my - 2 - slotLen / 2 + 4, mz0 - 0.15);
	// Ayar düğmesi (arkada, köşede).
	const knob = own(new THREE.Mesh(new THREE.CylinderGeometry(4, 4, 1.6, 24), mats.metal));
	knob.rotation.x = Math.PI / 2;
	knob.position.set(-C.mech_w / 2 + 8, my - C.mech_h / 2 + 8, mz0 - 0.8);
	if (opt.hook) {
		const hook = own(new THREE.Mesh(new THREE.BoxGeometry(12, 6, 1.2), mats.metal));
		hook.position.set(0, my + C.mech_h / 2 - 5, mz0 - 0.4);
	}
	// Mil (kadranın içinden geçen kısım) ön yüzden dışarı.
	const shaft = own(new THREE.Mesh(new THREE.CylinderGeometry(Math.max(2, (C.shaft || 8) / 2 - 0.5), Math.max(2, (C.shaft || 8) / 2 - 0.5), 4, 24), mats.metal));
	shaft.rotation.x = Math.PI / 2;
	shaft.position.set(0, 0, 2);
	return grp;
}
