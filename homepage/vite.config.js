import { defineConfig } from 'vite'

// PHP renders the document and selects the correct public URL prefix.
// Keep the two entry names stable. Vite fingerprints the lazy scene and fonts.
export default defineConfig({
  base: './',
  publicDir: false,
  build: {
    outDir: '../portfolio-website/public/studio',
    emptyOutDir: true,
    chunkSizeWarningLimit: 650,
    rolldownOptions: {
      input: 'src/main.js',
      output: {
        entryFileNames: 'home.js',
        assetFileNames: asset => asset.names.some(name => name.endsWith('.css'))
          ? 'home.css'
          : 'assets/[name]-[hash][extname]'
      }
    }
  }
})
