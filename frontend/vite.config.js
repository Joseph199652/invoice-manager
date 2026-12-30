import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

export default defineConfig({
  plugins: [react()],
  // "npm run dev" sends API calls to the PHP server.
  server: { proxy: { '/api': 'http://127.0.0.1:8098' } },
});
