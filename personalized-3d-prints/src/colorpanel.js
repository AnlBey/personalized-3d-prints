// Renk seçici: palet + özel RGB.

/* ---------- Renk seçici: palet + özel RGB ---------- */

export class ColorPanel {
	constructor(host, onChange) {
		this.host = host;
		this.onChange = onChange;
		this.targets = []; // {label, hex}
		this.active = 0;
		host.innerHTML = '';
		this.chips = document.createElement('div');
		this.chips.className = 'p3dp-chips';
		this.swatches = document.createElement('div');
		this.swatches.className = 'p3dp-swatches';
		host.append(this.chips, this.swatches);
		const cfg = window.P3DP;
		cfg.palette.forEach((p) => {
			const b = document.createElement('button');
			b.type = 'button';
			b.className = 'p3dp-swatch';
			b.style.background = p.hex;
			b.title = p.name;
			b.setAttribute('aria-label', p.name);
			b.dataset.hex = p.hex.toLowerCase();
			b.addEventListener('click', () => this.pick(p.hex));
			this.swatches.appendChild(b);
		});
		const custom = document.createElement('label');
		custom.className = 'p3dp-swatch p3dp-swatch--custom';
		custom.title = __('Custom color (RGB)', 'personalized-3d-prints');
		this.input = document.createElement('input');
		this.input.type = 'color';
		this.input.addEventListener('input', () => this.pick(this.input.value));
		custom.append(this.input, document.createTextNode('RGB'));
		this.swatches.appendChild(custom);
	}

	setTargets(targets) {
		this.targets = targets;
		if (this.active >= targets.length) this.active = 0;
		this.renderChips();
	}

	renderChips() {
		this.chips.innerHTML = '';
		this.chips.hidden = this.targets.length < 2;
		this.targets.forEach((t, i) => {
			const b = document.createElement('button');
			b.type = 'button';
			b.className = 'p3dp-chip' + (i === this.active ? ' is-active' : '');
			b.innerHTML = '<i></i><span></span>';
			b.querySelector('i').style.background = t.hex;
			b.querySelector('span').textContent = t.label;
			b.addEventListener('click', () => { this.active = i; this.renderChips(); });
			this.chips.appendChild(b);
		});
		const cur = this.targets[this.active];
		if (cur) {
			this.input.value = cur.hex;
			this.swatches.querySelectorAll('.p3dp-swatch').forEach((s) => s.classList.toggle('is-active', s.dataset.hex === cur.hex.toLowerCase()));
		}
	}

	pick(hex) {
		const t = this.targets[this.active];
		if (!t) return;
		if (t.all) this.targets.forEach((x) => (x.hex = hex));
		else t.hex = hex;
		this.renderChips();
		this.onChange(this.targets);
	}
}

