// Sol taraftaki 3D sahne: dönen önizleme, santim ızgarası, ölçü etiketi.
import * as THREE from 'three';
import { OrbitControls } from 'three/examples/jsm/controls/OrbitControls.js';
import { RoomEnvironment } from 'three/examples/jsm/environments/RoomEnvironment.js';

export class Stage {
	constructor(host) {
		this.host = host;
		host.classList.add('p3dp-stage');
		this.canvasWrap = document.createElement('div');
		this.canvasWrap.className = 'p3dp-stage__canvas';
		host.appendChild(this.canvasWrap);
		this.label = document.createElement('div');
		this.label.className = 'p3dp-stage__label';
		host.appendChild(this.label);
		this.hint = document.createElement('div');
		this.hint.className = 'p3dp-stage__hint';
		this.hint.textContent = __('Drag to rotate, zoom with two fingers or the wheel', 'personalized-3d-prints');
		host.appendChild(this.hint);
		this.loading = document.createElement('div');
		this.loading.className = 'p3dp-stage__loading';
		this.loading.textContent = __('Loading…', 'personalized-3d-prints');
		host.appendChild(this.loading);

		const r = (this.renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true, preserveDrawingBuffer: true }));
		r.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
		r.outputColorSpace = THREE.SRGBColorSpace;
		r.toneMapping = THREE.ACESFilmicToneMapping;
		r.shadowMap.enabled = true;
		r.shadowMap.type = THREE.PCFShadowMap;
		this.canvasWrap.appendChild(r.domElement);

		const scene = (this.scene = new THREE.Scene());
		const pmrem = new THREE.PMREMGenerator(r);
		scene.environment = pmrem.fromScene(new RoomEnvironment(), 0.04).texture;
		scene.add(new THREE.HemisphereLight(0xffffff, 0xd8d2dc, 0.6));
		const sun = (this.sun = new THREE.DirectionalLight(0xffffff, 1.6));
		sun.castShadow = true;
		sun.shadow.mapSize.set(1024, 1024);
		scene.add(sun, sun.target);

		this.camera = new THREE.PerspectiveCamera(35, 1, 1, 20000);
		this.camera.position.set(0, 120, 600);
		const c = (this.controls = new OrbitControls(this.camera, r.domElement));
		c.enableDamping = true;
		c.autoRotate = true;
		c.autoRotateSpeed = 2.2;
		c.enablePan = false;
		c.minPolarAngle = 0.15;
		c.maxPolarAngle = Math.PI / 2 - 0.02;
		let resume;
		c.addEventListener('start', () => { c.autoRotate = false; clearTimeout(resume); this.hint.style.opacity = 0; });
		c.addEventListener('end', () => { resume = setTimeout(() => (c.autoRotate = true), 5000); });

		this.root = new THREE.Group();
		scene.add(this.root);
		this.content = new THREE.Group();
		this.root.add(this.content);

		this.floor = new THREE.Mesh(new THREE.PlaneGeometry(1, 1), new THREE.ShadowMaterial({ opacity: 0.18 }));
		this.floor.rotation.x = -Math.PI / 2;
		this.floor.receiveShadow = true;
		scene.add(this.floor);
		this.grid = null;

		this.fitTarget = { radius: 150, center: new THREE.Vector3() };
		this.fitCurrent = { radius: 150, center: new THREE.Vector3() };
		this.minFrame = 300; // mm: bu genişlikten küçük modeller kamerayı yaklaştırmaz, büyüme gözle görülür

		new ResizeObserver(() => this.resize()).observe(host);
		this.resize();
		const loop = () => {
			requestAnimationFrame(loop);
			this.tick();
		};
		loop();
	}

	setLoading(on) {
		this.loading.style.display = on ? 'flex' : 'none';
	}

	resize() {
		const w = this.host.clientWidth || 400;
		const h = this.host.clientHeight || w;
		this.renderer.setSize(w, h, false);
		this.camera.aspect = w / h;
		this.camera.updateProjectionMatrix();
	}

	clear() {
		this.content.traverse((o) => { if (o.geometry && o.userData.owned) o.geometry.dispose(); });
		this.content.clear();
	}

	/** İçerik eklendikten sonra çağrılır: zemine oturtur, ızgarayı ve kamerayı ayarlar. */
	update(labelText) {
		const box = new THREE.Box3().setFromObject(this.content);
		if (box.isEmpty()) {
			this.label.textContent = '';
			return;
		}
		// Zemine oturt ve ortala.
		const center = box.getCenter(new THREE.Vector3());
		this.content.position.x -= center.x;
		this.content.position.z -= center.z;
		this.content.position.y -= box.min.y;
		const b2 = new THREE.Box3().setFromObject(this.content);
		const size = b2.getSize(new THREE.Vector3());
		const span = Math.max(size.x, size.y, size.z);

		// Santim ızgarası (1 cm çizgiler, 5 cm'de koyu çizgi)
		const gsize = Math.ceil((Math.max(span, this.minFrame) * 1.6) / 50) * 50;
		if (!this.grid || this.grid.userData.size !== gsize) {
			if (this.grid) { this.scene.remove(this.grid); this.grid.geometry.dispose(); }
			this.grid = makeGrid(gsize);
			this.scene.add(this.grid);
		}
		this.floor.scale.set(gsize * 2, gsize * 2, 1);

		const frame = Math.max(span, this.minFrame);
		this.fitTarget.radius = frame * 0.62;
		this.fitTarget.center.set(0, Math.min(size.y, frame) * 0.45, 0);
		this.sun.position.set(frame * 0.6, frame * 1.4, frame * 0.9);
		this.sun.target.position.set(0, 0, 0);
		const sc = this.sun.shadow.camera;
		sc.left = sc.bottom = -frame;
		sc.right = sc.top = frame;
		sc.near = 1;
		sc.far = frame * 5;
		sc.updateProjectionMatrix();

		this.label.textContent = labelText || '';
	}

	tick() {
		const k = 0.12;
		const cur = this.fitCurrent, tgt = this.fitTarget;
		cur.radius += (tgt.radius - cur.radius) * k;
		cur.center.lerp(tgt.center, k);
		// Kamera mesafesini yarıçapa göre ölçekle, kullanıcının açısını koru.
		const c = this.controls;
		const offset = this.camera.position.clone().sub(c.target);
		const fov = (this.camera.fov * Math.PI) / 180;
		const want = cur.radius / Math.sin(fov / 2);
		this.zoom = this.zoom || 1;
		offset.setLength(want * this.zoom);
		c.target.copy(cur.center);
		this.camera.position.copy(cur.center).add(offset);
		c.minDistance = want * 0.35;
		c.maxDistance = want * 2.5;
		c.update();
		this.zoom = this.camera.position.distanceTo(c.target) / want;
		this.renderer.render(this.scene, this.camera);
	}

	/** Önden görünüm resmi (sipariş detayında gösterilir). Kullanıcının açısı değişmez. */
	snapshot() {
		const cam = this.camera;
		const saved = cam.position.clone();
		const t = this.controls.target;
		const dist = saved.distanceTo(t);
		cam.position.set(t.x, t.y + dist * 0.18, t.z + dist * 0.98);
		cam.lookAt(t);
		this.renderer.render(this.scene, cam);
		const url = this.renderer.domElement.toDataURL('image/png');
		cam.position.copy(saved);
		cam.lookAt(t);
		return url;
	}
}

function makeGrid(size) {
	const pos = [];
	const col = [];
	const half = size / 2;
	const light = new THREE.Color(0xe6e0ea);
	const dark = new THREE.Color(0xc9bfd1);
	for (let v = -half; v <= half + 0.001; v += 10) {
		const c = Math.round(v) % 50 === 0 ? dark : light;
		pos.push(-half, 0, v, half, 0, v, v, 0, -half, v, 0, half);
		for (let i = 0; i < 4; i++) col.push(c.r, c.g, c.b);
	}
	const g = new THREE.BufferGeometry();
	g.setAttribute('position', new THREE.Float32BufferAttribute(pos, 3));
	g.setAttribute('color', new THREE.Float32BufferAttribute(col, 3));
	const m = new THREE.LineSegments(g, new THREE.LineBasicMaterial({ vertexColors: true, transparent: true, opacity: 0.9 }));
	m.position.y = 0.05;
	m.userData.size = size;
	return m;
}
