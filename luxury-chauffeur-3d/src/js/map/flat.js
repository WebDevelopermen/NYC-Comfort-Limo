// Flat fallback map for browsers without WebGL. Same data and the same small interface as city.js.
export async function createFlatMap(canvas, { base, version = '' }) {
  const [land, data] = await Promise.all(['land.json', 'routes.json'].map((f) => fetch(`${base}${f}?v=${version}`).then((r) => r.json())));
  const ctx = canvas.getContext('2d');
  const view = { x: 0, y: 0, heading: 0, pitch: 90, distance: 5000, shiftX: 0, shiftY: 0 };
  const routes = new Map();
  let car = null, width, height, queued = false, listener = () => {};
  const scale = () => height / (Math.max(view.distance, 9000) * 1.1);
  const at = ([x, y]) => [width * (.5 + view.shiftX) + (x - view.x) * scale(), height * (.5 + view.shiftY) - (y - view.y) * scale()];
  const trace = (points) => { ctx.beginPath(); points.forEach((p, i) => { const [x, y] = at(p); i ? ctx.lineTo(x, y) : ctx.moveTo(x, y); }); };
  const pairs = (path) => Array.from({ length: path.length / 2 }, (_, i) => [path[i * 2], path[i * 2 + 1]]);
  function render() {
    queued = false;
    ctx.fillStyle = '#2c4c80'; ctx.fillRect(0, 0, width, height);
    ctx.fillStyle = '#1b3159';
    land.forEach((a) => a.rings.forEach((ring) => { trace(pairs(ring)); ctx.fill(); }));
    ctx.lineJoin = ctx.lineCap = 'round';
    routes.forEach((o, id) => {
      let points = pairs(data.routes[id].path);
      if (o.reverse) points.reverse();
      points = points.slice(0, Math.max(2, Math.round(points.length * o.progress)));
      ctx.globalAlpha = o.alpha; ctx.strokeStyle = '#ffb000'; ctx.lineWidth = o.px; trace(points); ctx.stroke(); ctx.globalAlpha = 1;
    });
    if (car) { const [x, y] = at(car); ctx.fillStyle = '#fff'; ctx.beginPath(); ctx.arc(x, y, 7, 0, 7); ctx.fill(); }
    listener();
  }
  const draw = () => { if (!queued) { queued = true; requestAnimationFrame(render); } };
  const resize = () => { const r = Math.min(devicePixelRatio || 1, 2); width = canvas.clientWidth; height = canvas.clientHeight; canvas.width = width * r; canvas.height = height * r; ctx.setTransform(r, 0, 0, r, 0, 0); draw(); };
  resize();
  new ResizeObserver(resize).observe(canvas);
  return {
    view, draw, render, data, buildings: 0,
    set onRender(fn) { listener = fn; },
    showRoute(id, o = {}) { routes.set(id, { progress: 1, alpha: 1, px: 5, ...o }); draw(); },
    addRoute(id, route) { data.routes[id] = route; },
    see(other, points) { const now = { ...view }; Object.assign(view, other); const seen = points.map((p) => this.project(p)); Object.assign(view, now); return seen; },
    builtUp: () => 0,
    cost: () => 0,
    lighter() {},
    dispose() {},
    hideRoutes() { routes.clear(); car = null; draw(); },
    moveCar(id, t) { const p = pairs(data.routes[id].path); car = p[Math.round(t * (p.length - 1))]; draw(); },
    project(p) { const [x, y] = at(p); return { x, y, visible: x > 0 && y > 0 && x < width && y < height }; },
  };
}
