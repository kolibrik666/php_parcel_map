import vue from '@vitejs/plugin-vue'
import { defineConfig } from 'vite'

// https://vite.dev/config/
export default defineConfig({
  plugins: [vue()],
  server: {
    // PHP dev server: php -S localhost:8000 -t backend/public backend/public/index.php
    proxy: { '/api': 'http://localhost:8000' },
  },
})
