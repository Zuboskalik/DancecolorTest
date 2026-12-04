import { defineConfig, loadEnv } from 'vite'
import vue from '@vitejs/plugin-vue'

export default defineConfig(({ mode }) => {
  const { CART_API_TARGET = 'http://127.0.0.1:8000' } = loadEnv(mode, process.cwd(), 'CART_')

  return {
    plugins: [vue()],
    server: {
      proxy: {
        '/api': { target: CART_API_TARGET, changeOrigin: true },
      },
    },
  }
})
