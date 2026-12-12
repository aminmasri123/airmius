import { defineConfig } from 'vite';
import vue from '@vitejs/plugin-vue';

export default defineConfig({
  root: 'web',
  plugins: [vue()],
  css: { postcss: { plugins: [] } },
  build: { outDir: '../dist', emptyOutDir: true }
});
