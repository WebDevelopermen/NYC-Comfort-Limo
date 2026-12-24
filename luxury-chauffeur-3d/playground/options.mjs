// Shared options for the local WordPress. The whole site (files and SQLite database) lives in .local-site/.
import { mkdirSync } from 'node:fs';
import { resolve } from 'node:path';
const project = resolve(import.meta.dirname, '../..');
export const PORT = 9400;
export const site = resolve(project, process.env.LOCAL_SITE ?? '.local-site');
mkdirSync(site, { recursive: true }); // empty on the first start
const content = '/wordpress/wp-content';
export const common = [
  `--wp=${process.env.WP_VERSION ?? '7.2'}`, '--php=8.3',
  '--mount-dir-before-install', site, '/wordpress',
  '--mount-dir', resolve(project, 'nyc-comfort-core'), `${content}/plugins/nyc-comfort-core`,
  '--mount-dir', resolve(project, 'luxury-chauffeur-3d'), `${content}/themes/luxury-chauffeur-3d`,
];
