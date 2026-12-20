// Builds the browser bundles: personalized-3d-prints/src/*.js -> personalized-3d-prints/assets/js/*.js
// Translations: __() and sprintf() in the sources become wp.i18n calls, which stay readable in the
// minified output so `wp i18n make-pot` (and translate.wordpress.org) can find the strings.
import { build } from 'esbuild';

for (const name of ['designer', 'clock', 'desk']) {
	await build({
		entryPoints: [`personalized-3d-prints/src/${name}.js`],
		outfile: `personalized-3d-prints/assets/js/${name}.js`,
		bundle: true,
		minify: true,
		format: 'iife',
		define: { __: 'wp.i18n.__', sprintf: 'wp.i18n.sprintf' },
		logLevel: 'warning',
	});
	console.log('built', name);
}
