// The little looping drawings of «Mira y dilo» with sentences. Each scene is a pure function of t (0 → 1, one loop)
// that returns SVG for a 400 × 400 picture. render.py turns them into animated WebP files.
const PI = Math.PI, TAU = 2 * PI, sin = Math.sin, cos = Math.cos;
const clamp = (x, a = 0, b = 1) => Math.max(a, Math.min(b, x));
const ease = x => { x = clamp(x); return x * x * (3 - 2 * x); };
const seg = (t, a, b) => ease((t - a) / (b - a));
const mix = (a, b, k) => a + (b - a) * k;
const INK = '#2b2d42', SKIN = '#f2b48c', SKIN2 = '#dd9a70', HAIR = '#4a2c2a', BLUE = '#2f6fed', JEANS = '#31456a', CORAL = '#ef5d60', SKIRT = '#6a4c93', SHOE = '#2b2d42';
const rect = (x, y, w, h, c, r = 0, o = '') => `<rect x="${x}" y="${y}" width="${w}" height="${h}" rx="${r}" fill="${c}" ${o}/>`;
const circ = (x, y, r, c, o = '') => `<circle cx="${x}" cy="${y}" r="${r}" fill="${c}" ${o}/>`;
const ell = (x, y, a, b, c, o = '') => `<ellipse cx="${x}" cy="${y}" rx="${a}" ry="${b}" fill="${c}" ${o}/>`;
const path = (d, c, o = '') => `<path d="${d}" fill="${c}" ${o}/>`;
const line = (d, c, w, o = '') => `<path d="${d}" fill="none" stroke="${c}" stroke-width="${w}" stroke-linecap="round" stroke-linejoin="round" ${o}/>`;
const limb = (p, w, c) => line('M' + p.map(q => q.join(' ')).join('L'), c, w);
const g = (tf, s, o = '') => `<g transform="${tf}" ${o}>${s}</g>`;
// Two-part limb from (x, y): angles from straight down, positive = forward (right).
const joint = (x, y, a, b, l1, l2) => { const kx = x + l1 * sin(a), ky = y + l1 * cos(a); return [[x, y], [kx, ky], [kx + l2 * sin(b), ky + l2 * cos(b)]]; };

/** Head in profile looking right (he / she). */
const profile = (x, y, she, o = {}) => {
  const hair = she
    ? path(`M${x - 34} ${y + 44}C${x - 58} ${y - 10} ${x - 40} ${y - 46} ${x} ${y - 44}C${x + 26} ${y - 44} ${x + 36} ${y - 26} ${x + 32} ${y - 12}C${x + 10} ${y - 20} ${x - 6} ${y - 14} ${x - 12} ${y + 6}C${x - 8} ${y + 26} ${x - 12} ${y + 44} ${x - 34} ${y + 44}Z`, HAIR)
    : path(`M${x - 34} ${y + 10}C${x - 46} ${y - 30} ${x - 20} ${y - 50} ${x + 8} ${y - 44}C${x + 30} ${y - 42} ${x + 38} ${y - 28} ${x + 34} ${y - 14}C${x + 12} ${y - 22} ${x - 8} ${y - 18} ${x - 14} ${y - 2}L${x - 20} ${y + 12}Z`, HAIR);
  const eye = o.closed ? line(`M${x + 10} ${y - 1}q7 6 14 0`, INK, 4) : circ(x + 17, y - 2, 4.5, INK);
  return circ(x, y, 35, SKIN) + circ(x + 35, y + 6, 6, SKIN) + circ(x - 10, y + 6, 7, SKIN2) + eye + line(`M${x + 14} ${y + 17}q8 ${o.mouth ?? 5} 15 0`, INK, 3.5) + hair;
};
/** Face to the front. */
const front = (x, y, she, o = {}) => {
  const lx = o.lookX || 0, ly = o.lookY || 0;
  const back = she ? path(`M${x - 50} ${y + 62}C${x - 66} ${y - 20} ${x - 44} ${y - 58} ${x} ${y - 58}S${x + 66} ${y - 20} ${x + 50} ${y + 62}Z`, HAIR) : '';
  const top = she
    ? path(`M${x - 44} ${y + 4}C${x - 50} ${y - 44} ${x - 20} ${y - 56} ${x} ${y - 54}S${x + 50} ${y - 44} ${x + 44} ${y + 4}C${x + 34} ${y - 22} ${x + 8} ${y - 26} ${x - 6} ${y - 28}C${x - 20} ${y - 20} ${x - 38} ${y - 18} ${x - 44} ${y + 4}Z`, HAIR)
    : path(`M${x - 43} ${y - 4}C${x - 50} ${y - 48} ${x - 20} ${y - 58} ${x} ${y - 56}S${x + 50} ${y - 48} ${x + 43} ${y - 4}C${x + 36} ${y - 24} ${x + 20} ${y - 28} ${x} ${y - 26}S${x - 36} ${y - 24} ${x - 43} ${y - 4}Z`, HAIR);
  const eye = d => o.closed ? line(`M${x + d - 8} ${y + 2}q8 7 16 0`, INK, 4.5) : circ(x + d + lx, y + 2 + ly, 5.5, INK);
  return back + circ(x - 43, y + 4, 9, SKIN2) + circ(x + 43, y + 4, 9, SKIN2) + circ(x, y, 43, SKIN) + eye(-16) + eye(16) + (o.noMouth ? '' : line(`M${x - 11} ${y + 21}q11 9 22 0`, INK, 4)) + top;
};
const cloud = (x, y, s, c = '#fff') => g(`translate(${x} ${y}) scale(${s})`, circ(-34, 6, 24, c) + circ(0, -8, 34, c) + circ(36, 4, 26, c) + rect(-52, 4, 108, 26, c, 13));
// Things that go by to the left and come back on the right without a jump: `every` px apart, `n` steps per loop.
const pass = (t, every, n, f) => { let s = ''; for (let k = -1; k < 400 / every + 2; k++) s += f(k * every - ((t * n) % 1) * every, k); return s; };

const scenes = {
  'he-is-sleeping': t => {
    const b = sin(TAU * t) * 5;
    const z = k => { const p = (t + k / 3) % 1, a = sin(PI * p); return `<text x="${150 + 46 * p + 8 * sin(TAU * p)}" y="${178 - 96 * p}" font-family="Arial Rounded MT Bold,Arial,sans-serif" font-weight="800" font-size="${24 + 26 * p}" fill="#fff" opacity="${a}">Z</text>`; };
    return rect(0, 0, 400, 400, '#27336b') + rect(236, 46, 118, 118, '#141b45', 10) + circ(306, 96, 28, '#ffe9a8') + circ(294, 88, 25, '#141b45') + circ(262, 134, 3, '#fff') + circ(332, 140, 2.5, '#fff') + rect(290, 46, 6, 118, '#3f4d94') +
      rect(0, 340, 400, 60, '#1c2554') + rect(34, 168, 20, 190, '#a8683c', 8) + rect(350, 232, 18, 126, '#a8683c', 8) + rect(44, 282, 316, 44, '#f4f1ea', 12) + rect(44, 316, 316, 20, '#a8683c', 6) +
      rect(58, 236, 104, 54, '#fff', 24) + g('rotate(-90 118 226)', front(118, 226, false, { closed: true })) +
      path(`M150 290C150 ${236 - b} 190 ${216 - b * 1.6} 236 ${220 - b * 1.4}S340 ${238 - b * .4} 362 262V320H150Z`, BLUE) + path(`M150 290C150 ${236 - b} 172 ${222 - b * 1.4} 196 ${219 - b * 1.6}L190 320H150Z`, '#dfe8ff') + z(0) + z(1) + z(2);
  },
  'she-is-drinking-coffee': t => {
    const up = seg(t, .08, .32) * (1 - seg(t, .68, .92)), cx = mix(262, 206, up), cy = mix(292, 184, up), tilt = -34 * up * seg(up, .7, 1);
    const cup = g(`translate(${cx} ${cy}) rotate(${tilt})`, line('M22 -10q22 0 18 16q-3 12 -20 10', '#fff', 8) + path('M-26 -24H26L20 24Q18 30 10 30H-10Q-18 30 -20 24Z', '#fff') + rect(-25, -8, 49, 12, '#4fb3a5') + ell(0, -24, 26, 6, '#6f4a35'));
    const steam = k => { const p = (t * 2 + k / 2) % 1; return line(`M${cx - 8 + k * 16} ${cy - 36 - 34 * p}q8 -10 0 -20t0 -18`, '#fff', 5, `opacity="${.85 * sin(PI * p) * (1 - up)}"`); };
    return rect(0, 0, 400, 400, '#ffd98e') + circ(200, 190, 150, '#ffe7b5') + rect(172, 210, 56, 60, SKIN2, 20) + front(200, 158, true, { closed: up > .85, noMouth: up > .5 }) +
      path('M96 400V318C96 268 140 246 200 246S304 268 304 318V400Z', CORAL) + path('M172 246q28 26 56 0l-6 -8h-44Z', SKIN) + limb([[112, 318], [98, 372], [170, 372]], 36, '#d94c50') +
      rect(0, 356, 400, 44, '#b9784a') + rect(0, 356, 400, 9, '#cf8d5c') + steam(0) + steam(1) + cup +
      limb([[290, 312], [mix(330, 322, up), mix(352, 300, up)], [cx + 40, cy + 10]], 34, '#d94c50') + circ(cx + 34, cy + 6, 17, SKIN);
  },
  'he-is-reading-a-book': t => {
    const look = sin(TAU * t * 2) * 6, f = seg(t, .62, .9), ang = PI * f, px = 60 * cos(ang), lift = 34 * sin(ang);
    const book = path('M200 326C176 310 146 308 118 314V236C146 230 176 232 200 248C224 232 254 230 282 236V314C254 308 224 310 200 326Z', '#c8553d') + path('M200 316C178 302 152 300 128 305V232C152 227 178 230 200 244Z', '#fffaf0') + path('M200 316C222 302 248 300 272 305V232C248 227 222 230 200 244Z', '#fffaf0') +
      [0, 1, 2, 3].map(i => line(`M142 ${250 + i * 13}q22 -3 42 5M216 ${255 + i * 13}q20 -8 42 -5`, '#b9b2a3', 3.5)).join('') + (f > 0 && f < 1 ? path(`M200 316L200 244C${200 + px * .4} ${232 - lift} ${200 + px * .8} ${230 - lift} ${200 + px * 1.2} ${232 - lift * .6}V${304 - lift * .6}C${200 + px * .8} ${302 - lift} ${200 + px * .4} ${304 - lift} 200 316Z`, '#f1ead9', 'stroke="#cfc6b2" stroke-width="2"') : '');
    return rect(0, 0, 400, 400, '#bfe3d0') + rect(40, 40, 86, 110, '#a8683c', 6) + ['#ef5d60', '#2f6fed', '#ffd166', '#6a4c93', '#4fb3a5'].map((c, i) => rect(50 + i * 14, 58 + (i % 2) * 8, 11, 82 - (i % 2) * 8, c, 2)).join('') +
      rect(330, 60, 6, 250, '#7b6b5d') + path('M296 60H370L352 14H314Z', '#ffd166') + rect(66, 176, 268, 210, '#e07a5f', 46) + rect(48, 252, 66, 140, '#c9654b', 30) + rect(286, 252, 66, 140, '#c9654b', 30) + rect(174, 180, 52, 50, SKIN2, 18) + path('M108 400V282C108 236 146 214 200 214S292 236 292 282V400Z', BLUE) + front(200, 136, false, { lookX: look, lookY: 7 }) +
      limb([[118, 290], [104, 350], [132, 306]], 34, '#245ac4') + limb([[282, 290], [296, 350], [268, 306]], 34, '#245ac4') + book + circ(130, 298, 17, SKIN) + circ(270, 298, 17, SKIN);
  },
  'she-is-opening-the-door': t => {
    // Opens, stays open, and starts again behind a short fade (closing it would be another sentence).
    const o = seg(t, .12, .68), w = mix(134, 34, o), sk = 34 * o, x0 = 356, hx = x0 - w + 14 * (1 - o * .5), hy = 226 + sk * .55, fade = Math.max(1 - clamp(t / .07), clamp((t - .93) / .07));
    const lean = -10 * o, sx = 128 + lean;
    return rect(0, 0, 400, 400, '#f6cbb7') + rect(0, 346, 400, 54, '#c98f72') + rect(208, 68, 162, 284, '#fff', 4) + rect(222, 82, 134, 264, '#8fd3f4') + rect(222, 268, 134, 78, '#7bc47f') + circ(322, 124, 20, '#ffe08a') + path(`M222 346h134l-30 54H${150}Z`, '#fff3c4', `opacity="${.5 * o}"`) +
      path(`M${x0} 82L${x0 - w} ${82 - sk * .3}V${346 + sk}L${x0} 346Z`, '#4fb3a5') + path(`M${x0 - w * .16} ${108}L${x0 - w * .84} ${108 - sk * .22}V${196 + sk * .3}L${x0 - w * .16} 196Z`, '#3f978b') + path(`M${x0 - w * .16} 236L${x0 - w * .84} ${236 + sk * .5}V${322 + sk * .8}L${x0 - w * .16} 322Z`, '#3f978b') + circ(hx, hy, 8, '#ffd166') +
      limb([[sx - 14, 276], [112, 322], [108, 366]], 24, SKIN2) + limb([[sx + 14, 276], [146, 322], [146, 368]], 24, SKIN) + line('M104 372h22M142 374h24', SHOE, 16) +
      path(`M${sx - 30} 178Q${sx} 164 ${sx + 30} 178L${sx + 24} 236L${sx + 46} 306H${sx - 46}L${sx - 24} 236Z`, CORAL) + limb([[sx - 22, 190], [sx - 44, 236], [sx - 30, 276]], 20, '#d94c50') + rect(sx - 11, 146, 24, 30, SKIN2, 10) + profile(sx, 116, true) +
      limb([[sx + 20, 192], [mix(180, 190, o), mix(236, 256, o)], [hx - 6, hy]], 20, CORAL) + circ(hx - 6, hy, 12, SKIN) + rect(0, 0, 400, 400, '#f6cbb7', 0, `opacity="${fade}"`);
  },
  'he-is-walking': t => {
    const p = TAU * t * 3, y = 6 * Math.abs(sin(p)) - 4, hx = 200, hy = 236 - y;
    const leg = (f, c) => { const a = .56 * sin(f), k = .25 + .75 * clamp(cos(f)); const q = joint(hx, hy, a, a - k, 58, 58); return limb(q, 28, c) + line(`M${q[2][0] - 2} ${q[2][1] + 8}l22 0`, SHOE, 17); };
    const arm = (f, c) => { const a = .6 * sin(f), q = joint(hx, 160 - y, a, a + .5, 42, 40); return limb(q, 21, c) + circ(q[2][0], q[2][1], 11, SKIN); };
    return rect(0, 0, 400, 400, '#a9def9') + circ(330, 70, 32, '#ffe08a') + pass(t, 400, 1, (x, k) => cloud(x + 120, 84, .9)) + pass(t, 200, 3, (x, k) => rect(x + 44, 204, 16, 140, '#8a5a3b', 6) + circ(x + 52, 176, 52, '#5fae6b') + circ(x + 30, 200, 34, '#6fbd7a')) +
      rect(0, 330, 400, 70, '#d8d3c8') + rect(0, 330, 400, 10, '#7bc47f') + pass(t, 100, 6, x => rect(x + 10, 376, 52, 7, '#b9b2a3', 3)) + arm(p + PI, '#245ac4') + leg(p + PI, '#263654') + leg(p, JEANS) + rect(176, 142 - y, 48, 106, BLUE, 22) + rect(190, 122 - y, 24, 30, SKIN2, 10) + profile(202, 94 - y, false) + arm(p, '#3f7bf2');
  },
  'the-dog-is-running': t => {
    const p = TAU * t * 5, y = 12 * sin(p), rot = 5 * sin(p + 1), D = '#c98042', D2 = '#a9662f';
    const leg = (x, f, c) => { const a = .95 * sin(f), q = joint(x, 226, a, a - .3 - .8 * clamp(cos(f)), 40, 44); return limb(q, 19, c); };
    const dog = leg(132, p + .5, D2) + leg(250, p + PI + .4, D2) + line(`M116 190Q78 ${176 + 14 * sin(p * 2)} 64 ${140 + 18 * sin(p * 2)}`, D, 18) + path('M104 200C104 162 150 158 200 164S286 158 286 200S250 242 198 236S104 244 104 200Z', D) + ell(196, 224, 66, 14, '#efc79a') + leg(144, p, D) + leg(262, p + PI, D) +
      g(`rotate(${-6 + 4 * sin(p)} 280 170)`, path('M252 196L270 130L316 150L300 206Z', D) + ell(304, 142, 38, 33, D) + ell(338, 154, 25, 17, '#efc79a') + circ(359, 148, 8, INK) + circ(314, 134, 5.5, INK) + path(`M330 168q12 22 22 ${14 + 5 * sin(p)}q6 -8 0 -18Z`, '#ff7b89') + g(`rotate(${24 + 18 * sin(p)} 286 122)`, ell(270, 134, 15, 30, D2)) + line('M262 186L296 202', '#ef5d60', 11));
    const dust = k => { const q = (t * 5 + k / 3) % 1; return circ(98 - 70 * q, 322 - 22 * q, 7 + 12 * q, '#fff', `opacity="${.8 * (1 - q)}"`); };
    return rect(0, 0, 400, 400, '#a9def9') + circ(70, 66, 30, '#ffe08a') + pass(t, 400, 1, x => cloud(x + 250, 74, .9)) + pass(t, 200, 5, x => circ(x + 60, 292, 58, '#6fbd7a') + circ(x + 130, 304, 44, '#5fae6b')) + rect(0, 296, 400, 104, '#8fd18a') + pass(t, 80, 12, (x, k) => line(`M${x + 20} 366l-6 -16M${x + 26} 366l2 -20M${x + 32} 366l8 -14`, '#5fae6b', 5)) + ell(198, 326, 100, 10, '#6fbd7a') + dust(0) + dust(1) + dust(2) + g(`translate(0 ${y + 6}) rotate(${rot} 200 200)`, dog);
  },
  'the-cat-is-eating': t => {
    const b = .5 - .5 * cos(TAU * t * 3), d = 12 * b, C = '#8d8fa8', C2 = '#74768f', tail = 16 * sin(TAU * t);
    const ear = (x, s) => path(`M${x - 20 * s} ${198 + d}L${x - 6 * s} ${156 + d}L${x + 20 * s} ${184 + d}Z`, C) + path(`M${x - 11 * s} ${190 + d}L${x - 4 * s} ${169 + d}L${x + 9 * s} ${184 + d}Z`, '#f5a9b8');
    const crumb = k => { const q = (t * 3 + k / 4) % 1, s = k % 2 ? 1 : -1; return circ(200 + s * (24 + 40 * q), 292 - 40 * sin(PI * q) + 20 * q, 4, '#b5713c', `opacity="${1 - q}"`); };
    return rect(0, 0, 400, 400, '#fbe3c0') + rect(0, 300, 400, 100, '#e9b77e') + [0, 1, 2, 3].map(i => rect(i * 110 - 8, 300, 5, 100, '#dba468')).join('') + line(`M286 270C340 262 ${352 + tail} 200 ${322 + tail} 146`, C2, 24) + path('M112 330C104 210 150 150 200 150S296 210 288 330Z', C) + [0, 1, 2].map(i => line(`M${262 - i * 6} ${196 + i * 24}q18 4 ${22 + i * 2} 14`, C2, 9)).join('') + ell(136, 326, 30, 16, '#fff') + ell(264, 326, 30, 16, '#fff') +
      ear(154, 1) + ear(246, -1) + ell(200, 226 + d, 66, 54, C) + ell(200, 250 + d, 34, 26, '#fff') + line(`M168 ${222 + d}q9 8 18 0M214 ${222 + d}q9 8 18 0`, INK, 5) + path(`M192 ${238 + d}h16l-8 9Z`, '#f5788d') + line(`M150 ${246 + d}l-36 -6M150 ${254 + d}l-36 6M250 ${246 + d}l36 -6M250 ${254 + d}l36 6`, '#fff', 3) + line(`M186 ${180 + d}v14M200 ${176 + d}v16M214 ${180 + d}v14`, C2, 7) +
      [160, 180, 200, 220, 240].map((x, i) => circ(x, 296 - (i % 2) * 5, 13, i % 2 ? '#c98042' : '#b5713c')).join('') + crumb(0) + crumb(1) + crumb(2) + crumb(3) + path('M122 298H278L258 356Q256 362 248 362H152Q144 362 142 356Z', '#ef5d60') + rect(118, 292, 164, 14, '#ff7b7e', 7) + g('translate(200 334)', ell(-3, 0, 19, 10, '#fff') + path('M14 0l16 -10v20Z', '#fff') + circ(-11, -2, 2.5, '#ef5d60'));
  },
  'the-bird-is-flying': t => {
    const p = TAU * t * 4, w = sin(p), y = -9 * cos(p) + 8 * sin(TAU * t), B = '#ffb703', B2 = '#fb8500';
    const wing = (c, k, dx) => { const h = 128 * w * k; return path(`M${166 + dx} 196C${150 + dx} ${196 - h * .6} ${116 + dx} ${196 - h * 1.05} ${84 + dx} ${198 - h}C${112 + dx} ${206 - h * .7} ${150 + dx} ${222 - h * .1} ${226 + dx} 204Z`, c); };
    return rect(0, 0, 400, 400, '#8fd3f4') + circ(330, 66, 34, '#ffe08a') + pass(t, 400, 1, x => cloud(x + 90, 92, 1.1) + cloud(x + 290, 316, .9)) + pass(t, 400, 2, x => cloud(x + 230, 356, 1.4, '#e8f7ff')) + g(`translate(6 ${y})`, wing(B2, .85, 26) + path('M104 214L48 190L58 218L40 238L108 232Z', B2) + path('M92 218C104 176 170 164 226 168C262 170 292 178 292 206S250 256 190 252S96 246 92 218Z', B) + path('M150 246C190 262 250 250 276 226C250 226 190 226 150 246Z', '#ffe5a5') + circ(266, 182, 36, B) + path('M296 172L336 186L296 200Z', '#e85d04') + circ(276, 174, 9, '#fff') + circ(279, 174, 5, INK) + wing('#ff9e1b', 1, 0));
  },
  'the-car-is-stopping': t => {
    const go = 1 - Math.pow(1 - clamp(t / .62), 2.4), x = mix(-270, 34, go), on = t > .1 && t < .94, fade = clamp((t - .93) / .07), dip = t < .62 ? 5 * clamp((t - .15) / .3) : 5 * cos((t - .62) * 40) * Math.exp(-(t - .62) * 16), turn = go * 900;
    const wheel = wx => g(`translate(${wx} 306)`, circ(0, 0, 31, INK) + g(`rotate(${turn})`, circ(0, 0, 17, '#d9dde8') + rect(-3, -16, 6, 32, '#8d99ae') + rect(-16, -3, 32, 6, '#8d99ae')));
    const mark = k => line(`M${x - 14 - k * 16} ${236 + k * 22}h${-44 * (1 - go)}`, '#fff', 6, `opacity="${clamp((1 - go) * 2)}"`);
    const lamp = (y, c, a) => circ(346, y, 15, a ? c : '#4a4e69');
    return rect(0, 0, 400, 400, '#cdb4f0') + [[10, 120, 70], [90, 80, 60], [160, 140, 80], [250, 96, 56]].map(([a, h, w]) => rect(a, 292 - h * 1.3, w, h * 1.3, '#b79ae3', 4)).join('') + rect(0, 286, 400, 114, '#5c6078') + rect(0, 280, 400, 12, '#d8d3c8') + [0, 1, 2, 3].map(i => rect(i * 110 + 6, 362, 64, 9, '#fff', 4)).join('') + rect(312, 292, 14, 108, '#fff') +
      rect(341, 150, 10, 142, INK) + rect(322, 44, 48, 122, INK, 12) + (t > .06 ? circ(346, 68, 24, '#ff4d4d', 'opacity=".35"') : '') + lamp(68, '#ff4d4d', true) + lamp(105, '#ffd166', false) + lamp(142, '#5fd38d', false) +
      mark(0) + mark(1) + mark(2) + g(`rotate(${dip * .5} ${x + 200} 306)`, (on ? circ(x + 6, 254, 30, '#ff3b3b', 'opacity=".45"') : '') + path(`M${x + 4} 296V252Q${x + 6} 232 ${x + 34} 228L${x + 66} 186Q${x + 74} 174 ${x + 90} 174H${x + 160}Q${x + 174} 174 ${x + 184} 186L${x + 212} 224L${x + 254} 234Q${x + 272} 240 ${x + 272} 262V296Q${x + 272} 304 ${x + 262} 304H${x + 14}Q${x + 4} 304 ${x + 4} 296Z`, '#2f6fed') + path(`M${x + 56} 226L${x + 80} 192Q${x + 84} 188 ${x + 92} 188H${x + 122}V226Z`, '#d6ecff') + path(`M${x + 134} 188H${x + 158}Q${x + 166} 188 ${x + 172} 194L${x + 194} 226H${x + 134}Z`, '#d6ecff') + rect(x + 132, 242, 22, 6, '#1d4fc0', 3) + rect(x + 2, 242, 14, 26, on ? '#ff3b3b' : '#a4161a', 5) + rect(x + 258, 246, 15, 18, '#ffe9a8', 5)) + wheel(x + 66) + wheel(x + 212) + rect(0, 0, 400, 400, '#cdb4f0', 0, `opacity="${Math.max(fade, 1 - clamp(t / .04))}"`);
  },
  'it-is-raining': t => {
    let drops = '', rings = '';
    for (let i = 0; i < 26; i++) { const q = (t * 4 + (i * .618) % 1) % 1, x = (i * 61) % 390 + 8, y = 132 + 230 * q; drops += line(`M${x - q * 14} ${y}l-6 24`, '#4d96ff', 6, `opacity="${clamp(q * 8) * clamp((1 - q) * 8)}"`); }
    for (let i = 0; i < 7; i++) { const q = (t * 4 + i * .37) % 1; rings += ell(40 + ((i * 97) % 330), 362 + (i % 3) * 11, 6 + 24 * q, 2 + 6 * q, 'none', `stroke="#fff" stroke-width="3" opacity="${1 - q}"`); }
    const s = 5 * sin(TAU * t);
    return rect(0, 0, 400, 400, '#9fb3c8') + rect(0, 342, 400, 58, '#6f88a3') + ell(200, 374, 170, 20, '#8fb8de') + rect(134, 226, 132, 122, '#f6cbb7', 4) + path('M116 232L200 164L284 232Z', '#c8553d') + rect(184, 284, 34, 64, '#8a5a3b', 4) + rect(148, 250, 28, 28, '#ffe9a8', 3) + rect(226, 250, 28, 28, '#ffe9a8', 3) + drops + rings + cloud(110 + s, 84, 1.5, '#5b6b80') + cloud(290 - s, 78, 1.6, '#4a586b') + cloud(204 + s * .5, 62, 1.7, '#66778d');
  },
};
// The first frame must already show the scene: the reaction time runs from it.
const startAt = (name, d) => { const f = scenes[name]; scenes[name] = t => f((t + d) % 1); };
startAt('she-is-opening-the-door', .08);
startAt('the-car-is-stopping', .14);
if (typeof module !== 'undefined') module.exports = { scenes };
