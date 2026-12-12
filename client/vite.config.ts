import { defineConfig } from 'vite';

export default defineConfig({
  base: '/build/',
  build: {
    outDir: '../public/build',
    emptyOutDir: true,
    manifest: true,
    rollupOptions: { input: 'src/main.tsx' },
  },
});
