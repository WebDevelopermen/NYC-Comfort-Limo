// Only for the copy of the website that runs without WordPress (made by tools/static-site.mjs).
// It answers the questions that the plugin answers on a real server. Same rules as includes/map.php.
(() => {
  const real = window.fetch.bind(window), waiting = {}, files = {};
  const answer = (body, status = 200) => new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });

  /* ---------- Links such as booking/index.html?car=… choose the car, as the server does ---------- */
  const form = document.querySelector('form.nc-form[data-type=booking]'), link = new URLSearchParams(location.search);
  if (form) {
    const service = link.get('service'), trip = link.get('trip') ?? (service === 'Hourly Chauffeur' ? 'hourly' : '');
    const tick = (name, value) => [...form.querySelectorAll(`[name=${name}]`)].forEach((n) => { if (n.value === value) n.checked = true; });
    if (trip) tick('trip', trip);
    if (link.has('car')) tick('vehicle', link.get('car'));
    if (service && [...form.elements.service.options].some((o) => o.value === service)) form.elements.service.value = service;
  }

  /* ---------- Map files are scripts, because a page opened by double click may not fetch files ---------- */
  window.ncFile = (name, text) => waiting[name]?.(Uint8Array.from(atob(text), (c) => c.charCodeAt(0)));
  const file = (url) => {
    const [path] = url.split('?'), name = path.split('/').pop();
    files[name] ??= new Promise((ok, no) => {
      waiting[name] = ok;
      document.head.append(Object.assign(document.createElement('script'), { src: `${path}.js`, onerror: () => { delete files[name]; no(new TypeError(name)); } }));
    });
    return files[name].then((bytes) => new Response(bytes));
  };

  /* ---------- Free map services: Photon for places, OSRM for roads ---------- */
  const kept = new Map();
  const ask = async (url, wait) => {
    if (!kept.has(url)) {
      const r = await real(url, { signal: AbortSignal.timeout(wait), referrerPolicy: 'no-referrer' });
      if (!r.ok) throw new Error(String(r.status));
      kept.set(url, await r.json());
    }
    return kept.get(url);
  };
  const STATES = Object.fromEntries('Alabama AL,Alaska AK,Arizona AZ,Arkansas AR,California CA,Colorado CO,Connecticut CT,Delaware DE,District of Columbia DC,Florida FL,Georgia GA,Hawaii HI,Idaho ID,Illinois IL,Indiana IN,Iowa IA,Kansas KS,Kentucky KY,Louisiana LA,Maine ME,Maryland MD,Massachusetts MA,Michigan MI,Minnesota MN,Mississippi MS,Missouri MO,Montana MT,Nebraska NE,Nevada NV,New Hampshire NH,New Jersey NJ,New Mexico NM,New York NY,North Carolina NC,North Dakota ND,Ohio OH,Oklahoma OK,Oregon OR,Pennsylvania PA,Rhode Island RI,South Carolina SC,South Dakota SD,Tennessee TN,Texas TX,Utah UT,Vermont VT,Virginia VA,Washington WA,West Virginia WV,Wisconsin WI,Wyoming WY'.split(',').map((s) => [s.slice(0, -3), s.slice(-2)]));
  const nameOf = (p) => {
    const street = `${p.housenumber ?? ''} ${p.street ?? ''}`.trim(), town = p.city ?? p.county ?? '';
    const city = town === 'New York' && p.district ? p.district : town, state = STATES[p.state] ?? p.state ?? '', name = p.name ?? '';
    return [name, p.street && street !== name ? street : '', city !== name ? city : '', `${state !== city ? state : ''} ${p.postcode ?? ''}`.trim()].filter(Boolean).join(', ');
  };
  const kindOf = (key = '', value = '') => (key === 'aeroway' || value.startsWith('airport') ? 'air'
    : ['bakery', 'pastry', 'coffee', 'cafe', 'restaurant', 'fast_food', 'bar', 'pub', 'ice_cream', 'food_court'].includes(value) ? 'food'
      : ['hotel', 'motel', 'hostel', 'guest_house', 'apartment'].includes(value) ? 'stay'
        : ['shop', 'commercial'].includes(key) || value === 'marketplace' ? 'shop' : '');
  const search = async (q) => {
    const url = `https://photon.komoot.io/api/?${new URLSearchParams({ q, lat: 40.75, lon: -73.98, limit: 30, lang: 'en', bbox: '-179.5,18.5,-66.5,71.5' })}`;
    const body = await ask(url, 5000).catch(() => ask(url, 7000));
    const low = (s = '') => s.toLowerCase(), split = (s) => low(s).split(/[\s,]+/);
    const number = q.match(/^(\d[\d-]*)\s/)?.[1], words = split(q).filter((w) => w.length > 2), found = [];
    for (const { properties: p, geometry } of body.features ?? []) {
      if (p.countrycode !== 'US' || ['man_made', 'boundary', 'power', 'water', 'waterway'].includes(p.osm_key) || ['path', 'footway', 'construction', 'bus_stop', 'motorway', 'motorway_junction', 'industrial'].includes(p.osm_value)) continue;
      const [lon, lat] = geometry.coordinates, name = nameOf(p).slice(0, 200), town = split(`${p.city ?? ''} ${p.district ?? ''} ${p.state ?? ''}`);
      const first = low(name.split(', ')[0]).replace(/[–-]/g, ' ');
      if (!name || found.some((k) => k.name === name || (k.first === first && Math.abs(k.at[0] - lon) < 0.004 && Math.abs(k.at[1] - lat) < 0.003))) continue;
      const exact = (number && p.housenumber === number ? 10 : 0) + words.filter((w) => town.includes(w)).length + (low(p.name).replace(/^the /, '') === low(q) ? 1 : 0);
      found.push({ name, first, exact, at: [+lon.toFixed(5), +lat.toFixed(5)], code: '', kind: kindOf(p.osm_key, p.osm_value) });
    }
    return answer(found.sort((a, b) => b.exact - a.exact).slice(0, 8).map(({ name, at, code, kind }) => ({ name, at, code, kind })));
  };
  const rad = Math.PI / 180;
  const crow = (a, b) => 12742000 * Math.asin(Math.min(1, Math.sqrt(Math.sin((b[1] - a[1]) * rad / 2) ** 2 + Math.cos(a[1] * rad) * Math.cos(b[1] * rad) * Math.sin((b[0] - a[0]) * rad / 2) ** 2)));
  /** Drops points that would not be visible (Douglas-Peucker). */
  const simplify = (points, tolerance) => {
    const last = points.length - 1, keep = new Set([0, last]), stack = [[0, last]];
    while (stack.length) {
      const [a, b] = stack.pop(), dx = points[b][0] - points[a][0], dy = points[b][1] - points[a][1], length = Math.hypot(dx, dy);
      let max = 0, at = 0;
      for (let i = a + 1; i < b; i++) {
        const px = points[i][0] - points[a][0], py = points[i][1] - points[a][1], d = length > 0 ? Math.abs(px * dy - py * dx) / length : Math.hypot(px, py);
        if (d > max) { max = d; at = i; }
      }
      if (max > tolerance) { keep.add(at); stack.push([a, at], [at, b]); }
    }
    return points.filter((_, i) => keep.has(i));
  };
  const road = async (from, to) => {
    const none = () => answer({ message: 'No road route found.' }, 404);
    if (crow(from, to) > 5e6) return none();
    const detail = Math.hypot((from[0] - to[0]) * 0.76, from[1] - to[1]) > 1.5 ? 'simplified' : 'full', at = (p) => p.map((n) => n.toFixed(5)).join(',');
    const url = (server) => `${server}/route/v1/driving/${at(from)};${at(to)}?overview=${detail}&geometries=geojson`;
    const body = await ask(url('https://routing.openstreetmap.de/routed-car'), 5000).catch(() => ask(url('https://router.project-osrm.org'), 7000));
    const route = body.routes?.[0], line = route?.geometry.coordinates ?? [];
    if (line.length < 2 || crow(line[0], from) > 8000 || crow(line.at(-1), to) > 8000) return none();
    const path = line.map(([lon, lat]) => [(lon + 73.9855) * 111320 * Math.cos(40.758 * rad), (lat - 40.758) * 110950]), end = path.at(-1);
    return answer({ miles: Math.round(route.distance / 160.934) / 10, minutes: Math.round(route.duration / 60), path: simplify(path, Math.max(18, Math.hypot(end[0] - path[0][0], end[1] - path[0][1]) / 3000)).flat().map(Math.trunc) });
  };

  window.fetch = (input, options) => {
    const url = String(input?.url ?? input), job = url.match(/(?:^|\/)nyc-api\/(\w+)$/)?.[1];
    if (!job) return url.includes('assets/map/') ? file(url) : real(input, options);
    const body = JSON.parse(options.body);
    if (job === 'places') return search(body.q.trim()).catch(() => answer({}, 502));
    if (job === 'route') return road(body.from, body.to).catch(() => answer({}, 502));
    // Nothing is sent from this copy, so nothing is claimed.
    return Promise.resolve(answer({ message: job === 'promo' ? 'Promo codes cannot be checked on this copy of the website.' : 'This copy of the website cannot send forms. Your request was not sent. Please call us or write to us on WhatsApp.' }, 503));
  };
})();
