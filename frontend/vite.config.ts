import vue from '@vitejs/plugin-vue'
import { defineConfig } from 'vite'

// https://vite.dev/config/
export default defineConfig({
  plugins: [vue()],
  // MapLibre is one 1 MB chunk, loaded only when the OpenFreeMap base map is shown.
  build: { chunkSizeWarningLimit: 1100 },
  server: {
    // PHP dev server: composer serve in backend/
    proxy: { '/api': 'http://localhost:8000' },
  },
})
