// Real-time map of New York built from open data: real building footprints and heights, real coastlines, real roads.
// World units are 100 m. X is east, -Z is north, Y is up. Renders only when something changes.
import * as THREE from 'three';

const U = 0.01;
const rad = THREE.MathUtils.degToRad;
const COLORS = { fog: 0x5a7ab0, skyTop: 0x142a54, horizon: 0x97686f, water: 0x2c4c80, land: 0x1b3159, wallDark: 0x142647, wallLit: 0x5377b0, roof: 0x31507f };

const ATMOSPHERE = `
  uniform vec3 uFogColor; uniform vec2 uFog;
  vec3 haze(vec3 color, float d) { float f = smoothstep(uFog.x, uFog.y, d); return mix(color, uFogColor, f * 0.92); }`;

/** Sorts the buildings into squares, so squares that are out of sight are never drawn. */
function squares(raw, size) {
  const found = new Map();
  for (let i = 0; i < raw.length; i += 2 + raw[i] * 2) {
    const key = `${Math.floor(raw[i + 2] / size)},${Math.floor(raw[i + 3] / size)}`;
    if (!found.has(key)) found.set(key, []);
    found.get(key).push(i);
  }
  return [...found.values()];
}

/** One shape from the buildings that begin at these positions. */
function parseBuildings(raw, starts, minHeight) {
  const positions = [], walls = [], index = [];
  const push = (x, y, z, u, v, shade) => { positions.push(x * U, y * U, -z * U); walls.push(u, v, shade); return positions.length / 3 - 1; };
  let count = 0;
  const spots = []; // one corner of each building, in metres
  for (const i of starts) {
    const n = raw[i], height = raw[i + 1];
    const start = i + 2;
    if (height < minHeight || n < 3) continue;
    count++;
    spots.push(raw[start], raw[start + 1]);
    let ring = [];
    for (let k = 0; k < n; k++) ring.push(new THREE.Vector2(raw[start + k * 2], raw[start + k * 2 + 1]));
    if (ring[0].equals(ring[n - 1])) ring.pop();
    if (THREE.ShapeUtils.isClockWise(ring)) ring.reverse();
    const seed = (count * 37) % 997;
    let along = seed;
    for (let k = 0; k < ring.length; k++) {
      const a = ring[k], b = ring[(k + 1) % ring.length];
      const length = a.distanceTo(b);
      if (length < 1) continue;
      // Light comes from the last glow in the west-south-west.
      const nx = (b.y - a.y) / length, ny = -(b.x - a.x) / length;
      const shade = Math.max(0, nx * -0.86 + ny * -0.5) * 0.85 + 0.12;
      const p = push(a.x, 0, a.y, along, 0, shade), q = push(b.x, 0, b.y, along + length, 0, shade);
      const r = push(b.x, height, b.y, along + length, height, shade), s = push(a.x, height, a.y, along, height, shade);
      index.push(p, q, r, p, r, s);
      along += length;
    }
    const base = positions.length / 3;
    ring.forEach((v) => push(v.x, height, v.y, 0, height, -1));
    for (const [a, b, c] of THREE.ShapeUtils.triangulateShape(ring, [])) index.push(base + a, base + b, base + c);
  }
  const geometry = new THREE.BufferGeometry();
  geometry.setAttribute('position', new THREE.Float32BufferAttribute(positions, 3));
  geometry.setAttribute('wall', new THREE.Float32BufferAttribute(walls, 3));
  geometry.setIndex(index);
  geometry.computeBoundingSphere();
  return { geometry, count, spots };
}

// A flat ribbon that keeps the same width on screen at any distance.
function ribbon(path) {
  const points = [];
  for (let i = 0; i < path.length; i += 2) points.push(new THREE.Vector2(path[i] * U, -path[i + 1] * U));
  const lengths = [0];
  for (let i = 1; i < points.length; i++) lengths.push(lengths[i - 1] + points[i].distanceTo(points[i - 1]));
  const total = lengths.at(-1);
  const position = [], tangent2 = [], along = [], index = [];
  points.forEach((p, i) => {
    const before = points[Math.max(0, i - 1)], after = points[Math.min(points.length - 1, i + 1)];
    const d = after.clone().sub(before).normalize();
    for (const side of [-1, 1]) { position.push(p.x, 0.12, p.y); tangent2.push(d.x, d.y, side); along.push(lengths[i] / total); }
    if (i) { const k = i * 2; index.push(k - 2, k - 1, k, k, k - 1, k + 1); }
  });
  const geometry = new THREE.BufferGeometry();
  geometry.setAttribute('position', new THREE.Float32BufferAttribute(position, 3));
  geometry.setAttribute('tangent2', new THREE.Float32BufferAttribute(tangent2, 3));
  geometry.setAttribute('along', new THREE.Float32BufferAttribute(along, 1));
  geometry.setIndex(index);
  return { geometry, points, lengths, total };
}

const load = async (url) => { const r = await fetch(url); if (!r.ok) throw new Error(url + ' ' + r.status); return r; };

export async function createCity(canvas, { base, version = '', software = false, lowPower = false }) {
  const [land, buildings, data] = await Promise.all([
    load(`${base}land.json?v=${version}`).then((r) => r.json()),
    load(`${base}buildings.bin?v=${version}`).then((r) => r.arrayBuffer()),
    load(`${base}routes.json?v=${version}`).then((r) => r.json()),
  ]);

  const renderer = new THREE.WebGLRenderer({ canvas, antialias: !software, powerPreference: 'high-performance' });
  let pixelRatio = software ? 0.75 : Math.min(devicePixelRatio, lowPower ? 1.5 : 1.75);
  renderer.outputColorSpace = THREE.LinearSRGBColorSpace; // colours below are used exactly as written
  const color = (hex) => new THREE.Color().setHex(hex, THREE.LinearSRGBColorSpace);
  const scene = new THREE.Scene();
  const camera = new THREE.PerspectiveCamera(34, 1, 1, 4000);
  const shared = { uFogColor: { value: color(COLORS.fog) }, uFog: { value: new THREE.Vector2(100, 500) } };

  const sky = new THREE.Mesh(new THREE.SphereGeometry(3000, 24, 16), new THREE.ShaderMaterial({
    side: THREE.BackSide, depthWrite: false,
    uniforms: { top: { value: color(COLORS.skyTop) }, horizon: { value: color(COLORS.horizon) }, fog: shared.uFogColor },
    vertexShader: 'varying vec3 vDir; void main() { vDir = position; gl_Position = projectionMatrix * vec4(mat3(viewMatrix) * position, 1.0); }',
    fragmentShader: `varying vec3 vDir; uniform vec3 top, horizon, fog; void main() { float e = normalize(vDir).y;
      vec3 c = mix(fog, horizon, smoothstep(0.0, 0.035, e)); c = mix(c, fog, smoothstep(0.03, 0.13, e)); c = mix(c, top, smoothstep(0.08, 0.5, e)); gl_FragColor = vec4(c, 1.0); }`,
  }));
  sky.frustumCulled = false; sky.renderOrder = -10;
  scene.add(sky);

  const flat = (hex, grazing) => new THREE.ShaderMaterial({
    uniforms: { ...shared, base: { value: color(hex) }, grazing: { value: grazing } },
    vertexShader: 'varying vec3 vWorld; void main() { vWorld = (modelMatrix * vec4(position, 1.0)).xyz; gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0); }',
    fragmentShader: `varying vec3 vWorld; uniform vec3 base; uniform float grazing; ${ATMOSPHERE}
      void main() { vec3 v = cameraPosition - vWorld; float d = length(v); float g = pow(1.0 - v.y / d, 4.0) * grazing; gl_FragColor = vec4(haze(mix(base, uFogColor * 1.05, g), d), 1.0); }`,
  });
  const water = new THREE.Mesh(new THREE.PlaneGeometry(6000, 6000), flat(COLORS.water, 0.75));
  water.rotation.x = -Math.PI / 2; water.position.y = -0.06;
  scene.add(water);

  const landMaterial = flat(COLORS.land, 0.12);
  for (const area of land) for (const ring of area.rings) {
    const shape = new THREE.Shape(Array.from({ length: ring.length / 2 }, (_, i) => new THREE.Vector2(ring[i * 2] * U, ring[i * 2 + 1] * U)));
    const mesh = new THREE.Mesh(new THREE.ShapeGeometry(shape), landMaterial);
    mesh.rotation.x = -Math.PI / 2;
    scene.add(mesh);
  }

  const walls = new THREE.ShaderMaterial({
    uniforms: { ...shared, dark: { value: color(COLORS.wallDark) }, lit: { value: color(COLORS.wallLit) }, roof: { value: color(COLORS.roof) } },
    vertexShader: 'attribute vec3 wall; varying vec3 vWall; varying vec3 vWorld; void main() { vWall = wall; vWorld = position; gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0); }',
    fragmentShader: `varying vec3 vWall; varying vec3 vWorld; uniform vec3 dark, lit, roof; ${ATMOSPHERE}
      float hash(vec2 p) { return fract(sin(dot(p, vec2(41.3, 289.1))) * 43758.5453); }
      void main() {
        float d = distance(cameraPosition, vWorld);
        vec3 c;
        if (vWall.z < 0.0) c = roof * (0.82 + min(vWall.y, 300.0) / 700.0);
        else {
          c = mix(dark, lit, vWall.z) * (0.62 + 0.5 * smoothstep(0.0, 160.0, vWall.y));
          vec2 size = vec2(7.0, 9.0), g = vWall.xy / size, cell = floor(g), f = fract(g);
          float px = max(fwidth(g.x), fwidth(g.y));
          float on = step(0.74, hash(cell)) * step(0.5, vWall.y / 9.0);
          float window = step(0.18, f.x) * step(f.x, 0.82) * step(0.25, f.y) * step(f.y, 0.75);
          float k = mix(on * window, 0.085, smoothstep(0.35, 1.1, px));
          c = mix(c, mix(vec3(1.0, 0.78, 0.43), vec3(0.93, 0.95, 1.0), step(0.8, hash(cell + 7.0))), k * 0.9);
        }
        gl_FragColor = vec4(haze(c, d), 1.0);
      }`,
  });
  const spots = [], outer = [];
  let count = 0;
  function addSquare(raw, starts, minHeight) {
    const part = parseBuildings(raw, starts, minHeight), mesh = new THREE.Mesh(part.geometry, walls);
    count += part.count;
    for (const at of part.spots) spots.push(at);
    scene.add(mesh);
    return mesh;
  }
  const inner = new Int16Array(buildings);
  for (const starts of squares(inner, 2500)) addSquare(inner, starts, software ? 34 : 0);

  // The outer parts of the city come later, a slice at a time, so they never hold up the page.
  let closed = false;
  const rest = (run) => ('requestIdleCallback' in window ? requestIdleCallback(run, { timeout: 1200 }) : setTimeout(run, 120));
  async function addOuterCity() {
    const more = await load(`${base}buildings-outer.bin?v=${version}`).then((r) => r.arrayBuffer());
    const raw = new Int16Array(more), waiting = squares(raw, 4000);
    const next = () => rest(() => {
      if (closed) return;
      // Several squares in one go, but never long enough to be felt
      for (const until = performance.now() + 10; waiting.length && performance.now() < until;) outer.push(addSquare(raw, waiting.pop(), 0));
      if (waiting.length) next(); else draw();
    });
    next();
  }
  if (!software) setTimeout(() => addOuterCity().catch(() => {}), 900);

  // Routes share one material; `progress` draws the line, `alpha` dims the ones that are not selected.
  const resolution = { value: 900 };
  const lines = new Map();
  function line(id) {
    if (lines.has(id)) return lines.get(id);
    const r = ribbon(data.routes[id].path);
    const uniforms = { progress: { value: 0 }, alpha: { value: 0 }, from: { value: 0 }, px: { value: 5 }, resolution, tint: { value: color(0xffb000) } };
    const mesh = new THREE.Mesh(r.geometry, new THREE.ShaderMaterial({
      uniforms, transparent: true, depthTest: false, depthWrite: false, side: THREE.DoubleSide,
      vertexShader: `attribute vec3 tangent2; attribute float along; varying float vAlong; uniform float px, resolution;
        void main() { vAlong = along; mat4 vp = projectionMatrix * viewMatrix;
          vec4 a = vp * vec4(position, 1.0), b = vp * vec4(position.x + tangent2.x * 0.2, position.y, position.z + tangent2.y * 0.2, 1.0);
          vec2 stretch = vec2(projectionMatrix[1][1] / projectionMatrix[0][0], 1.0);
          vec2 d = normalize((b.xy / b.w - a.xy / a.w) * stretch + vec2(1e-6, 0.0));
          a.xy += vec2(-d.y, d.x) / stretch * tangent2.z * px / resolution * a.w; gl_Position = a; }`,
      fragmentShader: 'varying float vAlong; uniform float progress, from, alpha; uniform vec3 tint; void main() { if (vAlong > max(progress, from) || vAlong < min(progress, from)) discard; gl_FragColor = vec4(tint, alpha); }',
    }));
    mesh.frustumCulled = false; mesh.renderOrder = 5; mesh.visible = false;
    scene.add(mesh);
    const entry = { ...r, mesh, uniforms };
    lines.set(id, entry);
    return entry;
  }

  // The car is a point of light on the route, not a model.
  const glow = document.createElement('canvas'); glow.width = glow.height = 128;
  const g = glow.getContext('2d'), gradient = g.createRadialGradient(64, 64, 0, 64, 64, 64);
  gradient.addColorStop(0, '#fff'); gradient.addColorStop(.16, '#fff'); gradient.addColorStop(.2, 'rgba(255,205,95,.75)'); gradient.addColorStop(1, 'rgba(255,176,0,0)');
  g.fillStyle = gradient; g.fillRect(0, 0, 128, 128);
  const car = new THREE.Sprite(new THREE.SpriteMaterial({ map: new THREE.CanvasTexture(glow), transparent: true, depthTest: false, depthWrite: false, sizeAttenuation: false }));
  car.scale.setScalar(0.05); car.renderOrder = 6; car.visible = false;
  scene.add(car);

  // x and y are metres from Times Square. heading is the compass direction the camera looks in.
  const view = { x: 0, y: 0, heading: 60, pitch: 25, distance: 5000, shiftX: 0, shiftY: 0 };
  let width = 1, height = 1, queued = false, listener = () => {}, slow = 0;
  const target = new THREE.Vector3(), v = new THREE.Vector3();

  /** Points the camera the way `view` says. */
  function aim() {
    const h = rad(view.heading), p = rad(view.pitch);
    const portrait = camera.aspect < 0.8 ? 1.35 : 1;
    const d = view.distance * U * portrait;
    target.set(view.x * U, 0, -view.y * U);
    camera.position.set(target.x - Math.sin(h) * Math.cos(p) * d, Math.sin(p) * d, target.z + Math.cos(h) * Math.cos(p) * d);
    camera.near = Math.max(0.5, d * 0.02); camera.far = 8000;
    camera.lookAt(target);
    camera.setViewOffset(width, height, -view.shiftX * width, -view.shiftY * height, width, height);
    camera.updateProjectionMatrix();
    camera.updateMatrixWorld();
    return d;
  }
  function render() {
    queued = false;
    const began = performance.now();
    const d = aim();
    shared.uFog.value.set(d * 1.1, d * 1.1 + 330 + d * 2.2);
    resolution.value = height;
    // Low houses further away than this are smaller than a dot.
    for (const mesh of outer) { const { center, radius } = mesh.geometry.boundingSphere; mesh.visible = camera.position.distanceTo(center) - radius < 110; }
    renderer.render(scene, camera);
    listener();
    slow = performance.now() - began > 40 ? slow + 1 : Math.max(0, slow - 1);
    if (slow > 12 && pixelRatio > 0.55) { pixelRatio *= 0.8; slow = 0; resize(); }
  }
  const draw = () => { if (!queued) { queued = true; requestAnimationFrame(render); } };
  function resize() {
    width = canvas.clientWidth; height = canvas.clientHeight;
    if (!width || !height) return;
    renderer.setPixelRatio(pixelRatio); renderer.setSize(width, height, false);
    camera.aspect = width / height;
    draw();
  }
  resize();
  const sizes = new ResizeObserver(resize);
  sizes.observe(canvas);

  /** How long one picture takes on this computer, in milliseconds. Reading a pixel waits until it is really drawn. */
  let cost = -1;
  function measure() {
    if (cost >= 0) return cost;
    const gl = renderer.getContext(), pixel = new Uint8Array(4);
    const finish = () => gl.readPixels(0, 0, 1, 1, gl.RGBA, gl.UNSIGNED_BYTE, pixel);
    render(); finish(); // the first picture also prepares the graphics card
    const began = performance.now();
    render(); finish();
    cost = performance.now() - began;
    if (cost >= 28) lighter();
    return cost;
  }
  /** Fewer dots for a slow computer. */
  function lighter() { const less = cost > 110 ? .75 : 1; if (pixelRatio > less) { pixelRatio = less; resize(); } }

  return {
    view, draw, data, cost: measure, lighter, get buildings() { return count; }, renderer,
    render,
    set onRender(fn) { listener = fn; },
    showRoute(id, { progress = 1, alpha = 1, px = 5, reverse = false } = {}) {
      const l = line(id);
      l.mesh.visible = alpha > 0 && progress > 0;
      l.uniforms.from.value = reverse ? 1 : 0;
      l.uniforms.progress.value = reverse ? 1 - progress : progress;
      l.uniforms.alpha.value = alpha; l.uniforms.px.value = px;
      draw();
    },
    hideRoutes() {
      let seen = car.visible;
      lines.forEach((l) => { seen ||= l.mesh.visible; l.mesh.visible = false; });
      car.visible = false;
      if (seen) draw(); // a picture costs time, so none without a change
    },
    moveCar(id, t) {
      const l = line(id), at = Math.min(Math.max(t, 0), 1) * l.total;
      let i = l.lengths.findIndex((s) => s >= at); if (i < 1) i = 1;
      const k = (at - l.lengths[i - 1]) / (l.lengths[i] - l.lengths[i - 1] || 1);
      car.position.set(THREE.MathUtils.lerp(l.points[i - 1].x, l.points[i].x, k), 0.15, THREE.MathUtils.lerp(l.points[i - 1].y, l.points[i].y, k));
      car.visible = true;
      draw();
    },
    project([x, y], metres = 0) {
      v.set(x * U, metres * U, -y * U).project(camera);
      return { x: (v.x * .5 + .5) * width, y: (-v.y * .5 + .5) * height, front: v.z < 1, visible: v.z < 1 && Math.abs(v.x) < 1.05 && Math.abs(v.y) < 1.05 };
    },
    /** How many buildings stand within 1.6 km. */
    builtUp(x, y) { let n = 0; for (let i = 0; i < spots.length; i += 2) if (Math.abs(spots[i] - x) < 1600 && Math.abs(spots[i + 1] - y) < 1600) n++; return n; },
    /** Where places would be on the screen from another view. */
    see(other, points) {
      const now = { ...view };
      Object.assign(view, other); aim();
      const seen = points.map((p) => this.project(p));
      Object.assign(view, now); aim();
      return seen;
    },
    addRoute(id, route) { data.routes[id] = route; },
    dispose() { closed = true; sizes.disconnect(); scene.traverse((n) => { n.geometry?.dispose(); n.material?.map?.dispose(); n.material?.dispose?.(); }); renderer.dispose(); },
  };
}
