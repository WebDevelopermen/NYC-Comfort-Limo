// Local site only. Fetches answers of the free map services for WordPress, because the PHP emulator opens a new
// IPv4 connection for each question and those often hang. Node keeps one connection open and tries again.
import http from 'node:http';

const HOSTS = new Set(['photon.komoot.io', 'routing.openstreetmap.de', 'router.project-osrm.org']);
const kept = new Map();

async function ask(url) {
  if (kept.has(url)) return kept.get(url);
  let wait = 2500;
  for (let i = 0; i < 4; i++, wait += 1000) {
    try {
      const r = await fetch(url, { headers: { 'user-agent': 'booking-form/1.0' }, signal: AbortSignal.timeout(wait) });
      const text = await r.text();
      if (r.ok) { if (kept.size > 2000) kept.clear(); kept.set(url, text); return text; }
      if (r.status < 500 && r.status !== 429) return null;
    } catch { /* a silent connection: try again */ }
  }
  return null;
}

export function startMapRelay(port) {
  http.createServer(async (req, res) => {
    let url;
    try { url = new URL(new URL(req.url, 'http://x').searchParams.get('u')); } catch { /* refused below */ }
    if (req.method !== 'GET' || url?.protocol !== 'https:' || !HOSTS.has(url.hostname)) { res.writeHead(403); return res.end(); }
    const text = await ask(url.href);
    res.writeHead(text === null ? 502 : 200, { 'content-type': 'application/json' });
    res.end(text ?? '');
  }).on('error', (e) => console.warn('Map relay is off:', e.message)).listen(port, '127.0.0.1');
}
