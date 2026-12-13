import tailwindcss from '@tailwindcss/vite';
import { defineConfig } from 'vite';

export default defineConfig(({ mode }) => ({
	input: { admin: './assets/app.ts' },
	base: './',
	publicDir: false,
	envDir: false,
	plugins: [tailwindcss()],
	build: {
		outDir: mode === 'development' ? 'www/build/admin' : 'www/prod-build/build/admin',
		manifest: true,
		sourcemap: mode === 'development',
	},
}));
