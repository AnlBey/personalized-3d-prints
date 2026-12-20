// Tarayıcı paketlerini üretir: personalized-3d-prints/src/*.js -> personalized-3d-prints/assets/js/*.js
import { build } from 'esbuild';

for (const name of ['designer', 'clock', 'desk']) {
	await build({
		entryPoints: [`personalized-3d-prints/src/${name}.js`],
		outfile: `personalized-3d-prints/assets/js/${name}.js`,
		bundle: true,
		minify: true,
		format: 'iife',
		logLevel: 'warning',
	});
	console.log('built', name);
}
