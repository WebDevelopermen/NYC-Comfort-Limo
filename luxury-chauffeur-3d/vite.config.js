import { rmSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { defineConfig } from 'vite';

const root = import.meta.dirname;
const hotFile = resolve(root, '.vite-hot');

// Tells WordPress (inc/assets.php) that the dev server is running.
function wordpressHotFile() {
  return {
    name: 'wordpress-hot-file',
    apply: 'serve',
    configureServer(server) {
      let timer;
      server.httpServer?.once('listening', () => {
        const { port } = server.httpServer.address();
        const write = () => writeFileSync(hotFile, `http://127.0.0.1:${port}`);
        write();
        timer = setInterval(write, 5000);
      });
      const clean = () => {
        clearInterval(timer);
        rmSync(hotFile, { force: true });
      };
      server.httpServer?.once('close', clean);
      process.once('exit', clean);

      // Reload the page when PHP, templates or theme.json change.
      const watched = /\.(php|html)$|theme\.json$/;
      server.watcher.on('change', (file) => {
        if (watched.test(file)) server.ws.send({ type: 'full-reload' });
      });
    },
  };
}

export default defineConfig(({ mode }) => ({
  base: './',
  publicDir: false,
  plugins: [wordpressHotFile()],
  server: {
    host: '127.0.0.1',
    port: 5173,
    strictPort: true,
    origin: 'http://127.0.0.1:5173',
  },
  build: {
    outDir: 'dist',
    manifest: 'manifest.json',
    rolldownOptions: {
      input: [
        'src/js/main.js',
        'src/js/map.js',
        // Only `npm run build:check` bundles the library check.
        ...(mode === 'check' ? ['src/js/library-check.js'] : []),
      ],
    },
  },
}));
