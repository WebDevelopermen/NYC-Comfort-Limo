// The city map: homepage journey and booking ticket. The page works before and without this file.
// Saved routes are real roads, measured once. They are shown as approximate and are not live routing.
import gsap from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';

gsap.registerPlugin(ScrollTrigger);
gsap.ticker.lagSmoothing(0); // on slow devices animations skip frames instead of running long
const $ = (s, root = document) => root.querySelector(s);
const $$ = (s, root = document) => [...root.querySelectorAll(s)];
const config = JSON.parse($('#nccore-map').textContent);
const PLACE = config.places; // id => [full name, short name]
const AIR = ['jfk', 'lga', 'ewr', 'teb'];
const still = matchMedia('(prefers-reduced-motion: reduce)').matches;
const small = matchMedia('(max-width: 820px)');
const idOf = (text = '') => Object.keys(PLACE).find((id) => PLACE[id][0].toLowerCase() === text.trim().toLowerCase());

// Each scene is a place on the map. Distances in metres, angles in degrees.
const VIEWS = {
  harbor: { x: 8200, y: -8600, heading: 300, pitch: 27, distance: 27000 },
  midtown: { x: -500, y: -900, heading: 29, pitch: 27, distance: 3800 },
  downtown: { x: -2100, y: -5600, heading: 332, pitch: 21, distance: 2900 },
  park: { x: 300, y: 700, heading: 205, pitch: 19, distance: 3300 },
  avenue: { x: -900, y: -2300, heading: 74, pitch: 20, distance: 3600 },
  island: { x: 21000, y: -2500, heading: 72, pitch: 30, distance: 46000 },
  region: { x: 9000, y: 9000, heading: 12, pitch: 56, distance: 108000 },
  contact: { x: -300, y: -2600, heading: 22, pitch: 13, distance: 7200 },
};
const airportsView = () => ({ x: 1200, y: -4200, heading: 4, pitch: 52, distance: small.matches ? 124000 : 80000 });

/* ---------- Starting the map ---------- */
async function createMap(canvas) {
  const options = { base: config.data, version: config.version };
  const city = import('./map/city.js'); // starts loading while the browser is being checked
  city.catch(() => {});
  const wish = new URLSearchParams(location.search).get('render'); // ?render=flat helps testing
  let webgl = false, software = false;
  try {
    const gl = document.createElement('canvas').getContext('webgl2');
    webgl = !!gl && wish !== 'flat' && !navigator.connection?.saveData;
    const info = gl?.getExtension('WEBGL_debug_renderer_info');
    software = /basic render|swiftshader|llvmpipe|software/i.test(info ? gl.getParameter(info.UNMASKED_RENDERER_WEBGL) : '');
    gl?.getExtension('WEBGL_lose_context')?.loseContext();
  } catch { /* the flat map is used */ }
  if (webgl) {
    try {
      const map = await (await city).createCity(canvas, { ...options, software, lowPower: small.matches });
      canvas.addEventListener('webglcontextlost', (e) => { e.preventDefault(); document.body.classList.remove('map-ready'); });
      canvas.addEventListener('webglcontextrestored', () => { document.body.classList.add('map-ready'); map.draw(); });
      return map;
    } catch (error) {
      console.warn('3D map unavailable, using the flat map.', error);
      const fresh = canvas.cloneNode(); // a canvas that had WebGL cannot switch to 2D
      canvas.replaceWith(fresh);
      canvas = fresh;
    }
  }
  return (await import('./map/flat.js')).createFlatMap(canvas, options);
}
/** The map starts as soon as the text and the form have been painted. A hidden tab paints nothing, so it does not wait. */
const start = (run) => {
  let begun = false;
  const go = () => { if (!begun) { begun = true; run().catch(quiet); } };
  if (performance.getEntriesByName('first-contentful-paint').length || document.hidden) { go(); return; }
  requestAnimationFrame(() => setTimeout(go, 30));
  setTimeout(go, 1500);
};

/* ---------- Camera, routes and signs ---------- */
function stage(map, { offset, animate = true }) {
  let flight = null, drive = null, goal = null, arrival = null, running = null;
  let country = null, loading = null, abroad = '', waiting = false, frame = null; // the map of the USA, for trips outside our area
  const onCity = map.project.bind(map);
  const picture = $('.map canvas') ?? $('.nc-ticket-map canvas');
  // A computer that needs long for one picture gets the new view at once instead of a jerky flight.
  let motion = animate && !still && map.cost() < 28;
  const calm = () => { if (!motion) return; motion = false; map.lighter(); flight?.progress(1); drive?.progress(1); };
  /** The From and To signs come down onto their places. */
  const land = (wait) => $$('.signs .sign.on:not(.off)').forEach((s, i) => s.animate(
    { opacity: [0, 1, 1], translate: ['0 -46px', '0 5px', '0 0'], offset: [0, .72, 1] },
    { duration: 520, delay: wait + i * 130, easing: 'ease-out', fill: 'backwards' },
  ));
  /** Slow computers: the city is drawn once, then the browser only moves that finished picture. */
  function arrive() {
    arrival?.cancel();
    const mine = arrival = picture.animate({ transform: ['scale(1.55)', 'scale(1)'], opacity: [.15, 1, 1] }, { duration: 1050, easing: 'cubic-bezier(.16, .8, .3, 1)' });
    mine.pause(); // until the new picture is there
    map.draw();
    requestAnimationFrame(() => requestAnimationFrame(() => { if (mine === arrival) { land(350); mine.play(); } }));
  }
  /** The yellow line lies over the map as a drawing of its own, so the city need not be drawn again for every step. */
  const sheet = document.createElementNS('http://www.w3.org/2000/svg', 'svg'), pen = document.createElementNS('http://www.w3.org/2000/svg', 'path');
  sheet.setAttribute('class', 'map-line');
  sheet.setAttribute('aria-hidden', 'true');
  sheet.append(pen);
  picture.after(sheet);
  const wipe = () => { running = null; pen.setAttribute('d', ''); };
  const moving = () => waiting || flight?.isActive() || ['running', 'paused'].includes(arrival?.playState);
  const far = (id) => {
    const [x, y] = map.data.places[id];
    return x < -75e3 || x > 175e3 || y < -65e3 || y > 130e3; // the land of the 3D map ends a little farther out
  };
  function leave() {
    if (!abroad) return;
    abroad = ''; waiting = false; map.project = onCity; goal = null;
    country?.hide();
  }
  /** Loads the map of the USA once, however often it is asked for. */
  const prepare = () => (loading ??= import('./map/usa.js').then((m) => m.createCountry(picture, { base: config.data, version: config.version })));
  // It is fetched while the first place is typed, so a far trip does not wait for it.
  addEventListener('input', (e) => { if (['pickup', 'dropoff'].includes(e.target.name)) prepare().catch(() => { loading = null; }); });
  /** The USA, with the places and the road inside the free part. */
  async function travel(ids, box, road, place) {
    const key = ids.join(), again = abroad === key, mine = frame = {};
    abroad = key; flight?.kill(); goal = null; waiting = true;
    try {
      country = await prepare();
    } catch (error) { loading = null; if (mine === frame) { waiting = false; abroad = ''; } quiet(error); return; }
    if (mine !== frame || abroad !== key) return;
    const ends = ids.map((id) => map.data.places[id]), path = road ? map.data.routes[road].path : [], points = [...ends];
    for (let i = 0; i + 1 < path.length; i += 2) points.push([path[i], path[i + 1]]);
    waiting = false;
    country.show(points, ends, { ...box, ...box.flat }); // phones: exactly the strip under the form
    map.project = country.project;
    place();
    if (still || again) return;
    arrival?.cancel();
    arrival = country.canvas.animate({ transform: ['scale(1.45)', 'scale(1)'], opacity: [.15, 1, 1] }, { duration: 1050, easing: 'cubic-bezier(.16, .8, .3, 1)' });
    land(350);
  }
  return {
    /** Shows a trip, or one place: the 3D city in our area, the map of the USA outside it. */
    go(from, to, box, road, place) {
      const ids = [from, to].filter(Boolean);
      if (ids.some(far)) { travel(ids, box, road, place); return; }
      leave();
      if (ids.length < 2) this.fly(ids[0] === 'midtown' ? VIEWS.midtown : close(map, ids[0]));
      else this.fly(this.tripView(from, to, box, road), 1.2, true);
    },
    /** The approved view for every trip: low over one end, with the road running to the other end near the horizon. */
    viewOf(from, to, turned = false) {
      const at = (p) => (Array.isArray(p) ? p : map.data.places[p]);
      const a = at(from), b = at(to), full = Math.hypot(b[0] - a[0], b[1] - a[1]) || 1;
      // Stand at the end with more city around it, or at an address rather than an airport.
      const city = (p, q) => map.builtUp(p[0] + ((q[0] - p[0]) / full) * 1200, p[1] + ((q[1] - p[1]) / full) * 1200);
      const better = AIR.includes(from) !== AIR.includes(to) ? AIR.includes(from) : city(b, a) > city(a, b) * 1.15;
      const second = better !== turned;
      const place = second ? b : a, far = second ? a : b;
      const dx = far[0] - place[0], dy = far[1] - place[1];
      const heading = (Math.atan2(dx, dy) * 180) / Math.PI;
      // On phones only a low strip of the map is free, so the trip lies across it.
      if (this.across?.()) return { x: place[0] + dx * .5, y: place[1] + dy * .5, heading: heading - 90, pitch: 50, distance: Math.max(3500, full * 1.5) };
      return { x: place[0] + dx * .07, y: place[1] + dy * .07, heading, pitch: 15.5, distance: Math.min(6200, Math.max(1900, full * 1.3)) };
    },
    /** The view of a trip. Once the road is known, it is seen from the end that shows more of it. */
    tripView(from, to, box, road) {
      const first = this.fit(this.viewOf(from, to), [from, to], box);
      const path = road && !this.across?.() ? map.data.routes[road].path : null;
      if (!path) return first;
      const step = Math.max(1, Math.floor(path.length / 80)) * 2, points = [];
      for (let i = 0; i + 1 < path.length; i += step) points.push([path[i], path[i + 1]]);
      const shows = (view) => map.see({ ...view, ...offset() }, points).filter((p) => p.visible && p.x > box.left - 60 && p.x < box.right + 60 && p.y < box.bottom + 150).length / points.length;
      // A little further back is fine when it brings the road into the picture.
      const wider = (view) => { let v = view, seen = shows(v); for (let i = 0; i < 5 && seen < .97; i++) { v = { ...v, distance: v.distance * 1.13 }; seen = shows(v); } return [v, seen]; };
      const [a, seenA] = wider(first);
      if (seenA > .9) return a;
      const [b, seenB] = wider(this.fit(this.viewOf(from, to, true), [from, to], box));
      return seenB > seenA + .1 ? b : a;
    },
    /** Moves back until every given place is inside the free part of the map. */
    fit(view, places, box) {
      const points = places.filter(Boolean).map((p) => map.data.places[p]);
      const seen = { ...view, ...offset() };
      for (let i = 0; i < 14; i++) {
        if (map.see(seen, points).every((p) => p.visible && p.x > box.left && p.x < box.right && p.y > box.top && p.y < box.bottom)) break;
        seen.distance *= 1.14;
        seen.pitch = Math.min(this.across?.() ? 56 : 25, seen.pitch + 1);
      }
      return { ...view, distance: seen.distance, pitch: seen.pitch };
    },
    /** `trip`: the visitor chose a place, so the signs come down when the camera arrives. */
    fly(view, duration = 1.8, trip = false) {
      leave();
      const to = { ...view, ...offset() };
      // Turn the short way round.
      to.heading = map.view.heading + ((((to.heading - map.view.heading) % 360) + 540) % 360) - 180;
      const near = (v, by) => v && Math.hypot(v.x - to.x, v.y - to.y) < 5 && Math.abs(v.distance - to.distance) <= to.distance * by;
      const same = goal && Object.keys(to).every((k) => Math.abs((k === 'heading' ? ((goal[k] - to[k]) % 360) : goal[k] - to[k])) < (k.startsWith('shift') ? .001 : .5));
      if (flight?.isActive() && same) return; // already on the way there
      if (!motion && same) return; // the picture is already right
      const again = near(goal, .6); // the same trip, only a little closer or further away
      goal = to;
      flight?.kill();
      if (!motion) { Object.assign(map.view, to); if (still || !animate || again) map.draw(); else arrive(); return; }
      if (trip && !again) requestAnimationFrame(() => requestAnimationFrame(() => land(duration * 620)));
      let last = 0, slow = 0, n = 0;
      flight = gsap.to(map.view, { ...to, duration, ease: again ? 'power2.out' : 'power2.inOut', onUpdate() {
        map.draw();
        const now = performance.now();
        if (++n > 3 && !document.hidden) slow = now - last > 60 ? slow + 1 : Math.max(0, slow - 1);
        last = now;
        if (slow > 2) calm();
      } });
    },
    /** The visitor chose a trip: when the camera has arrived, the line runs from From to To. */
    trip(id, reverse = false, count = () => {}) {
      if (still && !abroad) { this.route(id, reverse); count(1); return; }
      drive?.kill();
      wipe();
      map.hideRoutes();
      const mine = running = {}, flat = map.data.routes[id].path, wide = picture.clientWidth, high = picture.clientHeight;
      let began = 0, spots = [], far = [0];
      const done = () => {
        if (abroad) return; // the drawing is the line
        map.showRoute(id, { reverse });
        // The drawing goes once the same line is part of the map.
        let n = 0;
        const later = () => { if (mine !== running) return; if (++n > 3) wipe(); else requestAnimationFrame(later); };
        requestAnimationFrame(later);
      };
      const step = (now) => {
        if (mine !== running) { count(1); return; } // stopped on the way: the whole number stays
        if (!began) {
          if (moving()) { requestAnimationFrame(step); return; }
          began = now;
          for (let i = 0; i + 1 < flat.length; i += 2) spots.push(map.project([flat[i], flat[i + 1]]));
          if (reverse) spots.reverse();
          // Even speed on the screen. Long stretches outside the picture are passed quickly.
          for (let i = 1; i < spots.length; i++) far.push(far[i - 1] + Math.min(400, Math.hypot(spots[i].x - spots[i - 1].x, spots[i].y - spots[i - 1].y)));
        }
        if (picture.clientWidth !== wide || picture.clientHeight !== high) { count(1); done(); if (!abroad) wipe(); return; }
        const t = Math.min(1, (now - began) / (still ? 1 : 1700)), at = far.at(-1) * (t < .5 ? 2 * t * t : 1 - (2 - 2 * t) ** 2 / 2);
        let d = '', on = false;
        for (let i = 0; i < spots.length && (i === 0 || far[i - 1] < at); i++) {
          let { x, y } = spots[i];
          if (spots[i].front === false) { on = false; continue; }
          if (far[i] > at && on) { const k = (at - far[i - 1]) / (far[i] - far[i - 1]), b = spots[i - 1]; x = b.x + (x - b.x) * k; y = b.y + (y - b.y) * k; }
          d += `${on ? 'L' : 'M'}${x.toFixed(1)} ${y.toFixed(1)}`;
          on = true;
        }
        pen.setAttribute('d', d);
        count(t < 1 ? at / (far.at(-1) || 1) : 1);
        if (t < 1) requestAnimationFrame(step); else done();
      };
      requestAnimationFrame(step);
    },
    /** The road of a trip. It stands there at once; only the scenes further down draw it with a moving light. */
    route(id, reverse = false, draw = false) {
      drive?.kill();
      wipe();
      map.hideRoutes();
      if (!id) return;
      if (!draw) { map.showRoute(id, { reverse }); return; }
      if (!motion) { map.showRoute(id, { reverse }); map.moveCar(id, reverse ? 0 : 1); return; }
      const t = { p: 0 };
      drive = gsap.to(t, { p: 1, duration: 1.9, delay: .25, ease: 'power1.inOut', onUpdate() { map.showRoute(id, { progress: t.p, reverse }); map.moveCar(id, reverse ? 1 - t.p : t.p); } });
    },
    stop() { drive?.kill(); wipe(); },
    abroad: () => !!abroad,
    /** The road on the map of the USA, as dots on the screen. */
    road: () => (abroad && !waiting && country ? country.road() : []),
  };
}
const routeKey = (map, from, to) => (from && to ? [`${from}-${to}`, `${to}-${from}`].find((k) => map.data.routes[k]) : undefined);
const overlap = (a, b) => a.left < b.right + 8 && a.right > b.left - 8 && a.top < b.bottom && a.bottom > b.top;

/* ---------- Roads outside the saved routes. booking.js finds them, so the map and the price agree ---------- */
const METRE = [111320 * Math.cos((40.758 * Math.PI) / 180), 110950];
const toMap = ([lon, lat]) => [(lon + 73.9855) * METRE[0], (lat - 40.758) * METRE[1]];
let asked = 0;
async function liveRoute(map, from, to) {
  const turn = ++asked;
  const route = await globalThis.nccoreRoute?.(from, to);
  if (!route?.path || turn !== asked) return null;
  const id = `live-${turn}`;
  map.addRoute(id, route);
  return { id, miles: route.miles, minutes: route.minutes };
}
/** The place in a field: a saved place, or a found address that the map learns under the field's own name. */
const label = {};
const nameOf = (id) => label[id] ?? PLACE[id]?.[1] ?? '';
function spot(map, field) {
  const id = idOf(field.value), at = !id && globalThis.nccoreAt?.(field.value);
  if (id || !at) return id;
  const own = `own-${field.name}`, [title, town = ''] = field.value.split(','), code = title.match(/\(([A-Z]{3})\)$/)?.[1];
  const first = code ? `${code} ${town.trim()}`.trim() : title;
  map.data.places[own] = toMap(at);
  label[own] = first.length > 24 ? `${first.slice(0, 23).trim()}…` : first;
  return own;
}
const close = (map, id, distance = 5200) => { const [x, y] = map.data.places[id]; return { x, y, heading: 29, pitch: 19, distance }; };
const ASK = config.search ? 'Choose the address from the matches to see the road and the miles.' : 'You can book any address. This map only draws rides between the airports and our main areas.';
const LOST = 'We could not measure this road. You can still book it, and we write back with the price.';
const FAR = 'We found no road between these places. You can still send us the trip, and we write back.';
const long = (miles) => (miles < 10 ? Number(miles).toFixed(1) : Math.round(miles).toLocaleString('en-US'));
/** The little line of a sign stands exactly on its place, also when the sign had to stop at an edge. */
const pin = (sign, x, place, width) => sign.style.setProperty('--pin', `${Math.round(Math.min(Math.max(place - x, 9), width - 9))}px`);

/** Miles that grow with the yellow line. Returns a function that takes the drawn part of the road, 0 to 1. */
function countMiles(el, miles) {
  const turn = countMiles.turn = {};
  const show = (part) => { if (turn === countMiles.turn) el.textContent = `${part >= 1 ? long(miles) : miles < 10 ? (miles * part).toFixed(1) : Math.floor(miles * part).toLocaleString('en-US')} miles`; };
  el.style.minWidth = '';
  show(1);
  if (still) return () => {};
  el.style.minWidth = `${Math.ceil(el.getBoundingClientRect().width)}px`; // the room of the whole number, so nothing moves while it counts
  show(0);
  return show;
}
const outside = (map, ...ids) => ids.some((id) => id && Math.hypot(...map.data.places[id]) > 260000);
const time = (min) => (min >= 60 ? `${Math.floor(min / 60)} h ${min % 60} min` : `${min} min`);

/* ---------- Homepage ---------- */
function home(canvas, planner) {
  const signsBox = $('.map .signs');
  const plate = $('.ride-miles'), milesText = $('strong', plate), restText = $('span', plate), note = $('.route-note', planner);
  let saying = 0;
  const say = (miles, text) => {
    saying++;
    plate.hidden = !miles;
    note.classList.remove('waits'); if (!miles) return null;
    const count = countMiles(milesText, miles), mine = saying;
    restText.textContent = text;
    note.classList.toggle('waits', !still); // it names the miles too, so it shows when the line has arrived
    return (part) => { count(part); if (part >= 1 && mine === saying) note.classList.remove('waits'); };
  };
  const { pickup, dropoff } = planner.elements;
  const scenes = $$('[data-view]');
  const signs = new Map();
  let map = null, show = null, scene = 'ride', current = {};
  const view = () => scene.dataset?.view ?? scene;

  const offset = () => (small.matches ? { shiftX: 0, shiftY: scene === 'ride' ? strip() : -.17 } : { shiftX: view() === 'airports' ? .115 : view() === 'region' || (scene === 'ride' && innerWidth < 1120) ? .17 : scene === 'ride' ? (innerWidth < 1600 ? .25 : .2) : .13, shiftY: .02 });

  /** Phones: the middle of the free strip under the form, as a part of the screen height. */
  const strip = () => { const { top, bottom } = free(); return Math.min(.38, (top + bottom) / 2 / innerHeight - .5); };
  function placeSigns() {
    const { from, to } = current;
    const ends = scene.dataset?.from ? [scene.dataset.from, scene.dataset.to] : [];
    const shown = { ride: [from, to], airports: [...AIR, 'midtown'], region: Object.keys(PLACE), island: ['jfk', 'lga', 'gardencity'] }[view()] ?? ends;
    const chosen = scene === 'ride' ? [from, to] : view() === 'airports' ? ['midtown'] : ends;
    const taken = $$('header .top > *').map((s) => s.getBoundingClientRect());
    if (scene === 'ride') taken.push(...[planner, plate, ...$$('.ride-copy > *')].map((s) => s.getBoundingClientRect()));
    else taken.push(...$$('.sheet').map((s) => s.getBoundingClientRect()).filter((r) => r.bottom > 0 && r.top < innerHeight));
    const exits = $('.exits')?.getBoundingClientRect();
    if (exits?.width) taken.push(exits);
    // Chosen ends are placed first, others only where there is room.
    for (const [id, b] of [...signs].sort((m, n) => chosen.includes(n[0]) - chosen.includes(m[0]))) {
      if (!map.data.places[id]) { b.classList.add('off'); continue; }
      if (label[id]) b.firstChild.textContent = label[id];
      const p = map.project(map.data.places[id], id === 'midtown' || id === 'downtown' ? 260 : 0);
      const w = b.offsetWidth, main = chosen.includes(id), room = innerWidth - w - 10;
      const x = main && p.x > 0 && p.x < innerWidth ? Math.min(Math.max(p.x - w / 2, 10), room) : p.x - w / 2;
      const fits = (y) => y > 60 && x > 8 && x + w < innerWidth - 8 && (!small.matches || y + 44 < innerHeight - 50) && !taken.some((t) => overlap({ left: x, right: x + w, top: y, bottom: y + 44 }, t));
      // The two ends of the trip may hang under their place when there is no room above it.
      const above = fits(p.y - 66), y = above || !main ? p.y - 66 : p.y + 20;
      const box = { left: x, right: x + w, top: y, bottom: y + 44 };
      const ok = shown.includes(id) && p.visible && (above || (main && fits(y)));
      b.classList.toggle('under', ok && !above);
      b.classList.toggle('off', !ok);
      b.classList.toggle('on', chosen.includes(id));
      b.firstChild.dataset.end = scene !== 'ride' ? '' : id === from ? 'From ' : id === to ? 'To ' : '';
      if (ok) { taken.push(box); pin(b, x, p.x, w); b.style.transform = `translate(${Math.round(x)}px, ${Math.round(y)}px)`; }
    }
  }

  /** The part of the map that the form and the big number leave free. */
  function free() {
    const f = planner.getBoundingClientRect();
    if (small.matches) { const y = Math.min(f.bottom, innerHeight - 260); return { left: 62, right: innerWidth - 62, top: y + 14, bottom: innerHeight - 110, flat: { top: Math.min(f.bottom, innerHeight - 110) + 8, bottom: innerHeight - 30 } }; }
    return { left: f.right + 70, right: innerWidth - 110, top: 88, bottom: innerHeight - 190, clear: [plate.getBoundingClientRect()] };
  }
  async function update(move = true) {
    const hourly = planner.elements.trip.value === 'hourly';
    const from = map ? spot(map, pickup) : idOf(pickup.value), to = hourly ? undefined : map ? spot(map, dropoff) : idOf(dropoff.value);
    asked++;
    if (hourly) {
      note.textContent = 'Your chauffeur stays with you between stops.';
      say(0);
      current = { from };
      show?.route(null);
      map?.draw();
      if (move) { if (from) show?.go(from, null, free(), null, placeSigns); else show?.fly(VIEWS.midtown); }
      return;
    }
    const key = map && routeKey(map, from, to);
    if (!map) return;
    if (key) {
      const { miles } = map.data.routes[key];
      current = { from, to };
      const count = say(miles, `${PLACE[from][1]} to ${PLACE[to][1]}`);
      note.textContent = `About ${Math.round(miles)} miles by road, ${PLACE[from][1]} to ${PLACE[to][1]}.`;
      if (move) { show.go(from, to, free(), key, placeSigns); show.trip(key, !key.startsWith(from), count); } else { show.route(key, !key.startsWith(from)); count(1); }
      return;
    }
    current = { from, to };
    say(0);
    const both = from && to && from !== to;
    note.textContent = !pickup.value.trim() || !dropoff.value.trim() ? '' : from && from === to ? 'Choose two different places.' : both ? 'Finding the road' : ASK;
    show.route(null);
    map.draw();
    if (!both) { if (move && (from ?? to)) show.go(from ?? to, null, free(), null, placeSigns); return; }
    if (move) show.go(from, to, free(), null, placeSigns);
    const turn = asked + 1, live = await liveRoute(map, pickup.value, dropoff.value);
    if (turn !== asked) return; // another trip was chosen in the meantime
    if (!live) { note.textContent = outside(map, from, to) ? FAR : LOST; return; }
    const count = say(live.miles, `${nameOf(from)} to ${nameOf(to)}`);
    note.textContent = `About ${live.miles < 10 ? live.miles : long(live.miles)} miles by road, ${time(live.minutes)} without traffic.`;
    if (scene === 'ride') { show.go(from, to, free(), live.id, placeSigns); show.trip(live.id, false, count); } else count(1);
  }

  function choose(id) {
    if (planner.elements.trip.value === 'hourly') $('[value=one-way]', planner).click();
    // Tapping a sign replaces the matching end of the trip.
    const airField = AIR.includes(idOf(dropoff.value)) && !AIR.includes(idOf(pickup.value)) ? dropoff : pickup;
    (AIR.includes(id) ? airField : airField === pickup ? dropoff : pickup).value = PLACE[id][0];
    update();
  }
  const goToPlanner = (field = 'pickup') => { planner.scrollIntoView({ behavior: still ? 'auto' : 'smooth', block: small.matches ? 'start' : 'end' }); planner.elements[field].focus({ preventScroll: true }); };

  let last = '';
  planner.addEventListener('change', (e) => {
    if (!['pickup', 'dropoff', 'trip'].includes(e.target.name)) return;
    const trip = [pickup.value, dropoff.value, planner.elements.trip.value].join('|');
    if (trip !== last) { last = trip; update(); }
  });
  $('.swap', planner).addEventListener('click', () => { [pickup.value, dropoff.value] = [dropoff.value, pickup.value]; update(); });
  document.addEventListener('click', (e) => {
    const link = e.target.closest('.scene a[href="#booking"]');
    if (!link) return;
    e.preventDefault();
    const { from, to, mode } = link.closest('.scene').dataset;
    $(`[value=${['hourly', 'full-day'].includes(mode) ? 'hourly' : 'one-way'}]`, planner).click();
    if (from && to) { pickup.value = PLACE[from][0]; dropoff.value = PLACE[to][0]; update(false); }
    goToPlanner();
  });

  function enter(next) {
    if (scene === next) return;
    scene = next;
    if (!map) return;
    show.stop();
    const name = view();
    if (name === 'ride') { update(); return; }
    if (name === 'airports') {
      map.hideRoutes();
      AIR.forEach((a) => map.showRoute(`${a}-midtown`));
      show.fly(airportsView(), 2.6);
      return;
    }
    const key = routeKey(map, scene.dataset.from, scene.dataset.to);
    show.route(key ?? null, !!key && !key.startsWith(scene.dataset.from), true);
    const v = VIEWS[name] ?? VIEWS.midtown;
    show.fly(name === 'region' && small.matches ? { ...v, distance: v.distance * 1.5 } : v, 2.6);
  }
  const watch = (el, name) => ScrollTrigger.create({ trigger: el, start: 'top 60%', end: 'bottom 60%', onToggle: (t) => t.isActive && enter(name) });
  watch($('.ride'), 'ride');
  scenes.forEach((el) => watch(el, el));

  $$('.airport-list a').forEach((a) => {
    const id = a.dataset.air;
    const light = (on) => { if (map && view() === 'airports') AIR.forEach((x) => map.showRoute(`${x}-midtown`, { alpha: !on || x === id ? 1 : .22, px: on && x === id ? 8 : 5 })); };
    a.addEventListener('pointerenter', () => light(true)); a.addEventListener('pointerleave', () => light(false));
    a.addEventListener('focus', () => light(true)); a.addEventListener('blur', () => light(false));
  });

  /* The road index on the right edge. */
  const stops = [['Book', $('.ride')], ['Services', scenes.find((s) => !s.classList.contains('airports'))], ['Airports', $('.airports')], ['Cars', $('.cars')], ['Areas', $('[data-view=region]')], ['Contact', $('.scene--contact')]].filter(([, el]) => el);
  const nav = Object.assign(document.createElement('nav'), { className: 'exits' });
  nav.setAttribute('aria-label', 'On this page');
  const links = stops.map(([label, el], i) => {
    el.id ||= `stop-${i}`;
    const a = Object.assign(document.createElement('a'), { href: `#${el.id}` });
    a.append(Object.assign(document.createElement('span'), { textContent: label }));
    nav.append(a);
    return a;
  });
  $('main').before(nav);
  const mark = () => {
    const at = stops.findLastIndex(([, el]) => el.getBoundingClientRect().top <= innerHeight / 2);
    links.forEach((a, i) => (i === Math.max(0, at) ? a.setAttribute('aria-current', 'true') : a.removeAttribute('aria-current')));
  };
  ScrollTrigger.create({ start: 0, end: 'max', onUpdate: mark });
  mark();

  start(async () => {
    map = await createMap(canvas);
    show = stage(map, { offset });
    show.across = () => small.matches && scene === 'ride';
    for (const id of Object.keys(PLACE)) {
      const b = Object.assign(document.createElement('button'), { type: 'button', className: 'sign off' });
      b.append(Object.assign(document.createElement('span'), { textContent: PLACE[id][1] }));
      b.setAttribute('aria-label', `Use ${PLACE[id][0]} for this ride`);
      b.addEventListener('click', () => { choose(id); if (scene !== 'ride') goToPlanner(); });
      signsBox.append(b);
      signs.set(id, b);
    }
    for (const id of ['own-pickup', 'own-dropoff']) {
      const s = Object.assign(document.createElement('span'), { className: 'sign off' });
      s.append(document.createElement('span'));
      signsBox.append(s);
      signs.set(id, s);
    }
    map.onRender = placeSigns;
    const first = scene;
    scene = 'ride';
    const opening = show.viewOf('jfk', 'midtown');
    Object.assign(map.view, opening, offset(), still ? {} : { distance: opening.distance * 1.25, pitch: small.matches ? 50 : 19, heading: opening.heading - 7 });
    map.render();
    document.body.classList.add('map-ready');
    if (first === 'ride') update(); else enter(first);
    small.addEventListener('change', () => { const s = scene; scene = null; enter(s); });
    let width = innerWidth;
    addEventListener('resize', () => { if (innerWidth !== width) { width = innerWidth; map.draw(); if (show.abroad() && scene === 'ride') update(); } });
  });
}

/* ---------- Booking page: the same map as a ticket ---------- */
function ticket(canvas, form) {
  const box = $('.nc-ticket-map .signs');
  const milesText = $('.nc-ticket-miles'), note = $('.route-note', form);
  const { pickup, dropoff } = form.elements;
  let map = null, show = null, ends = [], last = null;
  const names = [document.createElement('span'), document.createElement('span')].map((s) => { s.className = 'sign on off'; s.append(document.createElement('span')); box.append(s); return s; });
  const place = () => names.forEach((s, i) => {
    const end = ends[i], road = show?.road() ?? [];
    if (!end) { s.classList.add('off'); return; }
    s.firstChild.textContent = end[1];
    s.firstChild.dataset.end = end[2] ?? '';
    const p = map.project(end[0], 0);
    const x = Math.min(Math.max(p.x - s.offsetWidth / 2, 6), canvas.clientWidth - s.offsetWidth - 6), w = s.offsetWidth;
    pin(s, x, p.x, w);
    // On the map of the USA a sign hangs under its place when it would cover the road above.
    const covers = (top) => road.filter((r) => r.x > x - 4 && r.x < x + w + 4 && r.y > top + 4 && r.y < top + 40).length;
    const under = p.y + 64 < canvas.clientHeight && covers(p.y - 66) > covers(p.y + 20), y = under ? p.y + 20 : p.y - 66;
    s.classList.toggle('under', under);
    s.classList.toggle('off', !p.visible);
    s.style.transform = `translate(${Math.round(x)}px, ${Math.round(Math.max(y, 4))}px)`;
  });
  const free = () => { const side = Math.min(92, canvas.clientWidth * .22); return { left: 45, right: canvas.clientWidth - 45, top: 30, bottom: canvas.clientHeight - 14, flat: { left: side, right: canvas.clientWidth - side } }; };
  const signsOf = (from, to) => [[from, 'From '], [to, 'To ']].filter(([id]) => id).map(([id, end]) => [map.data.places[id], nameOf(id), end]);
  async function update() {
    if (!map) return;
    const hourly = form.elements.trip.value === 'hourly';
    const state = [pickup.value, dropoff.value, hourly].join('|');
    if (state === last) return;
    last = state;
    asked++;
    const from = spot(map, pickup), to = hourly ? undefined : spot(map, dropoff), key = routeKey(map, from, to);
    const say = (miles, minutes) => { milesText.hidden = !miles; if (!miles) return null; $('span', milesText).textContent = minutes ? `About ${time(minutes)} without traffic` : 'Approximate, by road'; return countMiles($('strong', milesText), miles); };
    if (key) {
      ends = signsOf(from, to);
      const count = say(map.data.routes[key].miles);
      note.textContent = 'Approximate road miles on our saved route. Traffic can change it.';
      show.go(from, to, free(), key, place);
      show.trip(key, !key.startsWith(from), count);
      return;
    }
    ends = signsOf(from, to);
    say(0);
    const both = from && to && from !== to, one = from ?? to;
    const typed = pickup.value.trim() && (hourly || dropoff.value.trim());
    note.textContent = !typed || (from && from === to) || (hourly && from) ? '' : both ? 'Finding the road' : ASK;
    show.route(null);
    if (one) show.go(both ? from : one, both ? to : null, free(), null, place);
    else show.fly({ ...VIEWS.contact, pitch: 24, distance: 16000 }, 1.8);
    if (!both) return;
    const turn = asked + 1, live = await liveRoute(map, pickup.value, dropoff.value);
    if (turn !== asked) return;
    if (!live) { note.textContent = outside(map, from, to) ? FAR : LOST; return; }
    const count = say(live.miles, live.minutes);
    note.textContent = 'Approximate road miles. Traffic can change the route.';
    show.go(from, to, free(), live.id, place);
    show.trip(live.id, false, count);
  }
  let width = innerWidth;
  addEventListener('resize', () => { if (innerWidth !== width) { width = innerWidth; if (show?.abroad()) { last = null; update(); } } });
  form.addEventListener('change', () => update());
  form.addEventListener('input', (e) => { if (['pickup', 'dropoff'].includes(e.target.name) && idOf(e.target.value)) update(); });
  const begin = async () => {
    map = await createMap(canvas);
    canvas = $('.nc-ticket-map canvas');
    show = stage(map, { offset: () => ({ shiftX: 0, shiftY: .2 }) });
    map.onRender = place;
    Object.assign(map.view, VIEWS.contact, { pitch: 24, distance: 16000 }, { shiftX: 0, shiftY: .06 });
    map.render();
    document.body.classList.add('map-ready');
    update();
  };
  start(begin);
}

const quiet = (error) => console.warn('The map is unavailable. Booking still works.', error);
addEventListener('unhandledrejection', (e) => { if (/map\/|WebGL|\.json|\.bin/.test(String(e.reason?.message))) { e.preventDefault(); quiet(e.reason); } });
const planner = $('form.planner'), form = $('form.nc-form[data-type=booking]');
if (planner && $('.map canvas')) home($('.map canvas'), planner);
else if (form && $('.nc-ticket-map canvas')) ticket($('.nc-ticket-map canvas'), form);
