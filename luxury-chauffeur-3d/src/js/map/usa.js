// A light map of the USA for trips outside the New York area, where the 3D city has no data.
// Coordinates come in like everywhere else: metres east and north of Times Square, on a flat grid of degrees.
const KX = 111320 * Math.cos((40.758 * Math.PI) / 180), KY = 110950;
const earth = ([x, y]) => [x / KX - 73.9855, y / KY + 40.758];
const up = (lat) => (Math.log(Math.tan(Math.PI / 4 + (Math.max(-84, Math.min(84, lat)) * Math.PI) / 360)) * 180) / Math.PI;

export async function createCountry(picture, { base, version = '' }) {
  const response = await fetch(`${base}usa.json?v=${version}`);
  if (!response.ok) throw new Error('usa.json');
  const data = await response.json();
  // Outlines are in hundredths of a degree. Heights are bent once (Mercator), and each shape gets its frame.
  const shape = (flat) => {
    const p = new Float32Array(flat.length), box = [Infinity, Infinity, -Infinity, -Infinity];
    for (let i = 0; i < flat.length; i += 2) {
      p[i] = flat[i] / 100; p[i + 1] = up(flat[i + 1] / 100);
      box[0] = Math.min(box[0], p[i]); box[2] = Math.max(box[2], p[i]); box[1] = Math.min(box[1], p[i + 1]); box[3] = Math.max(box[3], p[i + 1]);
    }
    return { p, box };
  };
  const land = data.land.map(shape), lakes = data.lakes.map(shape), borders = data.borders.map(shape);
  const canvas = document.createElement('canvas');
  canvas.className = 'map-world';
  canvas.hidden = true;
  canvas.setAttribute('aria-hidden', 'true');
  picture.after(canvas);
  const g = canvas.getContext('2d');
  let road = []; // the road as dots on the screen, close together
  let middle = 0, center = 0, scale = 1, cx = 0, cy = 0, width = 1, height = 1; // `scale` is dots for one degree

  const near = (lon) => lon - 360 * Math.round((lon - middle) / 360); // the short way round the world
  const at = (lon, y) => [cx + (lon - middle) * scale, cy - (y - center) * scale];
  function project(p) {
    const [lon, lat] = earth(p), [x, y] = at(near(lon), up(lat));
    return { x, y, visible: x > -20 && x < width + 20 && y > -20 && y < height + 20 };
  }
  function trace({ p, box }, close) {
    for (const turn of [-360, 0, 360]) {
      const [l, t] = at(box[0] + turn, box[3]), [r, b] = at(box[2] + turn, box[1]);
      if (r < 0 || l > width || b < 0 || t > height) continue;
      for (let i = 0; i < p.length; i += 2) { const [x, y] = at(p[i] + turn, p[i + 1]); if (i) g.lineTo(x, y); else g.moveTo(x, y); }
      if (close) g.closePath();
    }
  }
  /** Shows these points, with everything important inside `box`. `ends` are the places with a sign. */
  function show(points, ends, box) {
    canvas.hidden = false;
    if (box.right - box.left > 600) box = { ...box, left: box.left + 85, right: box.right - 60 }; // room for the signs beside the form
    width = canvas.clientWidth; height = canvas.clientHeight;
    const dots = Math.min(devicePixelRatio || 1, 2);
    canvas.width = width * dots; canvas.height = height * dots;
    g.setTransform(dots, 0, 0, dots, 0, 0);
    const room = Math.min(60, (box.bottom - box.top) * .4); // above the places, for their signs
    middle = earth(ends[0])[0];
    if (ends[1]) middle = (middle + near(earth(ends[1])[0])) / 2;
    const all = points.map((p) => { const [lon, lat] = earth(p); return [near(lon), up(lat)]; });
    const xs = all.map((p) => p[0]), ys = all.map((p) => p[1]);
    const [x0, x1, y0, y1] = [Math.min(...xs), Math.max(...xs), Math.min(...ys), Math.max(...ys)];
    scale = Math.min(ends[1] ? 2600 : 130, (box.right - box.left) / Math.max(x1 - x0, 1e-6), Math.max(30, box.bottom - box.top - room) / Math.max(y1 - y0, 1e-6));
    middle = (x0 + x1) / 2; center = (y0 + y1) / 2;
    cx = (box.left + box.right) / 2; cy = (box.top + room + box.bottom) / 2;
    const spare = box.bottom - box.top - room - (y1 - y0) * scale;
    if (spare > 0) cy -= Math.max(0, Math.min(56, spare) - spare / 2); // room for a sign under a place

    const sea = g.createLinearGradient(0, 0, 0, height);
    sea.addColorStop(0, '#35578f'); sea.addColorStop(1, '#2c4c80');
    g.fillStyle = sea; g.fillRect(0, 0, width, height);
    g.lineJoin = g.lineCap = 'round';
    g.beginPath(); land.forEach((s) => trace(s, true)); g.fillStyle = '#1b3159'; g.fill(); g.strokeStyle = 'rgba(125, 155, 203, .55)'; g.lineWidth = 1; g.stroke();
    g.beginPath(); lakes.forEach((s) => trace(s, true)); g.fillStyle = '#2c4c80'; g.fill();
    g.beginPath(); borders.forEach((s) => trace(s, false)); g.strokeStyle = 'rgba(125, 155, 203, .38)'; g.stroke();

    road = [];
    points.slice(ends.length).map(project).forEach((b, i, all) => {
      const a = all[i - 1] ?? b, n = Math.max(1, Math.min(200, Math.ceil(Math.hypot(b.x - a.x, b.y - a.y) / 6)));
      for (let k = 1; k <= n; k++) road.push({ x: a.x + (b.x - a.x) * k / n, y: a.y + (b.y - a.y) * k / n });
    });
    const crossed = (l, t, r, b) => road.some((p) => p.x > l && p.x < r && p.y > t && p.y < b);

    // Names of cities, the biggest first, where there is room
    const used = ends.map(project).map(({ x, y }) => [x - 95, y - 78, x + 95, y + 40]);
    for (const r of box.clear ?? []) if (r.width) used.push([r.left - 14, r.top - 10, r.right + 14, r.bottom + 10]); // the big number stays readable
    g.font = '500 13px Overpass, sans-serif'; g.textBaseline = 'middle';
    let count = 0;
    for (const [name, lon, lat] of data.cities) {
      if (count > 45) break;
      const [x, y] = at(near(lon), up(lat));
      if (x < 8 || x > width - 40 || y < 80 || y > height - 12) continue;
      const frame = [x - 26, y - 24, x + 9 + name.length * 7.4 + 20, y + 24];
      if (used.some((u) => frame[0] < u[2] && frame[2] > u[0] && frame[1] < u[3] && frame[3] > u[1])) continue;
      if (crossed(x - 5, y - 11, x + 12 + name.length * 7.4, y + 11)) continue;
      used.push(frame); count++;
      g.fillStyle = '#7d9bcb'; g.beginPath(); g.arc(x, y, 2.5, 0, 7); g.fill();
      g.fillStyle = '#c3d2ea'; g.fillText(name, x + 8, y + 1);
    }
  }
  return { canvas, show, project, road: () => road, hide() { canvas.hidden = true; } };
}
