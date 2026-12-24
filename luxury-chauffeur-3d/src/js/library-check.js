// Local-only check that Three.js, GSAP and Lenis run inside WordPress.
// Open /?library-check=1; results are printed on the page and in window.lc3dCheck.
import * as THREE from 'three';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';
import { gsap } from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';
import Lenis from 'lenis';

const results = {};

async function check(name, test) {
  try {
    results[name] = { ok: true, detail: await test() };
  } catch (error) {
    results[name] = { ok: false, detail: String(error) };
  }
}

function assert(condition, message) {
  if (!condition) throw new Error(message);
}

await check('three', () => {
  const size = 64;
  const renderer = new THREE.WebGLRenderer();
  const target = new THREE.WebGLRenderTarget(size, size);
  const scene = new THREE.Scene();
  const camera = new THREE.PerspectiveCamera(50, 1, 0.1, 10);
  camera.position.z = 2;
  const geometry = new THREE.BoxGeometry();
  const material = new THREE.MeshBasicMaterial({ color: 0xff0000 });
  scene.add(new THREE.Mesh(geometry, material));

  renderer.setRenderTarget(target);
  renderer.render(scene, camera);
  const pixel = new Uint8Array(4);
  renderer.readRenderTargetPixels(target, size / 2, size / 2, 1, 1, pixel);

  geometry.dispose();
  material.dispose();
  target.dispose();
  renderer.dispose();
  assert(pixel[0] > 200 && pixel[1] < 50, `Unexpected pixel ${pixel}`);
  return `r${THREE.REVISION}, WebGL rendered a cube`;
});

await check('gltfLoader', async () => {
  const json = JSON.stringify({ asset: { version: '2.0' }, scene: 0, scenes: [{ nodes: [0] }], nodes: [{ name: 'probe' }] });
  const gltf = await new GLTFLoader().parseAsync(json, '');
  assert(gltf.scene.getObjectByName('probe'), 'Node missing from parsed model');
  return 'parsed a minimal glTF';
});

await check('gsap', async () => {
  const state = { x: 0 };
  await gsap.to(state, { x: 100, duration: 0.2 });
  assert(state.x === 100, `Tween ended at ${state.x}`);
  return `${gsap.version}, tween completed`;
});

const spacer = document.createElement('div');
spacer.style.height = '3000px';
document.body.append(spacer);

await check('scrollTriggerAndLenis', async () => {
  gsap.registerPlugin(ScrollTrigger);
  const lenis = new Lenis();
  const tick = (time) => lenis.raf(time * 1000);
  lenis.on('scroll', ScrollTrigger.update);
  gsap.ticker.add(tick);
  let progress = 0;
  const trigger = ScrollTrigger.create({
    trigger: spacer,
    start: 'top bottom',
    end: 'bottom bottom',
    onUpdate: (self) => { progress = self.progress; },
  });

  await new Promise((resolve, reject) => {
    const timer = setTimeout(() => reject(new Error('Lenis scroll timed out')), 5000);
    lenis.scrollTo(1000, { duration: 0.4, onComplete: () => { clearTimeout(timer); resolve(); } });
  });
  const y = Math.round(window.scrollY);
  ScrollTrigger.update();

  trigger.kill();
  gsap.ticker.remove(tick);
  lenis.destroy();
  assert(y >= 990 && progress > 0, `scrollY ${y}, progress ${progress}`);
  return `Lenis scrolled to ${y}px, ScrollTrigger progress ${progress.toFixed(2)}`;
});

spacer.remove();
window.scrollTo(0, 0);
window.lc3dCheck = { mode: import.meta.env.DEV ? 'vite dev server' : 'production build', results };

const output = document.createElement('pre');
output.id = 'lc3d-library-check';
output.textContent = JSON.stringify(window.lc3dCheck, null, 2);
document.body.prepend(output);
