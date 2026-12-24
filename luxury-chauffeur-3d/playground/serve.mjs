// Starts WordPress Playground on this computer only.
// The Playground CLI has no host option: it listens on every network interface
// and logs visitors in as admin, so bind its server to 127.0.0.1 here.
import { Server } from 'node:net';
import { existsSync } from 'node:fs';
import { resolve } from 'node:path';
import { common, PORT, site } from './options.mjs';
import { startMapRelay } from './map-relay.mjs';

const listen = Server.prototype.listen;

Server.prototype.listen = function (port, ...rest) {
  if (typeof port === 'number' && typeof rest[0] !== 'string') {
    return listen.call(this, port, '127.0.0.1', ...rest);
  }
  return listen.call(this, port, ...rest);
};

const port = process.env.PORT ?? PORT;
const relay = Number(port) + 1000;
startMapRelay(relay);
const installed = existsSync(resolve(site, 'wp-load.php'));
process.argv = [
  ...process.argv.slice(0, 2), 'server', ...common, `--port=${port}`, `--site-url=http://127.0.0.1:${port}`,
  '--login', '--define', 'WP_ENVIRONMENT_TYPE', 'local',
  '--define', 'NCCORE_MAP_RELAY', `http://127.0.0.1:${relay}/`,
  '--define-bool', 'WP_DEBUG', 'true', '--define-bool', 'WP_DEBUG_LOG', 'true', '--define-bool', 'WP_DEBUG_DISPLAY', 'false',
  `--blueprint=${resolve(import.meta.dirname, 'blueprint.json')}`,
  ...(installed ? ['--wordpress-install-mode=install-from-existing-files-if-needed'] : []),
  ...process.argv.slice(2).filter((a) => a !== 'start'),
];
await import('../node_modules/@wp-playground/cli/wp-playground.js');
