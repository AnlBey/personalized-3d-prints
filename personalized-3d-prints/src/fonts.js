// Yazı tipleri: eklentiyle gelen woff2 dosyaları (assets/fonts), sadece seçilince yüklenir.
const cache = {};

export const fam = (k) => 'P3DPF-' + k;

export function loadFont(k) {
	const cfg = window.P3DP;
	if (!cfg || !cfg.fonts || !cfg.fonts[k] || typeof FontFace === 'undefined') return Promise.resolve(false);
	if (!cache[k]) {
		const f = new FontFace(fam(k), `url(${cfg.fontBase}${k}.woff2)`);
		cache[k] = f.load().then((ff) => { document.fonts.add(ff); return true; }).catch(() => false);
	}
	return cache[k];
}

/** Yazı tipi düğmeleri: her biri kendi yazı tipiyle görünür. Seçim gizli alana yazılır. */
export function fontPicker(host, hidden, onChange) {
	const cfg = window.P3DP;
	if (!host || !hidden || !cfg.fonts) return;
	if (!document.getElementById('p3dp-fontcss')) {
		const st = document.createElement('style');
		st.id = 'p3dp-fontcss';
		st.textContent = Object.keys(cfg.fonts).map((k) => `@font-face{font-family:"${fam(k)}";src:url(${cfg.fontBase}${k}.woff2) format("woff2");font-display:swap}`).join('')
			+ '.p3dp-fonts{display:flex;flex-wrap:wrap;gap:6px;margin-top:4px}.p3dp-font{border:1px solid #cfcfcf;background:#fff;border-radius:8px;padding:6px 10px;font-size:17px;line-height:1.15;cursor:pointer;color:#111}.p3dp-font.is-active{border-color:#111;box-shadow:inset 0 0 0 1px #111}';
		document.head.appendChild(st);
	}
	host.innerHTML = '';
	host.classList.add('p3dp-fonts');
	if (!cfg.fonts[hidden.value]) hidden.value = Object.keys(cfg.fonts)[0];
	for (const [k, name] of Object.entries(cfg.fonts)) {
		const b = document.createElement('button');
		b.type = 'button';
		b.className = 'p3dp-font' + (k === hidden.value ? ' is-active' : '');
		b.textContent = name.replace(/\s*\(.*\)/, '');
		b.title = name;
		b.style.fontFamily = `"${fam(k)}", sans-serif`;
		b.addEventListener('click', async () => {
			hidden.value = k;
			host.querySelectorAll('button').forEach((x) => x.classList.toggle('is-active', x === b));
			await loadFont(k);
			onChange(k);
		});
		host.appendChild(b);
	}
}
