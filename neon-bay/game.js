'use strict';
{
/* ================= helpers ================= */
const $ = s => document.querySelector(s);
const isMobile = matchMedia('(pointer:coarse)').matches || /Android|iPhone|iPad|iPod/i.test(navigator.userAgent);
const PI = Math.PI, TAU = PI * 2;
const clamp = (v, a, b) => v < a ? a : v > b ? b : v;
const lerp = (a, b, t) => a + (b - a) * t;
const wrapA = a => { a = (a + PI) % TAU; if (a < 0) a += TAU; return a - PI; };
const angLerp = (a, b, t) => a + wrapA(b - a) * t;
const damp = (k, dt) => 1 - Math.exp(-k * dt);
const smooth = (a, b, x) => { const t = clamp((x - a) / (b - a), 0, 1); return t * t * (3 - 2 * t); };
let seed = 20261214;
const srand = () => { seed = (seed + 0x6D2B79F5) | 0; let t = Math.imul(seed ^ seed >>> 15, 1 | seed); t = t + Math.imul(t ^ t >>> 7, 61 | t) ^ t; return ((t ^ t >>> 14) >>> 0) / 4294967296; };
const sr = (a, b) => a + srand() * (b - a);
const rnd = (a, b) => a + Math.random() * (b - a);
const pick = a => a[Math.floor(Math.random() * a.length)];
const store = {
  get(k, d) { try { const v = localStorage.getItem('neonbay_' + k); return v === null ? d : JSON.parse(v); } catch (e) { return d; } },
  set(k, v) { try { localStorage.setItem('neonbay_' + k, JSON.stringify(v)); } catch (e) { } }
};
const lin = hex => new THREE.Color(hex).convertSRGBToLinear();

/* ================= world constants ================= */
const N = 8, CELL = 80, ROAD = 16, BLK = CELL - ROAD, HALF = N * CELL / 2, LANE = 3.8;
const roadAt = i => -HALF + i * CELL;
const BEACH0 = HALF + ROAD / 2, SEA = HALF + 92;
const PIER_X = 120, PIER_W = 14, PIER_END = SEA + 150;
const inPier = (x, z) => Math.abs(x - PIER_X) < PIER_W / 2 && z > SEA - 22 && z < PIER_END;
function onRoad(x, z) {
  const lx = ((x + HALF) % CELL + CELL) % CELL, lz = ((z + HALF) % CELL + CELL) % CELL, h = ROAD / 2;
  return lx < h || lx > CELL - h || lz < h || lz > CELL - h;
}
function groundY(x, z) {
  if (inPier(x, z) && z > SEA - 14) return 1.3;
  if (Math.abs(x) < HALF && Math.abs(z) < HALF && !onRoad(x, z)) return 0.3;
  return 0;
}

/* ================= renderer ================= */
const canvas = $('#c');
const renderer = new THREE.WebGLRenderer({ canvas, antialias: !isMobile, powerPreference: 'high-performance' });
renderer.outputEncoding = THREE.sRGBEncoding;
renderer.toneMapping = THREE.ACESFilmicToneMapping;
renderer.toneMappingExposure = 1.05;
renderer.shadowMap.enabled = true;
renderer.shadowMap.type = THREE.PCFSoftShadowMap;
const scene = new THREE.Scene();
const camera = new THREE.PerspectiveCamera(65, innerWidth / innerHeight, 0.3, 1800);
scene.fog = new THREE.Fog(0xffffff, 140, 760);
const maxAniso = Math.min(8, renderer.capabilities.getMaxAnisotropy());

/* ================= canvas textures ================= */
function canvasTex(w, h, draw, srgb = true) {
  const c = document.createElement('canvas'); c.width = w; c.height = h;
  const g = c.getContext('2d'); draw(g, w, h);
  const t = new THREE.CanvasTexture(c);
  t.wrapS = t.wrapT = THREE.RepeatWrapping; t.anisotropy = maxAniso;
  if (srgb) t.encoding = THREE.sRGBEncoding;
  return t;
}
function noise(g, w, h, base, amp, n = 9000, sz = 2) {
  g.fillStyle = base; g.fillRect(0, 0, w, h);
  for (let i = 0; i < n; i++) {
    const v = Math.random() * amp * 2 - amp;
    g.fillStyle = v > 0 ? `rgba(255,255,255,${v})` : `rgba(0,0,0,${-v})`;
    g.fillRect(Math.random() * w, Math.random() * h, sz, sz);
  }
}
const TEX = {};
TEX.asphalt = canvasTex(256, 256, (g, w, h) => { noise(g, w, h, '#2b2c31', .08, 14000, 2); });
TEX.asphalt.repeat.set(70, 70);
TEX.side = canvasTex(256, 256, (g, w, h) => {
  noise(g, w, h, '#b9b6b0', .07, 6000, 2);
  g.strokeStyle = 'rgba(70,70,70,.35)'; g.lineWidth = 3;
  for (let i = 0; i <= 4; i++) { g.beginPath(); g.moveTo(i * 64, 0); g.lineTo(i * 64, h); g.stroke(); g.beginPath(); g.moveTo(0, i * 64); g.lineTo(w, i * 64); g.stroke(); }
});
TEX.grass = canvasTex(256, 256, (g, w, h) => { noise(g, w, h, '#4f8a3a', .12, 16000, 2); });
TEX.sand = canvasTex(256, 256, (g, w, h) => { noise(g, w, h, '#e9d3a6', .06, 16000, 2); });
TEX.sand.repeat.set(500, 12);
TEX.ground = canvasTex(256, 256, (g, w, h) => { noise(g, w, h, '#7d8a4a', .12, 16000, 3); });
TEX.ground.repeat.set(160, 80);
TEX.wood = canvasTex(128, 128, (g, w, h) => { g.fillStyle = '#8a6440'; g.fillRect(0, 0, w, h); for (let i = 0; i < 8; i++) { g.fillStyle = i % 2 ? '#7a5636' : '#93704b'; g.fillRect(0, i * 16, w, 15); } });
TEX.waterN = canvasTex(256, 256, (g, w, h) => {
  const img = g.createImageData(w, h), H = (x, y) => Math.sin(x * .049 + Math.sin(y * .03) * 2) * .5 + Math.sin(y * .074 + x * .02) * .35 + Math.sin((x + y) * .11) * .15;
  for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
    const dx = H(x + 1, y) - H(x - 1, y), dy = H(x, y + 1) - H(x, y - 1);
    const i = (y * w + x) * 4; img.data[i] = 128 + dx * 160; img.data[i + 1] = 128 + dy * 160; img.data[i + 2] = 255; img.data[i + 3] = 255;
  }
  g.putImageData(img, 0, 0);
}, false);
TEX.waterN.repeat.set(90, 45);

// facade styles: each texture tile = 8 x 8 windows (24 x 28 world units)
const STY = [
  { wall: '#1b2636', win: ['#a9cbe6', '#1a3048'], ins: 2, metal: .8, rough: .16 },
  { wall: '#1d3433', win: ['#b8e6dc', '#163b3a'], ins: 2, metal: .75, rough: .18 },
  { wall: '#f3b5c0', win: ['#bfe3f2', '#2a5874'], ins: 14, metal: .05, rough: .82, band: '#fff1e8' },
  { wall: '#f2e2c6', win: ['#bfe3f2', '#2d5468'], ins: 13, metal: .05, rough: .85, band: '#e2b47a' },
  { wall: '#8e9097', win: ['#a8bccd', '#25313d'], ins: 11, metal: .1, rough: .8 },
  { wall: '#bde6dc', win: ['#bfe3f2', '#2a5874'], ins: 14, metal: .05, rough: .82, band: '#ffffff' },
  { wall: '#3a3540', win: ['#d6c7a8', '#2c2730'], ins: 9, metal: .3, rough: .55 },
];
function facade(st) {
  const S = 512, C = 64;
  const lit = [];
  const map = canvasTex(S, S, g => {
    g.fillStyle = st.wall; g.fillRect(0, 0, S, S);
    for (let r = 0; r < 8; r++) for (let c = 0; c < 8; c++) {
      const x = c * C, y = r * C, i = st.ins;
      if (st.band) { g.fillStyle = st.band; g.fillRect(x, y + C - 9, C, 6); }
      const gr = g.createLinearGradient(0, y + i, 0, y + C - i);
      gr.addColorStop(0, st.win[0]); gr.addColorStop(1, st.win[1]);
      g.fillStyle = gr; g.fillRect(x + i, y + i * 1.1, C - i * 2, C - i * 2.4);
      if (st.ins < 4) { g.fillStyle = 'rgba(0,0,0,.35)'; g.fillRect(x, y, C, 2); g.fillRect(x, y, 2, C); }
      else { g.fillStyle = 'rgba(0,0,0,.2)'; g.fillRect(x + i, y + C - i * 1.3 - 3, C - i * 2, 3); }
      lit.push(Math.random() < .38 ? pick(['#ffd9a0', '#ffe9c4', '#fff4dc', '#bfe3ff', '#ffc27a']) : null);
    }
  });
  const emi = canvasTex(S, S, g => {
    g.fillStyle = '#000'; g.fillRect(0, 0, S, S);
    let k = 0;
    for (let r = 0; r < 8; r++) for (let c = 0; c < 8; c++) {
      const col = lit[k++]; if (!col) continue;
      const i = st.ins; g.fillStyle = col; g.fillRect(c * C + i, r * C + i * 1.1, C - i * 2, C - i * 2.4);
    }
  });
  return new THREE.MeshStandardMaterial({ map, emissiveMap: emi, emissive: new THREE.Color(1, 1, 1), emissiveIntensity: 0, metalness: st.metal, roughness: st.rough });
}

/* ================= geometry buffers ================= */
class Buf {
  constructor() { this.p = []; this.n = []; this.u = []; }
  quad(a, b, c, d, n, uw, vh, uo = 0, vo = 0) {
    const v = [a, b, c, d], uv = [[uo, vo], [uo + uw, vo], [uo + uw, vo + vh], [uo, vo + vh]];
    for (const k of [0, 1, 2, 0, 2, 3]) { this.p.push(v[k][0], v[k][1], v[k][2]); this.n.push(n[0], n[1], n[2]); this.u.push(uv[k][0], uv[k][1]); }
  }
  box(x, y0, z, w, h, d, o = {}) {
    const sx = w / 2, sz = d / 2, y1 = y0 + h, us = o.us || 4, vs = o.vs || 4, uo = o.uo || 0, vo = o.vo || 0;
    this.quad([x + sx, y0, z + sz], [x + sx, y0, z - sz], [x + sx, y1, z - sz], [x + sx, y1, z + sz], [1, 0, 0], d / us, h / vs, uo, vo);
    this.quad([x - sx, y0, z - sz], [x - sx, y0, z + sz], [x - sx, y1, z + sz], [x - sx, y1, z - sz], [-1, 0, 0], d / us, h / vs, uo, vo);
    this.quad([x - sx, y0, z + sz], [x + sx, y0, z + sz], [x + sx, y1, z + sz], [x - sx, y1, z + sz], [0, 0, 1], w / us, h / vs, uo, vo);
    this.quad([x + sx, y0, z - sz], [x - sx, y0, z - sz], [x - sx, y1, z - sz], [x + sx, y1, z - sz], [0, 0, -1], w / us, h / vs, uo, vo);
    if (o.top !== false) {
      const tb = o.topBuf || this, t = o.tu || 4;
      tb.quad([x - sx, y1, z + sz], [x + sx, y1, z + sz], [x + sx, y1, z - sz], [x - sx, y1, z - sz], [0, 1, 0], w / t, d / t);
    }
  }
  geo() {
    const g = new THREE.BufferGeometry();
    g.setAttribute('position', new THREE.Float32BufferAttribute(this.p, 3));
    g.setAttribute('normal', new THREE.Float32BufferAttribute(this.n, 3));
    g.setAttribute('uv', new THREE.Float32BufferAttribute(this.u, 2));
    g.computeBoundingSphere();
    return g;
  }
  mesh(mat, cast = true, recv = true) { const m = new THREE.Mesh(this.geo(), mat); m.castShadow = cast; m.receiveShadow = recv; return m; }
}
function mergeGeos(list, colors) {
  const parts = list.map(g => g.index ? g.toNonIndexed() : g);
  let n = 0; parts.forEach(g => n += g.attributes.position.count);
  const P = new Float32Array(n * 3), Nn = new Float32Array(n * 3), U = new Float32Array(n * 2), C = colors ? new Float32Array(n * 3) : null;
  let o = 0;
  parts.forEach((g, i) => {
    const c = g.attributes.position.count;
    P.set(g.attributes.position.array, o * 3); Nn.set(g.attributes.normal.array, o * 3);
    if (g.attributes.uv) U.set(g.attributes.uv.array, o * 2);
    if (C) { const col = colors[i]; for (let k = 0; k < c; k++) { C[(o + k) * 3] = col.r; C[(o + k) * 3 + 1] = col.g; C[(o + k) * 3 + 2] = col.b; } }
    o += c;
  });
  const g = new THREE.BufferGeometry();
  g.setAttribute('position', new THREE.BufferAttribute(P, 3));
  g.setAttribute('normal', new THREE.BufferAttribute(Nn, 3));
  g.setAttribute('uv', new THREE.BufferAttribute(U, 2));
  if (C) g.setAttribute('color', new THREE.BufferAttribute(C, 3));
  g.computeBoundingSphere();
  return g;
}

/* ================= colliders ================= */
const GS = 16, grid = new Map(), boxes = [];
const gkey = (i, j) => (i + 200) * 1000 + (j + 200);
function addCollider(x0, x1, z0, z1, h = 50) {
  const b = { x0, x1, z0, z1, h }; boxes.push(b);
  for (let i = Math.floor(x0 / GS); i <= Math.floor(x1 / GS); i++)
    for (let j = Math.floor(z0 / GS); j <= Math.floor(z1 / GS); j++) {
      const k = gkey(i, j); if (!grid.has(k)) grid.set(k, []); grid.get(k).push(b);
    }
}
const _near = new Set();
function nearBoxes(x0, z0, x1, z1) {
  _near.clear();
  for (let i = Math.floor(x0 / GS); i <= Math.floor(x1 / GS); i++)
    for (let j = Math.floor(z0 / GS); j <= Math.floor(z1 / GS); j++) {
      const l = grid.get(gkey(i, j)); if (l) for (const b of l) _near.add(b);
    }
  return _near;
}
// push circle out of boxes; returns normal of the strongest hit or null
function collideCircle(p, r, y = 0) {
  let hit = null, best = 0;
  for (const b of nearBoxes(p.x - r, p.z - r, p.x + r, p.z + r)) {
    if (y > b.h) continue;
    const cx = clamp(p.x, b.x0, b.x1), cz = clamp(p.z, b.z0, b.z1);
    let dx = p.x - cx, dz = p.z - cz, d2 = dx * dx + dz * dz;
    if (d2 >= r * r) continue;
    let nx, nz, pen;
    if (d2 > 1e-8) { const d = Math.sqrt(d2); nx = dx / d; nz = dz / d; pen = r - d; }
    else {
      const l = p.x - b.x0, rr = b.x1 - p.x, t = p.z - b.z0, bb = b.z1 - p.z, m = Math.min(l, rr, t, bb);
      if (m === l) { nx = -1; nz = 0; pen = l + r; } else if (m === rr) { nx = 1; nz = 0; pen = rr + r; }
      else if (m === t) { nx = 0; nz = -1; pen = t + r; } else { nx = 0; nz = 1; pen = bb + r; }
    }
    p.x += nx * pen; p.z += nz * pen;
    if (pen > best) { best = pen; hit = { x: nx, z: nz }; }
  }
  return hit;
}
// ray from a to b (3D) vs boxes; returns fraction t of first hit
function rayBoxes(a, b) {
  let tmin = 1;
  const dx = b.x - a.x, dy = b.y - a.y, dz = b.z - a.z;
  for (const bx of nearBoxes(Math.min(a.x, b.x), Math.min(a.z, b.z), Math.max(a.x, b.x), Math.max(a.z, b.z))) {
    let t0 = 0, t1 = tmin;
    const slab = (o, d, lo, hi) => {
      if (Math.abs(d) < 1e-9) return o >= lo && o <= hi;
      let u0 = (lo - o) / d, u1 = (hi - o) / d; if (u0 > u1) [u0, u1] = [u1, u0];
      t0 = Math.max(t0, u0); t1 = Math.min(t1, u1); return t0 <= t1;
    };
    if (slab(a.x, dx, bx.x0 - .3, bx.x1 + .3) && slab(a.z, dz, bx.z0 - .3, bx.z1 + .3) && slab(a.y, dy, -10, bx.h + .3)) tmin = Math.min(tmin, t0);
  }
  return tmin;
}

/* ================= materials ================= */
const MAT = {
  asphalt: new THREE.MeshStandardMaterial({ map: TEX.asphalt, roughness: .92, metalness: 0, polygonOffset: true, polygonOffsetFactor: -1, polygonOffsetUnits: -1 }),
  side: new THREE.MeshStandardMaterial({ map: TEX.side, roughness: .9 }),
  grass: new THREE.MeshStandardMaterial({ map: TEX.grass, roughness: 1 }),
  sand: new THREE.MeshStandardMaterial({ map: TEX.sand, roughness: 1 }),
  ground: new THREE.MeshStandardMaterial({ map: TEX.ground, roughness: 1 }),
  roof: new THREE.MeshStandardMaterial({ color: 0x5b5c63, roughness: .9 }),
  dark: new THREE.MeshStandardMaterial({ color: 0x3a3c42, roughness: .7, metalness: .3 }),
  wood: new THREE.MeshStandardMaterial({ map: TEX.wood, roughness: .85 }),
  white: new THREE.MeshStandardMaterial({ color: 0xf4f4f4, roughness: .6 }),
  mark: new THREE.MeshStandardMaterial({ color: 0xf2f0e6, roughness: .7, polygonOffset: true, polygonOffsetFactor: -2, polygonOffsetUnits: -2 }),
  markY: new THREE.MeshStandardMaterial({ color: 0xf3c64b, roughness: .7, polygonOffset: true, polygonOffsetFactor: -2, polygonOffsetUnits: -2 }),
  lamp: new THREE.MeshStandardMaterial({ color: 0x222222, emissive: new THREE.Color(1, .82, .55), emissiveIntensity: 0 }),
  water: new THREE.MeshStandardMaterial({ color: 0x0b5f7a, roughness: .06, metalness: .1, normalMap: TEX.waterN, normalScale: new THREE.Vector2(.55, .55), envMapIntensity: 1.3 }),
  palmT: new THREE.MeshStandardMaterial({ color: 0x8a6a48, roughness: .95 }),
  palmL: new THREE.MeshStandardMaterial({ color: 0x3f8a3c, roughness: .8, side: THREE.DoubleSide }),
  neon: ['#ff3d8b', '#2de2e6', '#b26bff', '#ffb347'].map(c => new THREE.MeshBasicMaterial({ color: new THREE.Color(c).multiplyScalar(1.4) })),
};
const facMats = STY.map(facade);

/* ================= sky / lighting ================= */
const skyUni = {
  top: { value: new THREE.Color() }, hor: { value: new THREE.Color() }, bot: { value: new THREE.Color() },
  sunDir: { value: new THREE.Vector3(0, 1, 0) }, sunCol: { value: new THREE.Color() }, night: { value: 0 }
};
const skyMat = new THREE.ShaderMaterial({
  uniforms: skyUni, side: THREE.BackSide, depthWrite: false, fog: false,
  vertexShader: 'varying vec3 vP;void main(){vP=position;gl_Position=projectionMatrix*modelViewMatrix*vec4(position,1.);}',
  fragmentShader: `uniform vec3 top,hor,bot,sunCol,sunDir;uniform float night;varying vec3 vP;
  float hs(vec3 p){return fract(sin(dot(p,vec3(12.9898,78.233,45.164)))*43758.5453);}
  void main(){vec3 d=normalize(vP);float y=d.y;
  vec3 c=y>0.?mix(hor,top,pow(y,.42)):mix(hor,bot,pow(min(-y*3.,1.),.5));
  float s=max(dot(d,normalize(sunDir)),0.);
  c+=sunCol*(pow(s,1200.)*30.+pow(s,60.)*.5+pow(s,5.)*.18)*smoothstep(-.12,.02,y);
  if(night>0.01&&y>0.){vec3 q=floor(d*260.);float st=step(.9975,hs(q));c+=vec3(st*(.6+hs(q+1.)))*night*smoothstep(0.,.25,y);}
  gl_FragColor=vec4(c,1.);
  #include <tonemapping_fragment>
  #include <encodings_fragment>
  }`
});
const sky = new THREE.Mesh(new THREE.SphereGeometry(450, 32, 16), skyMat);
sky.renderOrder = -1; scene.add(sky);
const envScene = new THREE.Scene();
envScene.add(new THREE.Mesh(new THREE.SphereGeometry(50, 32, 16), skyMat));
const pmrem = new THREE.PMREMGenerator(renderer);
let envRT = null, envSunY = 9;

const hemi = new THREE.HemisphereLight(0xbfd8ff, 0x5a4a3a, .6); scene.add(hemi);
const sun = new THREE.DirectionalLight(0xffffff, 2); scene.add(sun); scene.add(sun.target);
sun.castShadow = true;
sun.shadow.camera.left = sun.shadow.camera.bottom = -90; sun.shadow.camera.right = sun.shadow.camera.top = 90;
sun.shadow.camera.near = 1; sun.shadow.camera.far = 600;
sun.shadow.bias = -0.0006; sun.shadow.normalBias = 0.04;

const SKY_KEYS = [ // elevation, top, horizon, bottom, sun color, sun intensity, hemi intensity
  [-.35, '#03050f', '#0e1430', '#030409', '#8fa6d8', .25, .22],
  [-.08, '#121a44', '#3d2c5c', '#0c0a14', '#8fa6d8', .28, .28],
  [.02, '#2b2f6e', '#ff7a45', '#2a1d28', '#ff8a3c', 1.4, .45],
  [.12, '#3c5fb0', '#ffb37a', '#4a4048', '#ffc58a', 2.1, .6],
  [.35, '#2f7ae0', '#bfe0ff', '#6a7a8a', '#fff1dc', 2.8, .75],
  [1, '#2a6fd6', '#cfe6ff', '#6a7a8a', '#ffffff', 3.0, .8],
];
const SKYC = SKY_KEYS.map(k => [k[0], lin(k[1]), lin(k[2]), lin(k[3]), lin(k[4]), k[5], k[6]]);
let gameHour = +(new URLSearchParams(location.search).get('hour') || 17.6) % 24, night = 0;
const _c = new THREE.Color();
function updateSky(dt, center) {
  gameHour = (gameHour + dt / 25) % 24; // one game hour = 25 s
  const a = (gameHour - 6) / 12 * PI; // 6:00 sunrise, 18:00 sunset
  const sy = Math.sin(a), sx = Math.cos(a);
  const sd = new THREE.Vector3(sx * .85, sy, .45).normalize();
  let i = 0; while (i < SKYC.length - 2 && sy > SKYC[i + 1][0]) i++;
  const A = SKYC[i], B = SKYC[i + 1], t = clamp((sy - A[0]) / (B[0] - A[0]), 0, 1);
  skyUni.top.value.copy(A[1]).lerp(B[1], t);
  skyUni.hor.value.copy(A[2]).lerp(B[2], t);
  skyUni.bot.value.copy(A[3]).lerp(B[3], t);
  night = smooth(.08, -.1, sy);
  skyUni.night.value = night;
  const moon = sy < -.02;
  skyUni.sunDir.value.copy(moon ? sd.clone().negate() : sd);
  skyUni.sunCol.value.copy(A[4]).lerp(B[4], t).multiplyScalar(moon ? .25 : 1);
  scene.fog.color.copy(skyUni.hor.value);
  const lightDir = moon ? sd.clone().negate() : sd;
  sun.color.copy(A[4]).lerp(B[4], t);
  sun.intensity = lerp(A[5], B[5], t) * smooth(-.02, .05, Math.abs(sy) > .02 ? Math.max(lightDir.y, 0) : 0) + .0001;
  hemi.intensity = lerp(A[6], B[6], t);
  hemi.color.copy(skyUni.top.value).lerp(_c.set(0xffffff), .4);
  hemi.groundColor.copy(skyUni.bot.value).lerp(_c.set(0x5a4a3a), .5);
  sun.position.set(center.x + lightDir.x * 250, Math.max(lightDir.y, .15) * 250, center.z + lightDir.z * 250);
  sun.target.position.set(center.x, 0, center.z);
  // lights that come on at night
  const win = .25 + night * 1.35;
  facMats.forEach(m => m.emissiveIntensity = night * win);
  MAT.lamp.emissiveIntensity = night * 3;
  MAT.lights.color.setScalar(.7 + night * 1.6);
  if (Math.abs(sy - envSunY) > .025) { envSunY = sy; if (envRT) envRT.dispose(); envRT = pmrem.fromScene(envScene, 0, .1, 200); scene.environment = envRT.texture; }
}

/* ================= city ================= */
const B = {
  side: new Buf(), grass: new Buf(), roof: new Buf(), dark: new Buf(), white: new Buf(), wood: new Buf(),
  fac: STY.map(() => new Buf()), neon: MAT.neon.map(() => new Buf()), markW: new Buf(), markY: new Buf()
};
const parkSpots = []; // {x,z,h}
const palmSpots = []; // {x,z,s}
const lampSpots = []; // {x,z,r}
const sideSpots = []; // pickup / marker spots on sidewalks
const blocks = [];

function addBuilding(x, z, w, d, h, st, y0 = .3, neon = -1) {
  const fb = B.fac[st];
  fb.box(x, y0, z, w, h, d, { us: 24, vs: 28, uo: Math.floor(srand() * 8) / 8, vo: Math.floor(srand() * 8) / 8, topBuf: B.roof, tu: 6 });
  const y1 = y0 + h;
  // parapet + rooftop units
  B.roof.box(x, y1, z, w + .4, .8, d + .4, { top: false, us: 4, vs: 4 });
  const n = 1 + Math.floor(srand() * 3);
  for (let i = 0; i < n; i++) {
    const bw = sr(2, Math.min(7, w * .3)), bd = sr(2, Math.min(7, d * .3));
    B.dark.box(x + sr(-w / 2 + bw, w / 2 - bw) * .7, y1, z + sr(-d / 2 + bd, d / 2 - bd) * .7, bw, sr(1.2, 3.2), bd, { us: 3, vs: 3 });
  }
  if (h > 70 && srand() < .7) B.dark.box(x, y1, z, .5, sr(10, 22), .5);
  if (neon >= 0) {
    const nb = B.neon[neon], ny = y1 - 1.2, t = .25;
    nb.box(x, ny, z + d / 2 + .15, w + .3, t, t); nb.box(x, ny, z - d / 2 - .15, w + .3, t, t);
    nb.box(x + w / 2 + .15, ny, z, t, t, d + .3); nb.box(x - w / 2 - .15, ny, z, t, t, d + .3);
    if (srand() < .6) { // vertical sign
      const sx = x + (srand() < .5 ? -1 : 1) * (w / 2 - 1.5);
      nb.box(sx, y0 + 4, z + d / 2 + .5, .5, Math.min(h - 6, 14), .5);
    }
  }
  addCollider(x - w / 2, x + w / 2, z - d / 2, z + d / 2, y1);
}

function buildCity() {
  const center = { x: 0, z: -80 };
  for (let i = 0; i < N; i++) for (let j = 0; j < N; j++) {
    const cx = roadAt(i) + CELL / 2, cz = roadAt(j) + CELL / 2;
    const dist = Math.hypot(cx - center.x, cz - center.z);
    const beach = smooth(60, 240, cz);
    B.side.box(cx, 0, cz, BLK, .3, BLK, { us: 4, vs: 4, tu: 4 });
    const blk = { cx, cz }; blocks.push(blk);
    // lamps on the four sides
    const e = BLK / 2 - 1.6;
    lampSpots.push({ x: cx - e, z: cz - e, r: PI }, { x: cx + e, z: cz + e, r: 0 }, { x: cx + e, z: cz - e, r: -PI / 2 }, { x: cx - e, z: cz + e, r: PI / 2 });
    for (let k = 0; k < 4; k++) {
      const a = k * PI / 2; sideSpots.push({ x: cx + Math.sin(a) * (BLK / 2 - 2.5) + (k % 2 ? 0 : sr(-20, 20)), z: cz + Math.cos(a) * (BLK / 2 - 2.5) + (k % 2 ? sr(-20, 20) : 0) });
    }
    const r = srand();
    if ((i === 3 && j === 4) || (r < .1 && dist > 120)) { // park
      B.grass.box(cx, .3, cz, BLK - 7, .06, BLK - 7, { tu: 6 });
      for (let k = 0; k < 9; k++) palmSpots.push({ x: cx + sr(-24, 24), z: cz + sr(-24, 24), s: sr(.8, 1.2) });
      B.white.box(cx, .3, cz, 8, .8, 8, { us: 2, vs: 2 }); // fountain base
      B.neon[1].box(cx, 1.1, cz, 6, .08, 6);
      blk.park = true;
      continue;
    }
    const L = BLK - 10;
    if (dist < 230 && r < .62 && beach < .5) { // downtown tower
      const w = sr(26, 40), d = sr(26, 40), h = sr(70, 150) * (1.1 - dist / 380);
      addBuilding(cx, cz, w + 14, d + 14, 9, 4); // podium
      addBuilding(cx, cz, w, d, h, srand() < .5 ? 0 : (srand() < .5 ? 1 : 6), 9.3);
      continue;
    }
    // 2x2 lots
    for (let a = 0; a < 2; a++) for (let b = 0; b < 2; b++) {
      const lx = cx + (a - .5) * L / 2, lz = cz + (b - .5) * L / 2;
      if (srand() < .14) { // parking lot
        B.dark.box(lx, .3, lz, L / 2 - 2, .04, L / 2 - 2, { us: 6, vs: 6 });
        parkSpots.push({ x: lx + sr(-5, 5), z: lz + sr(-5, 5), h: srand() < .5 ? 0 : PI / 2 });
        continue;
      }
      const w = sr(17, L / 2 - 2), d = sr(17, L / 2 - 2);
      let h, st, neon = -1;
      if (beach > .5) { h = sr(9, 26); st = pick([2, 3, 5]); neon = Math.floor(srand() * 4); }
      else if (dist < 260) { h = sr(22, 62); st = pick([0, 1, 4, 6, 3]); if (srand() < .3) neon = Math.floor(srand() * 4); }
      else { h = sr(10, 36); st = pick([2, 3, 4, 5, 6]); if (srand() < .25) neon = Math.floor(srand() * 4); }
      addBuilding(lx + sr(-2, 2), lz + sr(-2, 2), w, d, h, st, .3, neon);
    }
  }
  // road markings
  for (let i = 0; i <= N; i++) {
    const r = roadAt(i);
    for (let s = -HALF; s < HALF; s += 7) {
      const m = s + 1.75; const lr = ((m + HALF) % CELL + CELL) % CELL;
      if (lr < ROAD / 2 + 2 || lr > CELL - ROAD / 2 - 2) continue;
      B.markY.box(m, 0, r, 3.5, .02, .22, { top: true }); B.markY.box(r, 0, m, .22, .02, 3.5);
    }
    // crosswalks
    for (let j = 0; j <= N; j++) {
      const c = roadAt(j);
      for (let k = -3; k <= 3; k++) {
        const o = k * 2;
        for (const sgn of [-1, 1]) {
          const e = sgn * (ROAD / 2 + 2);
          if (Math.abs(c + e) < HALF) B.markW.box(r + o, 0, c + e, 1, .02, 3);
          if (Math.abs(c + e) < HALF) B.markW.box(c + e, 0, r + o, 3, .02, 1);
        }
      }
    }
  }
  // beach props
  for (let x = -HALF - 120; x < HALF + 120; x += sr(16, 26)) palmSpots.push({ x, z: BEACH0 + sr(8, 22), s: sr(.9, 1.3) });
  for (let x = -HALF; x < HALF; x += sr(60, 110)) { // lifeguard huts
    const z = SEA - 30;
    B.white.box(x, 2.5, z, 4, 3, 4, { us: 2, vs: 2 }); B.neon[0].box(x, 5.5, z, 4.4, .3, 4.4);
    for (const [a, b] of [[-1.6, -1.6], [1.6, -1.6], [-1.6, 1.6], [1.6, 1.6]]) B.white.box(x + a, 0, z + b, .3, 2.5, .3);
    addCollider(x - 2, x + 2, z - 2, z + 2, 6);
  }
  // pier
  B.wood.box(PIER_X, .2, (SEA - 22 + PIER_END) / 2, PIER_W, 1.1, PIER_END - SEA + 22, { us: 4, vs: 4, tu: 4 });
  for (let z = SEA; z < PIER_END; z += 12) for (const s of [-1, 1]) {
    B.wood.box(PIER_X + s * (PIER_W / 2 - .3), -3, z, .6, 4.3, .6);
    B.wood.box(PIER_X + s * (PIER_W / 2 - .15), 1.3, z, .3, 1, .3);
    B.wood.box(PIER_X + s * (PIER_W / 2 - .15), 2.2, z + 6, .2, .15, 12);
  }
}
buildCity();
const cityGroup = new THREE.Group(); scene.add(cityGroup);
cityGroup.add(B.side.mesh(MAT.side, false, true), B.grass.mesh(MAT.grass, false, true), B.roof.mesh(MAT.roof), B.dark.mesh(MAT.dark),
  B.white.mesh(MAT.white), B.wood.mesh(MAT.wood), B.markW.mesh(MAT.mark, false, true), B.markY.mesh(MAT.markY, false, true));
B.fac.forEach((b, i) => { if (b.p.length) cityGroup.add(b.mesh(facMats[i])); });
B.neon.forEach((b, i) => { if (b.p.length) cityGroup.add(b.mesh(MAT.neon[i], false, false)); });

// ground planes
{
  const W = 2 * HALF + ROAD;
  const asp = new THREE.Mesh(new THREE.PlaneGeometry(W, W), MAT.asphalt); asp.rotation.x = -PI / 2; asp.receiveShadow = true; scene.add(asp);
  const gr = new THREE.Mesh(new THREE.PlaneGeometry(4000, 2200), MAT.ground); gr.rotation.x = -PI / 2; gr.position.set(0, -.06, BEACH0 - 1100); gr.receiveShadow = true; scene.add(gr);
  const sand = new THREE.Mesh(new THREE.PlaneGeometry(4000, SEA - BEACH0 + 8), MAT.sand); sand.rotation.x = -PI / 2; sand.position.set(0, -.02, (BEACH0 + SEA + 8) / 2); sand.receiveShadow = true; scene.add(sand);
  const sea = new THREE.Mesh(new THREE.PlaneGeometry(4000, 2000), MAT.water); sea.rotation.x = -PI / 2; sea.position.set(0, -.45, SEA + 1000); scene.add(sea);
  const foam = new THREE.Mesh(new THREE.PlaneGeometry(4000, 3), new THREE.MeshBasicMaterial({ color: 0xffffff, transparent: true, opacity: .55, depthWrite: false })); foam.rotation.x = -PI / 2; foam.position.set(0, -.01, SEA + 2); scene.add(foam);
  MAT.foam = foam;
  // hills on the horizon
  const hm = new THREE.MeshStandardMaterial({ color: 0x6f7a44, roughness: 1, flatShading: true });
  const hm2 = new THREE.MeshStandardMaterial({ color: 0x8a7a55, roughness: 1, flatShading: true });
  for (let k = 0; k < 22; k++) {
    const a = PI + (k / 21 - .5) * PI * 1.25, R = sr(620, 900);
    const g = new THREE.IcosahedronGeometry(1, 2), p = g.attributes.position;
    for (let v = 0; v < p.count; v++) { const f = 1 + (srand() - .5) * .1; p.setXYZ(v, p.getX(v) * f, Math.max(p.getY(v), -.2) * f, p.getZ(v) * f); }
    g.computeVertexNormals();
    const m = new THREE.Mesh(g, k % 3 ? hm : hm2);
    m.position.set(Math.sin(a) * R, -10, Math.cos(a) * R); m.scale.set(sr(160, 260), sr(50, 120), sr(120, 200)); scene.add(m);
  }
}

// instanced street lamps
{
  const lb = new Buf(); lb.box(0, 0, 0, .25, 8, .25); lb.box(1.1, 7.8, 0, 2.4, .2, .2);
  const hb = new Buf(); hb.box(2.1, 7.55, 0, .9, .25, .5);
  const poles = new THREE.InstancedMesh(lb.geo(), MAT.dark, lampSpots.length);
  const heads = new THREE.InstancedMesh(hb.geo(), MAT.lamp, lampSpots.length);
  const m = new THREE.Matrix4(), q = new THREE.Quaternion(), s = new THREE.Vector3(1, 1, 1), up = new THREE.Vector3(0, 1, 0);
  lampSpots.forEach((l, i) => { q.setFromAxisAngle(up, l.r); m.compose(new THREE.Vector3(l.x, .3, l.z), q, s); poles.setMatrixAt(i, m); heads.setMatrixAt(i, m); });
  poles.castShadow = true; scene.add(poles, heads);
}
// instanced palms
{
  const trunk = new THREE.CylinderGeometry(.2, .34, 10, 7).translate(0, 5, 0);
  const leaves = [];
  for (let k = 0; k < 9; k++) {
    const g = new THREE.BoxGeometry(.9, .06, 4.4).translate(0, 0, 2.2);
    g.rotateX(.45 + (k % 2) * .2); g.rotateY(k / 9 * TAU); g.translate(0, 10, 0); leaves.push(g);
  }
  leaves.push(new THREE.SphereGeometry(.45, 6, 4).translate(0, 9.8, 0));
  const crown = mergeGeos(leaves);
  const T = new THREE.InstancedMesh(trunk, MAT.palmT, palmSpots.length), C = new THREE.InstancedMesh(crown, MAT.palmL, palmSpots.length);
  const m = new THREE.Matrix4(), e = new THREE.Euler(), q = new THREE.Quaternion(), s = new THREE.Vector3();
  palmSpots.forEach((p, i) => {
    e.set(sr(-.12, .12), sr(0, TAU), sr(-.12, .12)); q.setFromEuler(e); s.setScalar(p.s);
    m.compose(new THREE.Vector3(p.x, groundY(p.x, p.z), p.z), q, s); T.setMatrixAt(i, m); C.setMatrixAt(i, m);
    addCollider(p.x - .4, p.x + .4, p.z - .4, p.z + .4, 10);
  });
  T.castShadow = C.castShadow = true; scene.add(T, C);
}
// beach umbrellas
{
  const n = 40, U = new THREE.InstancedMesh(new THREE.ConeGeometry(2.2, 1, 10).translate(0, 3, 0), new THREE.MeshStandardMaterial({ roughness: .7 }), n);
  const P = new THREE.InstancedMesh(new THREE.CylinderGeometry(.06, .06, 3, 5).translate(0, 1.5, 0), MAT.white, n);
  const m = new THREE.Matrix4(), cols = ['#ff3d8b', '#2de2e6', '#ffb347', '#ffffff', '#7b5cff'].map(c => new THREE.Color(c));
  for (let i = 0; i < n; i++) {
    const x = sr(-HALF - 100, HALF + 100), z = sr(BEACH0 + 30, SEA - 12);
    m.makeTranslation(x, 0, z); U.setMatrixAt(i, m); P.setMatrixAt(i, m); U.setColorAt(i, cols[i % 5]);
  }
  U.castShadow = true; scene.add(U, P);
}
// Ferris wheel at the end of the pier
const wheel = new THREE.Group();
{
  const fz = PIER_END - 30, cy = 32, R = 26;
  const frame = new THREE.MeshStandardMaterial({ color: 0xf2f2f2, roughness: .4, metalness: .5 });
  const ringM = new THREE.MeshBasicMaterial({ color: new THREE.Color('#ff3d8b').multiplyScalar(1.3) });
  for (const zz of [-1.6, 1.6]) {
    const r = new THREE.Mesh(new THREE.TorusGeometry(R, .35, 6, 64), frame); r.position.z = zz; wheel.add(r);
    const n = new THREE.Mesh(new THREE.TorusGeometry(R + .5, .14, 4, 64), ringM); n.position.z = zz; wheel.add(n);
    for (let k = 0; k < 16; k++) { const sp = new THREE.Mesh(new THREE.BoxGeometry(.15, R * 2, .15), frame); sp.rotation.z = k / 16 * PI; sp.position.z = zz; wheel.add(sp); }
  }
  wheel.cabins = [];
  const cm = ['#2de2e6', '#ffb347', '#ff3d8b', '#ffffff'].map(c => new THREE.MeshStandardMaterial({ color: c, roughness: .5 }));
  for (let k = 0; k < 16; k++) {
    const a = k / 16 * TAU, c = new THREE.Mesh(new THREE.BoxGeometry(2.2, 2.4, 2.6), cm[k % 4]);
    c.position.set(Math.cos(a) * R, Math.sin(a) * R - 1.5, 0); wheel.add(c); wheel.cabins.push(c);
  }
  wheel.position.set(PIER_X, cy, fz);
  wheel.traverse(o => { if (o.isMesh) o.castShadow = true; });
  scene.add(wheel);
  for (const s of [-1, 1]) for (const zz of [-3, 3]) {
    const leg = new THREE.Mesh(new THREE.CylinderGeometry(.4, .5, 36, 6), frame);
    leg.position.set(PIER_X + s * 8, 1.3 + 16, fz + zz); leg.rotation.z = s * .26; leg.castShadow = true; scene.add(leg);
  }
  addCollider(PIER_X - 11, PIER_X + 11, fz - 4, fz + 4, 60);
}

/* ================= particles ================= */
const PMAX = 500;
const parts = [];
const pGeo = new THREE.BufferGeometry();
const pPos = new Float32Array(PMAX * 3), pCol = new Float32Array(PMAX * 4), pSize = new Float32Array(PMAX);
pGeo.setAttribute('position', new THREE.BufferAttribute(pPos, 3));
pGeo.setAttribute('pcol', new THREE.BufferAttribute(pCol, 4));
pGeo.setAttribute('psize', new THREE.BufferAttribute(pSize, 1));
const pUni = { uH: { value: 500 } };
const pts = new THREE.Points(pGeo, new THREE.ShaderMaterial({
  uniforms: pUni, transparent: true, depthWrite: false,
  vertexShader: 'attribute float psize;attribute vec4 pcol;uniform float uH;varying vec4 vC;void main(){vC=pcol;vec4 mv=modelViewMatrix*vec4(position,1.);gl_PointSize=psize*uH/max(-mv.z,.1);gl_Position=projectionMatrix*mv;}',
  fragmentShader: 'varying vec4 vC;void main(){vec2 d=gl_PointCoord-.5;float r=length(d);if(r>.5)discard;gl_FragColor=vec4(vC.rgb,vC.a*smoothstep(.5,.15,r));}'
}));
pts.frustumCulled = false; pts.renderOrder = 2; scene.add(pts);
function emit(x, y, z, o) {
  if (parts.length >= PMAX) parts.shift();
  parts.push({ x, y, z, vx: o.vx || 0, vy: o.vy || 0, vz: o.vz || 0, life: 0, max: o.life || 1, s0: o.s0 || .5, s1: o.s1 || 2, r: o.r, g: o.g, b: o.b, a: o.a || .6, gr: o.gr || 0 });
}
function updateParts(dt) {
  let n = 0;
  for (let i = parts.length - 1; i >= 0; i--) {
    const p = parts[i]; p.life += dt;
    if (p.life >= p.max) { parts.splice(i, 1); continue; }
    p.vy -= p.gr * dt; p.x += p.vx * dt; p.y += p.vy * dt; p.z += p.vz * dt;
    const t = p.life / p.max;
    pPos[n * 3] = p.x; pPos[n * 3 + 1] = p.y; pPos[n * 3 + 2] = p.z;
    pCol[n * 4] = p.r; pCol[n * 4 + 1] = p.g; pCol[n * 4 + 2] = p.b; pCol[n * 4 + 3] = p.a * (1 - t);
    pSize[n] = lerp(p.s0, p.s1, t); n++;
  }
  pGeo.setDrawRange(0, n);
  pGeo.attributes.position.needsUpdate = pGeo.attributes.pcol.needsUpdate = pGeo.attributes.psize.needsUpdate = true;
}
const smoke = (x, y, z, k = 1) => emit(x, y, z, { vx: rnd(-.5, .5), vy: rnd(.8, 2), vz: rnd(-.5, .5), life: rnd(1, 2), s0: .6 * k, s1: 3 * k, r: .55, g: .55, b: .58, a: .35 });
const fire = (x, y, z) => emit(x, y, z, { vx: rnd(-.6, .6), vy: rnd(2, 4), vz: rnd(-.6, .6), life: rnd(.4, .8), s0: 1.2, s1: .3, r: 1.6, g: rnd(.5, .9), b: .15, a: .9 });
const sparks = (x, y, z) => { for (let i = 0; i < 10; i++) emit(x, y, z, { vx: rnd(-6, 6), vy: rnd(2, 7), vz: rnd(-6, 6), life: rnd(.2, .5), s0: .25, s1: .05, r: 2, g: 1.6, b: .6, a: 1, gr: 15 }); };

/* ================= audio ================= */
const AU = {
  ctx: null, on: store.get('snd', true),
  init() {
    if (this.ctx) return;
    try {
      const C = new (window.AudioContext || window.webkitAudioContext)(); this.ctx = C;
      this.master = C.createGain(); this.master.gain.value = this.on ? .5 : 0; this.master.connect(C.destination);
      this.eg = C.createGain(); this.eg.gain.value = 0;
      this.ef = C.createBiquadFilter(); this.ef.type = 'lowpass'; this.ef.frequency.value = 600;
      this.e1 = C.createOscillator(); this.e1.type = 'sawtooth'; this.e2 = C.createOscillator(); this.e2.type = 'square';
      this.e1.connect(this.ef); this.e2.connect(this.ef); this.ef.connect(this.eg); this.eg.connect(this.master);
      this.e1.start(); this.e2.start();
      this.sg = C.createGain(); this.sg.gain.value = 0; this.so = C.createOscillator(); this.so.type = 'triangle';
      this.so.connect(this.sg); this.sg.connect(this.master); this.so.start();
      const len = C.sampleRate, nb = C.createBuffer(1, len, C.sampleRate), d = nb.getChannelData(0);
      for (let i = 0; i < len; i++) d[i] = Math.random() * 2 - 1;
      this.noise = nb;
      this.wg = C.createGain(); this.wg.gain.value = 0; const ws = C.createBufferSource(); ws.buffer = nb; ws.loop = true;
      const wf = C.createBiquadFilter(); wf.type = 'lowpass'; wf.frequency.value = 500; ws.connect(wf); wf.connect(this.wg); this.wg.connect(this.master); ws.start();
    } catch (e) { this.ctx = null; }
  },
  setOn(v) { this.on = v; store.set('snd', v); if (this.master) this.master.gain.value = v ? .5 : 0; },
  engine(active, rpm, thr) {
    if (!this.ctx) return; const t = this.ctx.currentTime;
    this.eg.gain.setTargetAtTime(active ? .1 + thr * .1 : 0, t, .1);
    const f = 38 + rpm * 120; this.e1.frequency.setTargetAtTime(f, t, .05); this.e2.frequency.setTargetAtTime(f * .5, t, .05);
    this.ef.frequency.setTargetAtTime(300 + rpm * 1400 + thr * 400, t, .1);
  },
  wind(v) { if (this.ctx) this.wg.gain.setTargetAtTime(v, this.ctx.currentTime, .2); },
  siren(v, time) { if (!this.ctx) return; const t = this.ctx.currentTime; this.sg.gain.setTargetAtTime(v * .07, t, .2); this.so.frequency.setTargetAtTime(Math.sin(time * 5) > 0 ? 960 : 720, t, .03); },
  bang(vol = 1, f = 900) {
    if (!this.ctx) return; const C = this.ctx, s = C.createBufferSource(), g = C.createGain(), fl = C.createBiquadFilter();
    s.buffer = this.noise; fl.type = 'lowpass'; fl.frequency.value = f; g.gain.setValueAtTime(vol * .6, C.currentTime); g.gain.exponentialRampToValueAtTime(.001, C.currentTime + .5);
    s.connect(fl); fl.connect(g); g.connect(this.master); s.start(); s.stop(C.currentTime + .6);
  },
  tone(f, d = .12, type = 'square', v = .12, f2) {
    if (!this.ctx) return; const C = this.ctx, o = C.createOscillator(), g = C.createGain();
    o.type = type; o.frequency.setValueAtTime(f, C.currentTime); if (f2) o.frequency.exponentialRampToValueAtTime(f2, C.currentTime + d);
    g.gain.setValueAtTime(v, C.currentTime); g.gain.exponentialRampToValueAtTime(.001, C.currentTime + d);
    o.connect(g); g.connect(this.master); o.start(); o.stop(C.currentTime + d + .05);
  },
  horn() { this.tone(392, .35, 'sawtooth', .08); this.tone(466, .35, 'sawtooth', .06); },
  cash() { this.tone(880, .08, 'square', .08); setTimeout(() => this.tone(1320, .14, 'square', .08), 70); },
};

/* ================= cars ================= */
const GEO = {};
{
  const shape = pts => { const s = new THREE.Shape(); s.moveTo(pts[0][0], pts[0][1]); for (let i = 1; i < pts.length; i++) s.lineTo(pts[i][0], pts[i][1]); return s; };
  const ext = (pts, w, b) => { const g = new THREE.ExtrudeGeometry(shape(pts), { depth: w, bevelEnabled: true, bevelThickness: b, bevelSize: b, bevelSegments: 2, curveSegments: 1 }); g.rotateY(-PI / 2); g.translate(w / 2, 0, 0); return g; };
  const body = ext([[-2.2, .34], [2.12, .34], [2.3, .52], [2.26, .82], [1.0, 1.0], [-1.75, 1.04], [-2.25, .96], [-2.32, .56]], 1.72, .1);
  const roof = new THREE.BoxGeometry(1.46, .07, 1.28).translate(0, 1.63, -.47);
  GEO.body = mergeGeos([body, roof]);
  GEO.cab = ext([[.98, .98], [.2, 1.56], [-1.12, 1.58], [-1.78, 1.0]], 1.5, .05);
  const tire = new THREE.CylinderGeometry(.4, .4, .3, 14).rotateZ(PI / 2), rim = new THREE.CylinderGeometry(.24, .24, .32, 8).rotateZ(PI / 2);
  GEO.wheel = mergeGeos([tire, rim], [new THREE.Color(.03, .03, .03), new THREE.Color(.75, .75, .78)]);
  const W = new THREE.Color(1, .97, .9), R = new THREE.Color(1, .05, .05);
  GEO.lights = mergeGeos([
    new THREE.BoxGeometry(.44, .16, .08).translate(.6, .72, 2.31), new THREE.BoxGeometry(.44, .16, .08).translate(-.6, .72, 2.31),
    new THREE.BoxGeometry(.46, .14, .08).translate(.6, .8, -2.36), new THREE.BoxGeometry(.46, .14, .08).translate(-.6, .8, -2.36)], [W, W, R, R]);
  GEO.barR = new THREE.BoxGeometry(.45, .14, .26).translate(.24, 1.73, -.4);
  GEO.barB = new THREE.BoxGeometry(.45, .14, .26).translate(-.24, 1.73, -.4);
  GEO.taxi = new THREE.BoxGeometry(.7, .22, .28).translate(0, 1.78, -.45);
}
MAT.glass = new THREE.MeshStandardMaterial({ color: 0x0b1118, metalness: .9, roughness: .08, envMapIntensity: 1.5 });
MAT.wheel = new THREE.MeshStandardMaterial({ vertexColors: true, roughness: .6, metalness: .4 });
MAT.lights = new THREE.MeshBasicMaterial({ vertexColors: true });
MAT.red = new THREE.MeshBasicMaterial({ color: 0xff2020 }); MAT.blue = new THREE.MeshBasicMaterial({ color: 0x2050ff });
MAT.taxi = new THREE.MeshBasicMaterial({ color: 0xffd23d });
MAT.burnt = new THREE.MeshStandardMaterial({ color: 0x1a1a1a, roughness: 1 });
const paintCache = {};
const paint = c => paintCache[c] || (paintCache[c] = new THREE.MeshStandardMaterial({ color: c, metalness: .55, roughness: .22, envMapIntensity: 1.3 }));
const CT = {
  sedan: { s: [1, 1, 1], max: 36, acc: 15, colors: ['#c81d25', '#f2f2f2', '#1c1c1c', '#2a5bd7', '#3aa37a', '#9aa5b1', '#6b2d2d', '#e0d6c2'] },
  sport: { s: [1.04, .84, 1.06], max: 50, acc: 23, colors: ['#ff3d8b', '#ffb000', '#00b4d8', '#ff5a1f', '#111111', '#e8e8e8', '#7b2cbf'] },
  suv: { s: [1.1, 1.24, 1.05], max: 32, acc: 13, colors: ['#1c1c1c', '#f2f2f2', '#55606e', '#2f4a3a', '#7a1f1f'] },
  taxi: { s: [1, 1, 1], max: 36, acc: 15, colors: ['#f5c518'] },
  police: { s: [1.02, 1, 1.02], max: 44, acc: 19, colors: ['#f4f4f4'] },
};
const cars = [];
function makeCar(type, color) {
  const spec = CT[type]; color = color || pick(spec.colors);
  const g = new THREE.Group(), inner = new THREE.Group(); g.add(inner); inner.scale.set(...spec.s);
  const pm = paint(color);
  const body = new THREE.Mesh(GEO.body, pm); body.castShadow = body.receiveShadow = true;
  const cab = new THREE.Mesh(GEO.cab, MAT.glass); cab.castShadow = true;
  const lights = new THREE.Mesh(GEO.lights, MAT.lights);
  inner.add(body, cab, lights);
  const wheels = [[.9, 1.38], [-.9, 1.38], [.9, -1.38], [-.9, -1.38]].map(([x, z]) => { const w = new THREE.Mesh(GEO.wheel, MAT.wheel); w.position.set(x, .4, z); w.rotation.order = 'YXZ'; inner.add(w); return w; });
  if (type === 'police') { inner.add(new THREE.Mesh(GEO.barR, MAT.red), new THREE.Mesh(GEO.barB, MAT.blue)); }
  if (type === 'taxi') inner.add(new THREE.Mesh(GEO.taxi, MAT.taxi));
  scene.add(g);
  const c = { mesh: g, inner, body, wheels, type, spec, x: 0, y: 0, z: 0, h: 0, vx: 0, vz: 0, vf: 0, steer: 0, w: 0, spin: 0, health: 100, burn: 0, dead: false, kind: 'parked', driver: false, pitch: 0, roll: 0, stun: 0, wait: 0 };
  cars.push(c); return c;
}
function removeCar(c) { scene.remove(c.mesh); const i = cars.indexOf(c); if (i >= 0) cars.splice(i, 1); }
const fwd = h => [Math.sin(h), Math.cos(h)];

function drive(c, thr, steer, hb, dt) {
  const [fx, fz] = fwd(c.h), rx = fz, rz = -fx;
  let vf = c.vx * fx + c.vz * fz, vl = c.vx * rx + c.vz * rz;
  const max = c.spec.max * (c.health > 25 ? 1 : .6), acc = c.spec.acc;
  if (thr > 0) vf += vf < -.5 ? thr * acc * 2.4 * dt : thr * acc * dt * Math.max(0, 1 - vf / max);
  else if (thr < 0) vf += vf > .5 ? thr * acc * 2.6 * dt : thr * acc * .55 * dt * Math.max(0, 1 + vf / (max * .3));
  vf -= vf * (thr === 0 ? .55 : .12) * dt;
  if (hb) vf -= vf * 1.1 * dt;
  c.steer = lerp(c.steer, steer, damp(9, dt));
  const sf = clamp(Math.abs(vf) / 5, 0, 1) * (1 - clamp(Math.abs(vf) / max, 0, 1) * .5);
  c.h += c.steer * 2.3 * sf * Math.sign(vf) * (hb ? 1.4 : 1) * dt;
  vl *= Math.exp(-(hb ? 1.2 : 8) * dt);
  const [nx, nz] = fwd(c.h);
  c.vx = nx * vf + nz * vl; c.vz = nz * vf - nx * vl;
  c.vf = vf; c.vl = vl;
  c.x += c.vx * dt; c.z += c.vz * dt;
  c.pitch = lerp(c.pitch, clamp(-thr * .025 + (hb ? .02 : 0), -.04, .04), damp(4, dt));
  c.roll = lerp(c.roll, clamp(-c.steer * sf * .05 - vl * .006, -.08, .08), damp(4, dt));
}
const _p = { x: 0, z: 0 };
function carStatic(c) { // collide against world; returns impact speed
  const [fx, fz] = fwd(c.h); let imp = 0;
  for (const o of [1.25, -1.25]) {
    _p.x = c.x + fx * o; _p.z = c.z + fz * o;
    const hit = collideCircle(_p, 1.15, c.y);
    if (hit) {
      c.x = _p.x - fx * o; c.z = _p.z - fz * o;
      const vn = c.vx * hit.x + c.vz * hit.z;
      if (vn < 0) { c.vx -= hit.x * vn * 1.35; c.vz -= hit.z * vn * 1.35; imp = Math.max(imp, -vn); c.w += (o > 0 ? 1 : -1) * (fx * hit.z - fz * hit.x) * -vn * .05; }
    }
  }
  bounds(c, 2);
  return imp;
}
function bounds(o, r) {
  const pier = inPier(o.x, o.z);
  o.x = clamp(o.x, -HALF - 150, HALF + 150);
  if (pier) { o.x = clamp(o.x, PIER_X - PIER_W / 2 + r, PIER_X + PIER_W / 2 - r); o.z = Math.min(o.z, PIER_END - r); }
  else o.z = clamp(o.z, -HALF - 150, SEA - r);
}
function damage(c, imp) {
  if (imp < 5 || c.dead) return;
  c.health = Math.max(0, c.health - (imp - 4) * 2.2);
  if (imp > 7) { sparks(c.x, c.y + .8, c.z); AU.bang(Math.min(1, imp / 25), 700); shake = Math.max(shake, Math.min(.6, imp / 30)); }
  if (c.health <= 0 && !c.burn) c.burn = .001;
}
function carVisual(c, dt) {
  c.mesh.position.set(c.x, c.y, c.z); c.mesh.rotation.y = c.h;
  c.inner.rotation.set(c.pitch, 0, c.roll);
  c.spin += (c.vf || 0) * dt / .4;
  for (let i = 0; i < 4; i++) { c.wheels[i].rotation.x = c.spin; c.wheels[i].rotation.y = i < 2 ? c.steer * .5 : 0; }
}

/* ================= people ================= */
const PGEO = {
  leg: new THREE.BoxGeometry(.2, .9, .22).translate(0, -.45, 0), arm: new THREE.BoxGeometry(.15, .72, .17).translate(0, -.34, 0),
  torso: new THREE.BoxGeometry(.52, .66, .3).translate(0, 1.23, 0), head: new THREE.BoxGeometry(.3, .32, .3).translate(0, 1.76, 0),
  hair: new THREE.BoxGeometry(.33, .12, .33).translate(0, 1.95, -.01),
};
const pm = c => new THREE.MeshStandardMaterial({ color: c, roughness: .8 });
const SHIRT = ['#e63946', '#f1faee', '#2a9d8f', '#e9c46a', '#264653', '#ff7aa2', '#8ecae6', '#ffb703', '#6a4c93', '#111111'].map(pm);
const PANTS = ['#1d3557', '#2b2b2b', '#6b705c', '#c9ada7', '#3d405b'].map(pm);
const SKIN = ['#f1c27d', '#c68642', '#8d5524', '#e0ac69', '#ffdbac'].map(pm);
const HAIR = ['#1b1b1b', '#4a2c17', '#d4a017', '#7a2e12'].map(pm);
function makePerson(shirt, pants, skin, hair) {
  const g = new THREE.Group();
  const torso = new THREE.Mesh(PGEO.torso, shirt || pick(SHIRT)), head = new THREE.Mesh(PGEO.head, skin || pick(SKIN)), hr = new THREE.Mesh(PGEO.hair, hair || pick(HAIR));
  const pa = pants || pick(PANTS), sk = head.material;
  const lL = new THREE.Mesh(PGEO.leg, pa), rL = new THREE.Mesh(PGEO.leg, pa); lL.position.set(.13, .92, 0); rL.position.set(-.13, .92, 0);
  const lA = new THREE.Mesh(PGEO.arm, torso.material), rA = new THREE.Mesh(PGEO.arm, torso.material); lA.position.set(.35, 1.52, 0); rA.position.set(-.35, 1.52, 0);
  const hands = [lA, rA].forEach(a => { const h = new THREE.Mesh(new THREE.BoxGeometry(.13, .13, .13).translate(0, -.75, 0), sk); a.add(h); });
  g.add(torso, head, hr, lL, rL, lA, rA);
  scene.add(g);
  return { mesh: g, lL, rL, lA, rA, phase: Math.random() * 6 };
}
function animPerson(p, spd, dt) {
  p.phase += spd * dt * 2.1;
  const a = Math.sin(p.phase) * clamp(spd / 4, 0, 1) * .75;
  p.lL.rotation.x = a; p.rL.rotation.x = -a; p.lA.rotation.x = -a * .9; p.rA.rotation.x = a * .9;
}

/* ================= player ================= */
const player = Object.assign(makePerson(pm('#f4f4f4'), pm('#2a4d8f'), SKIN[1], HAIR[0]), { x: 30, y: 0, z: HALF + 27.5, vy: 0, h: PI, car: null, ground: true, speed: 0 });
player.mesh.traverse(o => { if (o.isMesh) o.castShadow = true; });
{ const cap = new THREE.Mesh(new THREE.BoxGeometry(.36, .1, .5).translate(0, 1.96, .06), pm('#ff3d8b')); player.mesh.add(cap); }

/* ================= peds ================= */
const peds = [];
const PH = BLK / 2 - 2;
const PC = [[-PH, -PH], [PH, -PH], [PH, PH], [-PH, PH]];
function pedPlace(p) {
  const L = PH * 2, t = ((p.t % (L * 4)) + L * 4) % (L * 4), k = Math.floor(t / L), f = (t - k * L) / L;
  const a = PC[k], b = PC[(k + 1) % 4];
  p.x = p.blk.cx + lerp(a[0], b[0], f); p.z = p.blk.cz + lerp(a[1], b[1], f);
  p.h = Math.atan2((b[0] - a[0]) * p.dir, (b[1] - a[1]) * p.dir);
}
function spawnPed(p, near) {
  const cand = blocks.filter(b => { const d = Math.hypot(b.cx - player.x, b.cz - player.z); return near ? d > 70 && d < 150 : d < 300; });
  p.blk = pick(cand.length ? cand : blocks); p.t = rnd(0, PH * 8); p.dir = Math.random() < .5 ? 1 : -1; p.spd = rnd(1.2, 1.9);
  p.state = 'walk'; p.timer = 0; p.y = .3; p.mesh.rotation.set(0, 0, 0); pedPlace(p);
}
function addPed(state) {
  const p = Object.assign(makePerson(), { x: 0, y: .3, z: 0, h: 0, vx: 0, vy: 0, vz: 0 });
  peds.push(p); if (state) Object.assign(p, state); else spawnPed(p, false); return p;
}

/* ================= traffic ================= */
const laneXZ = c => c.axis === 'x' ? [c.s, roadAt(c.line) + c.dir * LANE] : [roadAt(c.line) - c.dir * LANE, c.s];
const laneH = c => c.axis === 'x' ? (c.dir > 0 ? PI / 2 : -PI / 2) : (c.dir > 0 ? 0 : PI);
function placeTraffic(c, far) {
  for (let tries = 0; tries < 60; tries++) {
    c.axis = Math.random() < .5 ? 'x' : 'z'; c.line = Math.floor(rnd(0, N + 1)); c.dir = Math.random() < .5 ? 1 : -1;
    c.s = rnd(-HALF + 12, HALF - 12);
    const [x, z] = laneXZ(c), d = Math.hypot(x - player.x, z - player.z);
    if (far ? (d < 110 || d > 260) : d > 320) continue;
    if (cars.some(o => o !== c && Math.hypot(o.x - x, o.z - z) < 16)) continue;
    c.tk = c.dir > 0 ? Math.floor((c.s + HALF) / CELL) + 1 : Math.ceil((c.s + HALF) / CELL) - 1;
    c.x = x; c.z = z; c.h = laneH(c); c.y = 0; c.speed = rnd(8, 14); c.cruise = rnd(11, 17); c.kind = 'traffic'; c.driver = true; c.stun = 0; c.wait = 0;
    return true;
  }
  return false;
}
function updateTraffic(c, dt) {
  if (c.tk < 0 || c.tk > N) c.tk = clamp(c.tk, 0, N);
  const rT = roadAt(c.tk);
  if ((c.s - rT) * c.dir >= 0) { // reached intersection
    const L = c.line, opts = [];
    if (c.tk + c.dir >= 0 && c.tk + c.dir <= N) opts.push('s', 's');
    if (L < N) opts.push(1); if (L > 0) opts.push(-1);
    const o = pick(opts);
    if (o === 's') c.tk += c.dir;
    else {
      const [wx, wz] = laneXZ(c);
      c.axis = c.axis === 'x' ? 'z' : 'x'; c.line = c.tk; c.dir = o;
      c.s = c.axis === 'x' ? wx : wz; c.tk = o > 0 ? L + 1 : L - 1;
      c.speed *= .6;
    }
  }
  // look ahead
  let target = c.stun > 0 ? 0 : c.cruise;
  const [fx, fz] = fwd(laneH(c));
  if (c.wait < 5) {
    for (const o of cars) {
      if (o === c || o.dead && o.kind === 'gone') continue;
      const dx = o.x - c.x, dz = o.z - c.z; if (dx * dx + dz * dz > 225) continue;
      const al = dx * fx + dz * fz, lat = Math.abs(dx * fz - dz * fx);
      if (al > 0 && al < 14 && lat < 2.8) target = Math.min(target, Math.max(0, (al - 6) * 1.4));
    }
  }
  if (!player.car) {
    const dx = player.x - c.x, dz = player.z - c.z, al = dx * fx + dz * fz, lat = Math.abs(dx * fz - dz * fx);
    if (al > 0 && al < 10 && lat < 2) { target = 0; if (c.honk <= 0) { c.honk = 3; if (al < 8) AU.tone(330, .25, 'sawtooth', .04); } }
  }
  c.honk = (c.honk || 0) - dt;
  if (target < .5 && c.speed < .5) c.wait += dt; else c.wait = Math.max(0, c.wait - dt * 2);
  if (c.wait > 7) c.wait = 0;
  c.speed += clamp(target - c.speed, -14 * dt, 6 * dt);
  c.stun -= dt;
  c.s += c.dir * c.speed * dt;
  const [x, z] = laneXZ(c);
  c.x = lerp(c.x, x, damp(5, dt)); c.z = lerp(c.z, z, damp(5, dt));
  const th = laneH(c); const dh = wrapA(th - c.h); c.h += dh * damp(5, dt);
  c.steer = clamp(dh * 2, -1, 1); c.vf = c.speed; c.vx = fx * c.speed; c.vz = fz * c.speed; c.y = 0;
}

/* ================= police ================= */
function spawnPolice() {
  const c = makeCar('police');
  for (let t = 0; t < 40; t++) {
    const tmp = {}; tmp.axis = Math.random() < .5 ? 'x' : 'z'; tmp.line = Math.floor(rnd(0, N + 1)); tmp.dir = 1; tmp.s = rnd(-HALF + 10, HALF - 10);
    const [x, z] = laneXZ(tmp), d = Math.hypot(x - player.x, z - player.z);
    if (d > 70 && d < 150 || t === 39) { c.x = x; c.z = z; break; }
  }
  c.h = Math.atan2(player.x - c.x, player.z - c.z); c.kind = 'police'; c.driver = true; c.rev = 0; c.stuck = 0;
  return c;
}
function updatePolice(c, dt) {
  const tx = player.x + (player.car ? player.car.vx * .5 : 0), tz = player.z + (player.car ? player.car.vz * .5 : 0);
  const dx = tx - c.x, dz = tz - c.z, d = Math.hypot(dx, dz);
  const want = Math.atan2(dx, dz), diff = wrapA(want - c.h);
  let thr = d < 9 && Math.abs(player.speed) < 3 ? -.4 : (Math.abs(diff) < 1.8 ? 1 : .4), steer = clamp(diff * 2.2, -1, 1);
  if (heat <= 0) { thr = .2; }
  if (c.rev > 0) { c.rev -= dt; thr = -1; steer = -steer; }
  else if (thr > .5 && Math.abs(c.vf || 0) < 1.5) { c.stuck += dt; if (c.stuck > 1.2) { c.rev = 1.1; c.stuck = 0; } }
  else c.stuck = 0;
  if (c.health < 30) thr *= .5;
  drive(c, thr, steer, Math.abs(diff) > 1.4 && Math.abs(c.vf) > 15, dt);
  c.y = lerp(c.y, groundY(c.x, c.z), damp(10, dt));
  damage(c, carStatic(c));
}

/* ================= pickups & markers ================= */
const cashTex = canvasTex(128, 64, g => { g.fillStyle = '#2f9e44'; g.fillRect(0, 0, 128, 64); g.strokeStyle = '#b2f2bb'; g.lineWidth = 4; g.strokeRect(6, 6, 116, 52); g.fillStyle = '#d3f9d8'; g.font = 'bold 44px sans-serif'; g.textAlign = 'center'; g.fillText('$', 64, 48); });
const cashMat = new THREE.MeshStandardMaterial({ map: cashTex, emissive: new THREE.Color(.1, .6, .2), emissiveIntensity: .7 });
const cashGeo = new THREE.BoxGeometry(1.1, .55, .55);
const pickups = [];
function placePickup(p) { const s = pick(sideSpots); p.x = s.x + rnd(-2, 2); p.z = s.z + rnd(-2, 2); p.active = true; p.mesh.visible = true; }
for (let i = 0; i < 28; i++) { const m = new THREE.Mesh(cashGeo, cashMat); scene.add(m); const p = { mesh: m, active: true, t: 0 }; placePickup(p); pickups.push(p); }

const beamMat = new THREE.ShaderMaterial({
  uniforms: { col: { value: new THREE.Color(1, .8, .1) }, t: { value: 0 } }, transparent: true, depthWrite: false, side: THREE.DoubleSide, blending: THREE.AdditiveBlending,
  vertexShader: 'varying vec2 vU;void main(){vU=uv;gl_Position=projectionMatrix*modelViewMatrix*vec4(position,1.);}',
  fragmentShader: 'uniform vec3 col;uniform float t;varying vec2 vU;void main(){float a=(1.-vU.y)*(.55+.15*sin(vU.y*40.-t*4.));gl_FragColor=vec4(col*a,a);}'
});
const beam = new THREE.Mesh(new THREE.CylinderGeometry(2.4, 2.4, 70, 28, 1, true).translate(0, 35, 0), beamMat);
const ring = new THREE.Mesh(new THREE.RingGeometry(2.2, 2.9, 32).rotateX(-PI / 2), new THREE.MeshBasicMaterial({ color: 0xffd23d, transparent: true, opacity: .8, depthWrite: false }));
beam.add(ring); ring.position.y = .35; scene.add(beam);

/* ================= game state ================= */
let money = store.get('money', 500), heat = 0, shake = 0, time = 0, paused = true, started = false;
let busyTimer = 0, bustTimer = 0;
const mission = { state: 'idle', x: 0, z: 0, type: '', tl: 0, cps: [], reward: 0 };

function addMoney(v) { money = Math.max(0, Math.round(money + v)); store.set('money', money); }
function addHeat(v) { const before = Math.ceil(heat); heat = clamp(heat + v, 0, 5); if (Math.ceil(heat) > before) AU.tone(220, .3, 'sawtooth', .06, 160); }

const ui = { money: $('#money'), stars: [...document.querySelectorAll('#stars i')], clock: $('#clock'), obj: $('#obj'), timer: $('#timer'), toast: $('#toast'), banner: $('#banner'), speed: $('#speed'), sp: $('#speed b'), hp: $('#hp i'), bE: $('#bE'), bJ: $('#bJ'), fade: $('#fade'), map: $('#map') };
const last = {};
const setTxt = (k, el, v) => { if (last[k] !== v) { last[k] = v; el.textContent = v; } };
let toastT = 0;
function toast(t, d = 2.5) { ui.toast.textContent = t; ui.toast.classList.add('on'); toastT = d; }
let bannerT = 0;
function banner(big, small, bad) { ui.banner.querySelector('b').textContent = big; ui.banner.querySelector('span').textContent = small || ''; ui.banner.classList.toggle('bad', !!bad); ui.banner.classList.add('on'); bannerT = 3.2; }
function objective(t) { setTxt('obj', ui.obj, t); ui.obj.classList.toggle('on', !!t); }

function randomRoadPoint(minD, maxD, from = player) {
  for (let t = 0; t < 80; t++) {
    const s = pick(sideSpots), d = Math.hypot(s.x - from.x, s.z - from.z);
    if (d > minD && d < maxD) return { x: s.x, z: s.z };
  }
  return pick(sideSpots);
}
function newMissionMarker() {
  const p = randomRoadPoint(60, 220); mission.state = 'idle'; mission.x = p.x; mission.z = p.z;
  beamMat.uniforms.col.value.setRGB(1, .8, .1); ring.material.color.set(0xffd23d);
  objective('Find the yellow beam to start a job');
}
function startMission() {
  const types = ['courier', 'race', 'heat'];
  mission.type = pick(types);
  AU.tone(523, .12, 'square', .08); setTimeout(() => AU.tone(784, .2, 'square', .08), 120);
  if (mission.type === 'courier') {
    const p = randomRoadPoint(260, 520, mission); mission.state = 'go'; mission.x = p.x; mission.z = p.z;
    const d = Math.hypot(p.x - player.x, p.z - player.z); mission.tl = Math.round(d / 13 + 25); mission.reward = 450;
    beamMat.uniforms.col.value.setRGB(.2, 1, .45); ring.material.color.set(0x45ff7a);
    banner('Hot Package', 'Deliver it to the green beam before time runs out'); objective('Deliver the package to the green beam');
  } else if (mission.type === 'race') {
    mission.cps = []; let from = { x: player.x, z: player.z };
    for (let i = 0; i < 6; i++) { const p = randomRoadPoint(110, 190, from); mission.cps.push(p); from = p; }
    mission.state = 'go'; mission.x = mission.cps[0].x; mission.z = mission.cps[0].z; mission.tl = 26; mission.reward = 700; mission.ci = 0;
    beamMat.uniforms.col.value.setRGB(.2, .8, 1); ring.material.color.set(0x2de2e6);
    banner('Street Sprint', 'Hit 6 checkpoints, each one adds time'); objective('Checkpoint 1 of 6');
  } else {
    mission.state = 'heat'; mission.reward = 900; addHeat(3); beam.visible = false;
    banner('Hot Pursuit', 'Lose the police to get paid'); objective('Lose the police');
  }
}
function endMission(ok, why) {
  if (ok) { const r = Math.round(mission.reward + Math.max(0, mission.tl) * 10); addMoney(r); banner('Job done', '+$' + r.toLocaleString()); AU.cash(); }
  else banner('Job failed', why || '', true);
  beam.visible = true; mission.tl = 0; setTxt('tm', ui.timer, '');
  newMissionMarker();
}
function updateMission(dt) {
  const px = player.x, pz = player.z;
  beam.position.set(mission.x, groundY(mission.x, mission.z), mission.z);
  beamMat.uniforms.t.value = time;
  const d = Math.hypot(mission.x - px, mission.z - pz);
  if (mission.state === 'idle') { if (d < 4) startMission(); return; }
  if (mission.state === 'heat') { if (heat <= 0) endMission(true); return; }
  mission.tl -= dt;
  setTxt('tm', ui.timer, Math.max(0, Math.ceil(mission.tl)) + 's');
  if (mission.tl <= 0) { endMission(false, 'Out of time'); return; }
  if (d < 5) {
    if (mission.type === 'courier') endMission(true);
    else {
      mission.ci++; AU.tone(988, .12, 'square', .08);
      if (mission.ci >= mission.cps.length) { endMission(true); return; }
      mission.x = mission.cps[mission.ci].x; mission.z = mission.cps[mission.ci].z; mission.tl += 17;
      objective('Checkpoint ' + (mission.ci + 1) + ' of 6');
    }
  }
}

/* ================= input ================= */
const keys = {};
let joy = { id: null, x: 0, y: 0, ox: 0, oy: 0 }, look = { id: null, lx: 0, ly: 0 };
let camYaw = PI, camPitch = .28, lastLook = -10, enterPressed = false, jumpHeld = false, hornPressed = false;
addEventListener('keydown', e => {
  keys[e.code] = true;
  if (e.code === 'KeyE' || e.code === 'KeyF') enterPressed = true;
  if (e.code === 'KeyH') hornPressed = true;
  if (e.code === 'Escape' || e.code === 'KeyP') { if (started) setPause(!paused); }
  if (e.code === 'Space' || e.code.startsWith('Arrow')) e.preventDefault();
});
addEventListener('keyup', e => { keys[e.code] = false; });
addEventListener('blur', () => { for (const k in keys) keys[k] = false; });
const joyEl = $('#joy'), knob = $('#knob');
$('#pad').addEventListener('pointerdown', e => {
  if (e.pointerType === 'mouse') return startLook(e);
  if (joy.id !== null) return;
  joy.id = e.pointerId; joy.ox = e.clientX; joy.oy = e.clientY; joy.x = joy.y = 0;
  joyEl.style.left = e.clientX + 'px'; joyEl.style.top = e.clientY + 'px'; joyEl.classList.add('on'); knob.style.transform = '';
  try { e.target.setPointerCapture(e.pointerId); } catch (_) { }
});
function startLook(e) { if (look.id !== null) return; look.id = e.pointerId; look.lx = e.clientX; look.ly = e.clientY; try { e.target.setPointerCapture(e.pointerId); } catch (_) { } }
$('#look').addEventListener('pointerdown', startLook);
addEventListener('pointermove', e => {
  if (e.pointerId === joy.id) {
    let dx = e.clientX - joy.ox, dy = e.clientY - joy.oy; const l = Math.hypot(dx, dy), R = 55;
    if (l > R) { dx *= R / l; dy *= R / l; }
    joy.x = dx / R; joy.y = -dy / R; knob.style.transform = `translate(${dx}px,${dy}px)`;
  } else if (e.pointerId === look.id) {
    const k = e.pointerType === 'mouse' ? .0045 : .0065;
    camYaw -= (e.clientX - look.lx) * k; camPitch = clamp(camPitch + (e.clientY - look.ly) * k * .8, -.1, 1.1);
    look.lx = e.clientX; look.ly = e.clientY; lastLook = time;
  }
});
const endPtr = e => {
  if (e.pointerId === joy.id) { joy.id = null; joy.x = joy.y = 0; joyEl.classList.remove('on'); }
  if (e.pointerId === look.id) look.id = null;
};
addEventListener('pointerup', endPtr); addEventListener('pointercancel', endPtr);
const btn = (el, down, up) => {
  el.addEventListener('pointerdown', e => { e.preventDefault(); e.stopPropagation(); el.classList.add('down'); down(); });
  const u = e => { el.classList.remove('down'); if (up) up(); };
  el.addEventListener('pointerup', u); el.addEventListener('pointerleave', u); el.addEventListener('pointercancel', u);
};
btn(ui.bE, () => enterPressed = true);
btn(ui.bJ, () => jumpHeld = true, () => jumpHeld = false);
btn($('#bH'), () => hornPressed = true);
addEventListener('contextmenu', e => e.preventDefault());

function readInput() {
  let mx = joy.x, my = joy.y;
  if (keys.KeyW || keys.ArrowUp) my = 1; if (keys.KeyS || keys.ArrowDown) my = -1;
  if (keys.KeyA || keys.ArrowLeft) mx = -1; if (keys.KeyD || keys.ArrowRight) mx = 1;
  const mag = Math.hypot(joy.x, joy.y);
  return { mx, my, sprint: keys.ShiftLeft || keys.ShiftRight || mag > .92, jump: keys.Space || jumpHeld };
}

/* ================= enter / exit ================= */
function nearestCar(r) {
  let best = null, bd = r;
  for (const c of cars) { if (c.dead || c.kind === 'police' && heat > 0) continue; const d = Math.hypot(c.x - player.x, c.z - player.z); if (d < bd) { bd = d; best = c; } }
  return best;
}
function enterCar(c) {
  toastT = 0;
  if (c.kind === 'traffic' || c.driver) { // pull the driver out
    const [fx, fz] = fwd(c.h);
    addPed({ x: c.x + fz * 2, y: 0, z: c.z - fx * 2, h: c.h, state: 'flee', timer: 5, blk: blocks[0], t: 0, dir: 1, spd: 5 });
    if (c.kind === 'traffic') { c.vx = c.vz = 0; c.vf = 0; }
    addHeat(.35);
    toast('You took the car');
  }
  if (c.kind === 'police') addHeat(2);
  c.kind = 'player'; c.driver = false; player.car = c; player.mesh.visible = false;
  c.vx = c.vx || 0; c.vz = c.vz || 0;
  AU.tone(150, .25, 'sawtooth', .07, 260);
}
function exitCar() {
  const c = player.car; const [fx, fz] = fwd(c.h);
  c.kind = 'parked'; player.car = null; player.mesh.visible = true;
  player.x = c.x - fz * 2.1; player.z = c.z + fx * 2.1; player.h = c.h; player.vy = 0;
  const p = { x: player.x, z: player.z }; collideCircle(p, .45); player.x = p.x; player.z = p.z;
  if (Math.abs(c.vf || 0) > 12) toast('Bail out!');
}

/* ================= player update ================= */
function updatePlayer(dt, inp) {
  if (enterPressed) {
    enterPressed = false;
    if (player.car) exitCar(); else { const c = nearestCar(5.5); if (c) enterCar(c); }
  }
  if (hornPressed) { hornPressed = false; if (player.car) { AU.horn(); for (const p of peds) if (Math.hypot(p.x - player.x, p.z - player.z) < 20 && p.state === 'walk') { p.state = 'flee'; p.timer = 3; } } }
  if (player.car) {
    const c = player.car;
    let thr = inp.my, steer = -inp.mx;
    drive(c, thr, steer, inp.jump, dt);
    c.y = lerp(c.y, groundY(c.x, c.z), damp(12, dt));
    damage(c, carStatic(c));
    player.x = c.x; player.z = c.z; player.y = c.y; player.speed = c.vf;
    // brake & drift effects
    if (Math.abs(c.vl || 0) > 5 || (inp.jump && Math.abs(c.vf) > 10)) {
      const [fx, fz] = fwd(c.h); if (Math.random() < .6) smoke(c.x - fx * 1.6, .3, c.z - fz * 1.6, .8);
      AU.wind(.06);
    } else AU.wind(0);
    AU.engine(true, clamp(Math.abs(c.vf) / c.spec.max, 0, 1) * .8 + Math.abs(thr) * .15, Math.abs(thr));
    return;
  }
  AU.engine(false, 0, 0); AU.wind(0);
  const fx = Math.sin(camYaw), fz = Math.cos(camYaw), rx = -fz, rz = fx;
  let dx = fx * inp.my + rx * inp.mx, dz = fz * inp.my + rz * inp.mx; const l = Math.hypot(dx, dz);
  const spd = l > .05 ? (inp.sprint ? 8.5 : 4.2) * Math.min(1, l) : 0;
  if (l > .05) { dx /= l; dz /= l; player.h = angLerp(player.h, Math.atan2(dx, dz), damp(12, dt)); }
  player.x += dx * spd * dt; player.z += dz * spd * dt; player.speed = spd;
  const gy = groundY(player.x, player.z);
  if (inp.jump && player.ground) { player.vy = 6.2; player.ground = false; }
  player.vy -= 18 * dt; player.y += player.vy * dt;
  if (player.y <= gy) { player.y = gy; player.vy = 0; player.ground = true; }
  else if (player.ground && player.y - gy < .35) player.y = gy;
  const p = { x: player.x, z: player.z }; collideCircle(p, .45, player.y); bounds(p, .5);
  for (const c of cars) { // push out of cars
    const d = Math.hypot(c.x - p.x, c.z - p.z); if (d > 4) continue;
    const [cfx, cfz] = fwd(c.h);
    for (const o of [1.2, 0, -1.2]) {
      const qx = c.x + cfx * o, qz = c.z + cfz * o, ex = p.x - qx, ez = p.z - qz, e = Math.hypot(ex, ez);
      if (e < 1.55 && e > 1e-4) { p.x = qx + ex / e * 1.55; p.z = qz + ez / e * 1.55; }
    }
  }
  player.x = p.x; player.z = p.z;
  player.mesh.position.set(player.x, player.y, player.z); player.mesh.rotation.y = player.h;
  animPerson(player, player.ground ? spd : 0, dt);
  if (!player.ground) { player.lL.rotation.x = .5; player.rL.rotation.x = -.3; }
}

/* ================= collisions between cars and people ================= */
function carPairs(dt) {
  const n = cars.length;
  for (let i = 0; i < n; i++) {
    const a = cars[i];
    for (let j = i + 1; j < n; j++) {
      const b = cars[j];
      if (a.kind === 'traffic' && b.kind === 'traffic') continue;
      const dx0 = b.x - a.x, dz0 = b.z - a.z; if (dx0 * dx0 + dz0 * dz0 > 36) continue;
      const [afx, afz] = fwd(a.h), [bfx, bfz] = fwd(b.h);
      let best = null;
      for (const oa of [1.25, -1.25]) for (const ob of [1.25, -1.25]) {
        const ax = a.x + afx * oa, az = a.z + afz * oa, bx = b.x + bfx * ob, bz = b.z + bfz * ob;
        const dx = bx - ax, dz = bz - az, d = Math.hypot(dx, dz);
        if (d < 2.2 && (!best || d < best.d)) best = { d, nx: d > 1e-4 ? dx / d : 1, nz: d > 1e-4 ? dz / d : 0, px: (ax + bx) / 2, pz: (az + bz) / 2 };
      }
      if (!best) continue;
      const pen = 2.2 - best.d;
      const rel = (b.vx - a.vx) * best.nx + (b.vz - a.vz) * best.nz; // <0 approaching
      const impact = Math.max(0, -rel);
      const dyn = c => c.kind !== 'traffic', kA = a.kind, kB = b.kind;
      // convert traffic into free bodies on a hard hit
      for (const [c, o] of [[a, b], [b, a]]) if (c.kind === 'traffic') {
        if (impact > 7 && (o.kind === 'player' || o.kind === 'police')) { c.kind = 'parked'; c.vx = c.vx || 0; c.vz = c.vz || 0; c.spin = 0; }
        else c.stun = 2.5;
      }
      const wa = dyn(a) ? (dyn(b) ? .5 : 1) : 0, wb = dyn(b) ? (dyn(a) ? .5 : 1) : 0;
      a.x -= best.nx * pen * wa; a.z -= best.nz * pen * wa; b.x += best.nx * pen * wb; b.z += best.nz * pen * wb;
      if (rel < 0) {
        const ma = dyn(a) ? 1 : 1e3, mb = dyn(b) ? 1 : 1e3, jj = -(1.3) * rel / (1 / ma + 1 / mb);
        if (dyn(a)) { a.vx -= best.nx * jj / ma; a.vz -= best.nz * jj / ma; a.w += rnd(-1, 1) * impact * .04; }
        if (dyn(b)) { b.vx += best.nx * jj / mb; b.vz += best.nz * jj / mb; b.w += rnd(-1, 1) * impact * .04; }
        damage(a, impact); damage(b, impact);
        const ok = a.kind === 'player' ? kB : b.kind === 'player' ? kA : null;
        if ((ok === 'traffic' || ok === 'police') && impact > 6) addHeat(ok === 'police' ? .8 : .25);
        if (impact > 3 && impact <= 7) AU.bang(.25, 400);
      }
    }
  }
}

/* ================= update loops ================= */
function updateCars(dt) {
  for (let i = cars.length - 1; i >= 0; i--) {
    const c = cars[i];
    const d = Math.hypot(c.x - player.x, c.z - player.z);
    if (c.kind === 'traffic') updateTraffic(c, dt);
    else if (c.kind === 'police') updatePolice(c, dt);
    else if (c.kind === 'parked') {
      if (Math.abs(c.vx) + Math.abs(c.vz) + Math.abs(c.w) > .02) {
        c.vx *= Math.exp(-2.2 * dt); c.vz *= Math.exp(-2.2 * dt); c.x += c.vx * dt; c.z += c.vz * dt;
        c.w *= Math.exp(-3 * dt); c.h += c.w * dt; const [fx, fz] = fwd(c.h); c.vf = c.vx * fx + c.vz * fz;
        damage(c, carStatic(c));
      } else c.vf = 0;
      c.steer = 0; c.y = lerp(c.y, groundY(c.x, c.z), damp(10, dt));
    }
    if (c.kind === 'player') { c.h += c.w * dt; c.w *= Math.exp(-4 * dt); }
    // damage effects
    if (!c.dead && c.health < 40 && d < 120 && Math.random() < (c.health < 20 ? .5 : .2)) { const [fx, fz] = fwd(c.h); smoke(c.x + fx * 1.8, c.y + 1, c.z + fz * 1.8, 1.2); }
    if (c.burn > 0 && !c.dead) {
      c.burn += dt; const [fx, fz] = fwd(c.h); if (d < 150) { fire(c.x + fx * 1.6, c.y + 1, c.z + fz * 1.6); smoke(c.x, c.y + 2, c.z, 1.5); }
      if (c.burn > 5) explode(c);
    }
    if (c.dead && d < 150 && Math.random() < .15) smoke(c.x, c.y + 1.2, c.z, 1.6);
    // recycling
    if (c.kind === 'traffic' && d > 300) { if (!placeTraffic(c, true)) c.s = c.s; }
    if ((c.kind === 'parked' && c.dead) && d > 220) { removeCar(c); continue; }
    if (c.kind === 'police' && (d > 320 || (heat <= 0 && d > 90) || c.dead && d > 120)) { removeCar(c); continue; }
    c.mesh.visible = d < 330;
    if (c.mesh.visible) carVisual(c, dt);
  }
  // keep traffic count up
  const tc = cars.filter(c => c.kind === 'traffic').length, want = Q.level === 0 ? 14 : 22;
  if (tc < want && Math.random() < .1) { const c = makeCar(pick(['sedan', 'sedan', 'suv', 'taxi', 'sport'])); if (!placeTraffic(c, true)) removeCar(c); }
  // police count by stars
  const stars = Math.ceil(heat), pc = cars.filter(c => c.kind === 'police' && !c.dead).length, pw = stars ? Math.min(1 + stars, 6) : 0;
  if (pc < pw && Math.random() < .03) spawnPolice();
}
function explode(c) {
  c.dead = true; c.burn = 0; c.kind = 'parked'; c.body.material = MAT.burnt; c.vx *= .2; c.vz *= .2;
  for (let i = 0; i < 40; i++) emit(c.x, c.y + 1, c.z, { vx: rnd(-8, 8), vy: rnd(3, 12), vz: rnd(-8, 8), life: rnd(.5, 1.2), s0: 3, s1: .5, r: 1.8, g: rnd(.5, 1), b: .2, a: 1, gr: 6 });
  for (let i = 0; i < 25; i++) smoke(c.x + rnd(-2, 2), c.y + rnd(0, 3), c.z + rnd(-2, 2), 3);
  AU.bang(1, 300); AU.bang(.8, 1500);
  const d = Math.hypot(c.x - player.x, c.z - player.z); shake = Math.max(shake, clamp(1.5 - d / 40, 0, 1.2));
  for (const o of cars) if (o !== c) { const dx = o.x - c.x, dz = o.z - c.z, dd = Math.hypot(dx, dz); if (dd < 10 && o.kind !== 'traffic') { o.vx += dx / dd * 14; o.vz += dz / dd * 14; o.w += rnd(-2, 2); } }
  if (player.car === c) { player.car = null; player.mesh.visible = true; wasted('Wasted', 'Your car blew up'); }
  else if (!player.car && d < 6) { addHeat(1); }
  if (c.kind === 'police' || c.type === 'police') addHeat(1);
}
function updatePeds(dt) {
  const want = Q.level === 0 ? 20 : 34;
  if (peds.length < want) addPed();
  const pc = player.car;
  for (let i = peds.length - 1; i >= 0; i--) {
    const p = peds[i]; const dd = Math.hypot(p.x - player.x, p.z - player.z);
    if (p.state === 'walk') {
      p.t += p.spd * p.dir * dt; pedPlace(p); p.y = .3;
      if (heat > 0 && dd < 25) { p.state = 'flee'; p.timer = 4; }
    } else if (p.state === 'flee') {
      const a = Math.atan2(p.x - player.x, p.z - player.z); p.h = angLerp(p.h, a, damp(6, dt));
      p.x += Math.sin(p.h) * 6 * dt; p.z += Math.cos(p.h) * 6 * dt;
      const q = { x: p.x, z: p.z }; collideCircle(q, .4); bounds(q, .5); p.x = q.x; p.z = q.z; p.y = groundY(p.x, p.z);
      p.timer -= dt; if (p.timer <= 0) { if (dd > 60) spawnPed(p, true); else p.timer = 2; }
    } else if (p.state === 'fly') {
      p.vy -= 20 * dt; p.x += p.vx * dt; p.y += p.vy * dt; p.z += p.vz * dt;
      p.mesh.rotation.x += p.rx * dt; p.mesh.rotation.z += p.rz * dt;
      const q = { x: p.x, z: p.z }; if (collideCircle(q, .4)) { p.vx *= -.3; p.vz *= -.3; } p.x = q.x; p.z = q.z;
      const gy = groundY(p.x, p.z);
      if (p.y <= gy + .15 && p.vy < 0) { p.y = gy + .15; p.state = 'down'; p.timer = 5; p.mesh.rotation.set(-PI / 2, p.h, 0); }
    } else if (p.state === 'down') {
      p.timer -= dt; if (p.timer <= 0) { p.mesh.rotation.set(0, 0, 0); p.state = 'flee'; p.timer = 4; p.y = groundY(p.x, p.z); }
    }
    // hit by player car
    if (pc && (p.state === 'walk' || p.state === 'flee') && dd < 2.6 && Math.abs(pc.vf) > 5) {
      p.state = 'fly'; p.vx = pc.vx * .7 + rnd(-2, 2); p.vz = pc.vz * .7 + rnd(-2, 2); p.vy = 4 + Math.abs(pc.vf) * .25; p.rx = rnd(-8, 8); p.rz = rnd(-8, 8);
      addHeat(1); AU.bang(.4, 500); pc.health -= 1;
    }
    if (p.state === 'walk' && dd > 170) spawnPed(p, true);
    if (p.state === 'flee' && p.blk === blocks[0] && dd > 120) { scene.remove(p.mesh); peds.splice(i, 1); continue; }
    const vis = dd < 140; p.mesh.visible = vis;
    if (vis) {
      p.mesh.position.set(p.x, p.y, p.z);
      if (p.state === 'walk' || p.state === 'flee') { p.mesh.rotation.y = p.h; animPerson(p, p.state === 'flee' ? 6 : p.spd, dt); }
    }
  }
}
function updatePickups(dt) {
  for (const p of pickups) {
    if (!p.active) { p.t -= dt; if (p.t <= 0) placePickup(p); continue; }
    const d = Math.hypot(p.x - player.x, p.z - player.z);
    p.mesh.visible = d < 160;
    if (p.mesh.visible) { p.mesh.position.set(p.x, groundY(p.x, p.z) + 1 + Math.sin(time * 3 + p.x) * .2, p.z); p.mesh.rotation.y = time * 2 + p.z; }
    if (d < (player.car ? 3.2 : 1.8)) {
      p.active = false; p.mesh.visible = false; p.t = 45; const v = Math.round(rnd(5, 25)) * 10; addMoney(v); AU.cash(); toast('+$' + v, 1.2);
      for (let i = 0; i < 12; i++) emit(p.x, 1, p.z, { vx: rnd(-3, 3), vy: rnd(2, 6), vz: rnd(-3, 3), life: .7, s0: .5, s1: .1, r: .4, g: 1.6, b: .5, a: 1, gr: 9 });
    }
  }
}
function updateHeat(dt) {
  const near = cars.some(c => c.kind === 'police' && !c.dead && Math.hypot(c.x - player.x, c.z - player.z) < 55);
  if (heat > 0 && !near) heat = Math.max(0, heat - dt / 9);
  if (heat > 0 && near) heat = Math.max(Math.ceil(heat) - .999, heat - dt / 60);
  // busted
  const cop = cars.find(c => c.kind === 'police' && !c.dead && Math.hypot(c.x - player.x, c.z - player.z) < 7);
  if (heat > 0 && cop && Math.abs(player.speed) < 2.5) { bustTimer += dt; if (bustTimer > (player.car ? 3 : 1.6)) busted(); }
  else bustTimer = Math.max(0, bustTimer - dt);
  const stars = Math.ceil(heat);
  ui.stars.forEach((s, i) => s.classList.toggle('on', i < stars));
  const flash = Math.sin(time * 14) > 0;
  MAT.red.color.setScalar(0).r = flash ? 3 : .3; MAT.blue.color.setRGB(0, .1, flash ? .3 : 3);
  AU.siren(stars > 0 && near ? 1 : 0, time);
}
function busted() {
  bustTimer = 0; const lost = Math.round(money * .1);
  respawn(() => { addMoney(-lost); banner('Busted', '-$' + lost.toLocaleString(), true); });
}
function wasted(t, s) {
  const lost = Math.min(money, 200);
  respawn(() => { addMoney(-lost); banner(t, s + ' (-$' + lost + ')', true); });
}
function respawn(after) {
  if (busyTimer > 0) return;
  busyTimer = 2.2; ui.fade.classList.add('on');
  setTimeout(() => {
    if (mission.state !== 'idle') endMission(false, '');
    heat = 0; if (player.car) { player.car.kind = 'parked'; player.car = null; }
    for (const c of [...cars]) if (c.kind === 'police') removeCar(c);
    player.mesh.visible = true; player.x = 20 + rnd(-10, 10); player.z = HALF + 26; player.y = 0; player.vy = 0;
    after(); ui.fade.classList.remove('on');
  }, 900);
}

/* ================= minimap ================= */
const MAPW = 512, MAPMIN = -HALF - 160, MAPSZ = (HALF + 160) * 2;
const mapImg = document.createElement('canvas'); mapImg.width = mapImg.height = MAPW;
{
  const g = mapImg.getContext('2d'), k = MAPW / MAPSZ, X = x => (x - MAPMIN) * k;
  g.fillStyle = '#4f6a3a'; g.fillRect(0, 0, MAPW, MAPW);
  g.fillStyle = '#e9d3a6'; g.fillRect(0, X(BEACH0), MAPW, X(SEA) - X(BEACH0));
  g.fillStyle = '#1b6f8f'; g.fillRect(0, X(SEA), MAPW, MAPW);
  g.fillStyle = '#8a6440'; g.fillRect(X(PIER_X - PIER_W / 2), X(SEA - 22), PIER_W * k, (PIER_END - SEA + 22) * k);
  g.fillStyle = '#596070'; g.fillRect(X(-HALF - 8), X(-HALF - 8), (2 * HALF + 16) * k, (2 * HALF + 16) * k);
  for (const b of blocks) { g.fillStyle = b.park ? '#4b8a3c' : '#2a2f3c'; g.fillRect(X(b.cx - BLK / 2), X(b.cz - BLK / 2), BLK * k, BLK * k); }
  g.fillStyle = '#3c4354'; for (const b of boxes) if (b.h > 8) g.fillRect(X(b.x0), X(b.z0), (b.x1 - b.x0) * k, (b.z1 - b.z0) * k);
}
const mctx = ui.map.getContext('2d');
function drawMap() {
  const dpr = Math.min(devicePixelRatio, 2), W = ui.map.clientWidth * dpr;
  if (ui.map.width !== W) { ui.map.width = ui.map.height = W; }
  const R = W / 2, zoom = (player.car ? .9 : 1.5) * dpr * (W / dpr / 150);
  const ca = Math.cos(camYaw), sa = Math.sin(camYaw);
  const T = (x, z) => { const dx = x - player.x, dz = z - player.z; return [R + (-dx * ca + dz * sa) * zoom, R - (dx * sa + dz * ca) * zoom]; };
  mctx.setTransform(1, 0, 0, 1, 0, 0); mctx.clearRect(0, 0, W, W);
  mctx.save(); mctx.beginPath(); mctx.arc(R, R, R, 0, TAU); mctx.clip();
  const k = MAPSZ / MAPW;
  mctx.setTransform(-ca * zoom, -sa * zoom, sa * zoom, -ca * zoom, R, R);
  mctx.translate(-player.x, -player.z);
  mctx.drawImage(mapImg, MAPMIN, MAPMIN, MAPSZ, MAPSZ);
  mctx.setTransform(1, 0, 0, 1, 0, 0);
  const dot = (x, z, col, r, clampEdge) => {
    let [sx, sy] = T(x, z); const dx = sx - R, dy = sy - R, l = Math.hypot(dx, dy);
    if (l > R - 8) { if (!clampEdge) return; sx = R + dx / l * (R - 8); sy = R + dy / l * (R - 8); }
    mctx.fillStyle = col; mctx.beginPath(); mctx.arc(sx, sy, r * dpr, 0, TAU); mctx.fill();
  };
  for (const p of pickups) if (p.active) dot(p.x, p.z, '#7dff9b', 2.2);
  for (const c of cars) if (c.kind === 'police' && !c.dead) dot(c.x, c.z, Math.sin(time * 12) > 0 ? '#ff3030' : '#3060ff', 3.5, true);
  if (beam.visible) dot(mission.x, mission.z, mission.state === 'idle' ? '#ffd23d' : mission.type === 'race' ? '#2de2e6' : '#45ff7a', 5, true);
  mctx.restore();
  // player arrow
  const a = (player.car ? player.car.h : player.h) - camYaw;
  mctx.save(); mctx.translate(R, R); mctx.rotate(-a);
  mctx.fillStyle = '#fff'; mctx.strokeStyle = '#000'; mctx.lineWidth = 1.5 * dpr;
  mctx.beginPath(); mctx.moveTo(0, -8 * dpr); mctx.lineTo(6 * dpr, 7 * dpr); mctx.lineTo(0, 3 * dpr); mctx.lineTo(-6 * dpr, 7 * dpr); mctx.closePath(); mctx.fill(); mctx.stroke();
  mctx.restore();
}

/* ================= quality / post ================= */
const Q = { level: store.get('q', 2), auto: store.get('q', null) === null };
let composer = null, bloom = null, gammaPass = null;
function buildComposer() {
  if (composer || !THREE.EffectComposer) return;
  composer = new THREE.EffectComposer(renderer);
  composer.addPass(new THREE.RenderPass(scene, camera));
  bloom = new THREE.UnrealBloomPass(new THREE.Vector2(innerWidth / 2, innerHeight / 2), .55, .5, .82);
  composer.addPass(bloom);
  gammaPass = new THREE.ShaderPass({
    uniforms: { tDiffuse: { value: null } },
    vertexShader: 'varying vec2 vUv;void main(){vUv=uv;gl_Position=projectionMatrix*modelViewMatrix*vec4(position,1.);}',
    fragmentShader: 'uniform sampler2D tDiffuse;varying vec2 vUv;void main(){vec4 c=texture2D(tDiffuse,vUv);vec3 l=c.rgb;vec3 s=mix(pow(l,vec3(.41666))*1.055-vec3(.055),l*12.92,vec3(lessThanEqual(l,vec3(.0031308))));vec2 d=vUv-.5;s*=1.-dot(d,d)*.45;gl_FragColor=vec4(s,1.);}'
  });
  composer.addPass(gammaPass);
}
function applyQuality() {
  const dpr = devicePixelRatio || 1;
  const pr = [Math.min(dpr, 1) * .75, Math.min(dpr, 1.5), Math.min(dpr, 2)][Q.level];
  renderer.setPixelRatio(pr);
  const sh = Q.level > 0;
  if (renderer.shadowMap.enabled !== sh) { renderer.shadowMap.enabled = sh; scene.traverse(o => { if (o.material) [].concat(o.material).forEach(m => m.needsUpdate = true); }); }
  sun.castShadow = sh;
  const ms = Q.level === 2 ? 2048 : 1024;
  if (sun.shadow.mapSize.x !== ms) { sun.shadow.mapSize.set(ms, ms); if (sun.shadow.map) { sun.shadow.map.dispose(); sun.shadow.map = null; } }
  if (Q.level === 2) buildComposer();
  scene.fog.far = [520, 700, 820][Q.level];
  camera.far = 1500; camera.updateProjectionMatrix();
  document.querySelectorAll('#qual button').forEach(b => b.classList.toggle('on', +b.dataset.q === Q.level));
  resize();
}
function resize() {
  const w = innerWidth, h = innerHeight;
  renderer.setSize(w, h, false);
  camera.aspect = w / h; camera.updateProjectionMatrix();
  if (composer) { composer.setPixelRatio(renderer.getPixelRatio()); composer.setSize(w, h); }
  pUni.uH.value = h * renderer.getPixelRatio() / (2 * Math.tan(camera.fov * PI / 360));
}
addEventListener('resize', resize);

/* ================= camera ================= */
const camPos = new THREE.Vector3(), camTgt = new THREE.Vector3();
let camDist = 6, baseFov = 65;
function updateCamera(dt) {
  const c = player.car;
  let tx = player.x, ty = player.y + 1.6, tz = player.z, dist = 5.2;
  if (c) {
    ty = c.y + 1.5; dist = 8.5 + clamp(Math.abs(c.vf) * .07, 0, 3.5);
    if (time - lastLook > 1.2 && Math.abs(c.vf) > 1) { const vh = c.vf < -2 ? c.h + PI : c.h; camYaw = angLerp(camYaw, vh, damp(2.6, dt)); camPitch = lerp(camPitch, .22, damp(1.5, dt)); }
  }
  if (!started) { camYaw += dt * .06; dist = 18; ty += 4; }
  camDist = lerp(camDist, dist, damp(4, dt));
  camTgt.set(tx, ty, tz);
  const cp = Math.cos(camPitch), sp = Math.sin(camPitch);
  const want = new THREE.Vector3(tx - Math.sin(camYaw) * cp * camDist, ty + sp * camDist + .3, tz - Math.cos(camYaw) * cp * camDist);
  const t = rayBoxes(camTgt, want);
  if (t < 1) want.lerpVectors(camTgt, want, Math.max(.12, t - .05));
  want.y = Math.max(want.y, groundY(want.x, want.z) + .4);
  camPos.copy(want);
  if (shake > 0) { camPos.x += rnd(-1, 1) * shake * .4; camPos.y += rnd(-1, 1) * shake * .4; shake = Math.max(0, shake - dt * 1.8); }
  camera.position.copy(camPos); camera.lookAt(camTgt);
  const portrait = innerHeight > innerWidth;
  const fov = (portrait ? 78 : baseFov) + (c ? clamp(Math.abs(c.vf) / c.spec.max, 0, 1) * 14 : 0);
  if (Math.abs(camera.fov - fov) > .05) { camera.fov = lerp(camera.fov, fov, damp(3, dt)); camera.updateProjectionMatrix(); pUni.uH.value = innerHeight * renderer.getPixelRatio() / (2 * Math.tan(camera.fov * PI / 360)); }
  sky.position.copy(camera.position);
}

/* ================= HUD ================= */
let hudT = 0;
function updateHud(dt) {
  hudT -= dt; toastT -= dt; bannerT -= dt;
  if (toastT <= 0) ui.toast.classList.remove('on');
  if (bannerT <= 0) ui.banner.classList.remove('on');
  drawMap();
  if (hudT > 0) return; hudT = .1;
  setTxt('money', ui.money, '$' + money.toLocaleString());
  const hh = Math.floor(gameHour), mm = Math.floor((gameHour - hh) * 60);
  setTxt('clock', ui.clock, String(hh).padStart(2, '0') + ':' + String(mm).padStart(2, '0'));
  const c = player.car;
  ui.speed.classList.toggle('on', !!c);
  if (c) { setTxt('sp', ui.sp, String(Math.round(Math.abs(c.vf) * 3.6))); ui.hp.style.width = c.health + '%'; ui.hp.style.background = c.health > 50 ? '#7dff9b' : c.health > 25 ? '#ffd23d' : '#ff4b4b'; }
  setTxt('bE', ui.bE, c ? 'Exit' : 'Enter');
  setTxt('bJ', ui.bJ, c ? 'Drift' : 'Jump');
  ui.bE.classList.toggle('near', !c && !!nearestCar(5.5));
}

/* ================= world setup ================= */
// parked cars
const start = makeCar('sport', '#ff3d8b'); start.x = 27; start.z = HALF + 24; start.h = PI / 2; start.y = 0;
const start2 = makeCar('suv', '#f2f2f2'); start2.x = 42; start2.z = HALF + 21; start2.h = PI / 2;
for (const s of parkSpots) { const c = makeCar(pick(['sedan', 'suv', 'sport', 'sedan'])); c.x = s.x; c.z = s.z; c.h = s.h; c.y = .3; }
for (let i = 0; i < 18; i++) { const c = makeCar(pick(['sedan', 'sedan', 'suv', 'taxi', 'sport'])); if (!placeTraffic(c, false)) removeCar(c); }
cars.forEach(c => carVisual(c, 0));
for (let i = 0; i < 30; i++) addPed();
newMissionMarker();
player.mesh.position.set(player.x, 0, player.z);
updateSky(0, player);

/* ================= main loop ================= */
let lastT = performance.now(), fpsAcc = 0, fpsN = 0, fpsCheck = 0;
function frame(now) {
  requestAnimationFrame(frame);
  let dt = Math.min((now - lastT) / 1000, .05); lastT = now;
  if (document.hidden) return;
  if (started && !paused) {
    time += dt; busyTimer -= dt;
    const inp = readInput();
    if (busyTimer > 0) { inp.mx = inp.my = 0; inp.jump = false; }
    updatePlayer(dt, inp);
    updateCars(dt);
    carPairs(dt);
    updatePeds(dt);
    updatePickups(dt);
    updateHeat(dt);
    updateMission(dt);
    updateHud(dt);
    // auto quality
    if (Q.auto && fpsCheck < 8) {
      fpsCheck += dt; fpsAcc += dt; fpsN++;
      if (fpsAcc > 2.5) { const fps = fpsN / fpsAcc; fpsAcc = 0; fpsN = 0; if (fps < 34 && Q.level > 0) { Q.level--; applyQuality(); toast('Graphics set to ' + ['Low', 'Medium', 'High'][Q.level], 2); } }
    }
  } else if (!started) { time += dt; updateCars(dt * .6); updatePeds(dt * .6); }
  if (!paused || !started) {
    updateSky(started ? dt : dt * .2, player);
    MAT.water.normalMap.offset.set(time * .006, time * .011);
    MAT.foam.material.opacity = .4 + Math.sin(time * 1.3) * .15;
    wheel.rotation.z = time * .08; wheel.cabins.forEach(c => c.rotation.z = -wheel.rotation.z);
    updateParts(dt);
  }
  updateCamera(dt);
  if (composer && Q.level === 2) composer.render(); else renderer.render(scene, camera);
}

/* ================= menu ================= */
function setPause(v) {
  paused = v; $('#menu').hidden = !v; $('#hud').hidden = v;
  $('#play').textContent = started ? 'Resume' : 'Play';
  if (AU.ctx) v ? AU.ctx.suspend() : AU.ctx.resume();
}
$('#play').addEventListener('click', () => {
  AU.init(); if (AU.ctx && AU.ctx.state === 'suspended') AU.ctx.resume();
  if (!started) { started = true; camYaw = player.h + PI; camYaw = PI * .5; camPitch = .3; toast('Take the pink car — press Enter', 4); }
  setPause(false);
});
$('#bP').addEventListener('click', () => setPause(true));
document.querySelectorAll('#qual button').forEach(b => b.addEventListener('click', () => { Q.level = +b.dataset.q; Q.auto = false; store.set('q', Q.level); applyQuality(); }));
const sndBtn = $('#snd');
const sndUI = () => { sndBtn.textContent = AU.on ? 'On' : 'Off'; sndBtn.classList.toggle('on', AU.on); };
sndBtn.addEventListener('click', () => { AU.setOn(!AU.on); sndUI(); }); sndUI();
$('#fs').addEventListener('click', () => {
  const d = document.documentElement;
  try { if (document.fullscreenElement) document.exitFullscreen(); else (d.requestFullscreen || d.webkitRequestFullscreen).call(d).then(() => screen.orientation && screen.orientation.lock && screen.orientation.lock('landscape').catch(() => { })).catch(() => { }); } catch (e) { }
});
document.addEventListener('visibilitychange', () => { if (document.hidden && started && !paused) setPause(true); });

applyQuality();
$('#load').textContent = 'City ready. Cash: $' + money.toLocaleString();
$('#play').disabled = false;
requestAnimationFrame(frame);
}
