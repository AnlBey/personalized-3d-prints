// Sends a design to the server. Pages may come from a cache with an old security token (nonce);
// in that case a fresh one is requested and the upload is retried once.
export async function sendDesign(cfg, fd) {
	const post = async (body) => {
		const res = await fetch(cfg.ajaxUrl, { method: 'POST', body, credentials: 'same-origin' });
		return res.json().catch(() => null);
	};
	fd.set('nonce', cfg.nonce);
	let json = await post(fd);
	if (json && !json.success && json.data && json.data.code === 'p3dp_nonce') {
		const ask = new FormData();
		ask.append('action', 'p3dp_nonce');
		const fresh = await post(ask);
		if (fresh && fresh.success) {
			cfg.nonce = fresh.data.nonce;
			fd.set('nonce', cfg.nonce);
			json = await post(fd);
		}
	}
	return json;
}
