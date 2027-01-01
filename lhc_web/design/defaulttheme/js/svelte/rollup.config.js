import { spawn } from 'child_process';
import svelte from 'rollup-plugin-svelte';
import commonjs from '@rollup/plugin-commonjs';
import terser from '@rollup/plugin-terser';
import resolve from '@rollup/plugin-node-resolve';
import livereload from 'rollup-plugin-livereload';
import css from 'rollup-plugin-css-only';

const production = !process.env.ROLLUP_WATCH;

function serve() {
	let server;

	function toExit() {
		if (server) server.kill(0);
	}

	return {
		writeBundle() {
			if (server) return;
			server = spawn('npm', ['run', 'start', '--', '--dev'], {
				stdio: ['ignore', 'inherit', 'inherit'],
				shell: true
			});

			process.on('SIGTERM', toExit);
			process.on('exit', toExit);
		}
	};
}

export default {
	// Everything except main.js is loaded only by the views which need it
	input: [
		'./src/main.js',
		'./src/languages.js',
		'./src/onlinevisitors.js',
		'./src/masking.js',
		'./src/departments.js',
		'./src/cannedreplace.js',
		'./src/conditionlist.js',
		'./src/webhookconditions.js',
		'./src/incomingwebhook.js',
		'./src/restapi.js',
		'./src/startchatform.js',
		'./src/themeresources.js',
		'./src/views.js',
		'./src/brandmembers.js',
		'./src/translationtabs.js',
		'./src/invitation.js',
		'./src/bindings.js',
		'./src/formbindings.js'
	],
	output: {
		sourcemap: true,
		format: 'es',
		dir: 'public/build/',
		name: 'app',
        chunkFileNames: '[name].[hash].js'
	},
	plugins: [
		svelte({
			compilerOptions: {
				// enable run-time checks when not in production
				dev: !production,
                customElement: true
			}
		}),
		// we'll extract any component CSS out into
		// a separate file - better for performance
		//css({ output: 'bundle.css' }),

		// If you have external dependencies installed from
		// npm, you'll most likely need these plugins. In
		// some cases you'll need additional configuration -
		// consult the documentation for details:
		// https://github.com/rollup/plugins/tree/master/packages/commonjs
		resolve({
			browser: true,
			dedupe: ['svelte'],
			exportConditions: ['svelte']
		}),
		commonjs(),

		// In dev mode, call `npm run start` once
		// the bundle has been generated
		!production && serve(),

		// Watch the `public` directory and refresh the
		// browser on changes when not in production
		!production && livereload('public'),

		// If we're building for production (npm run build
		// instead of npm run dev), minify
		production && terser()
	],
	watch: {
		clearScreen: false
	}
};
