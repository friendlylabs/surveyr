/**
 * The PDF cover's generative patterns: each style draws, from a seed and the accent's five-stop ramp (ink, mid,
 * accent, light, tint), plain SVG shapes into a field AREA wide and tall (the cover's right side). The same seed always
 * draws the same pattern, so a report's PDF looks the same every time it's downloaded; another seed (a report's own
 * hash, or Shuffle) draws another variation. The keys must match App\Support\Reports\Look::PATTERNS. The PDF copies the
 * SVG in as vector shapes (svg2pdf); the editor's Design panel shows it as is.
 */

/** The field every style draws into: the cover's right side, 560 × 720. */
export const AREA = { width: 560, height: 720 };

/** A 32-bit seeded generator (mulberry32): numbers in [0, 1), the same run for the same seed. */
export function seeded(seed) {
  let state = seed >>> 0;
  return () => {
    state = (state + 0x6d2b79f5) | 0;
    let t = Math.imul(state ^ (state >>> 15), 1 | state);
    t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };
}

/** Smooth 2D gradient noise in about [-0.7, 0.7], its gradients drawn from the generator. */
function noise(random) {
  const angles = Array.from({ length: 256 }, () => random() * Math.PI * 2);
  const angle = (i, j) => angles[(Math.imul(i, 374761393) ^ Math.imul(j, 668265263)) >>> 24];
  const dot = (i, j, dx, dy) => Math.cos(angle(i, j)) * dx + Math.sin(angle(i, j)) * dy;
  const ease = (t) => t * t * t * (t * (t * 6 - 15) + 10);
  return (x, y) => {
    const xi = Math.floor(x);
    const yi = Math.floor(y);
    const xf = x - xi;
    const yf = y - yi;
    const a = dot(xi, yi, xf, yf);
    const b = dot(xi + 1, yi, xf - 1, yf);
    const c = dot(xi, yi + 1, xf, yf - 1);
    const d = dot(xi + 1, yi + 1, xf - 1, yf - 1);
    const u = ease(xf);
    const v = ease(yf);
    return a + (b - a) * u + (c - a) * v + (a - b - c + d) * u * v;
  };
}

/** A coordinate to one decimal, to keep the SVG small. */
const n = (value) => (Math.round(value * 10) / 10).toString();

const { width: W, height: H } = AREA;

/** Marching squares: which cell edges (0 top, 1 right, 2 bottom, 3 left) a contour crosses, by corner case. */
const CROSSINGS = { 1: [[3, 2]], 2: [[2, 1]], 3: [[3, 1]], 4: [[0, 1]], 5: [[3, 0], [2, 1]], 6: [[0, 2]], 7: [[3, 0]], 8: [[3, 0]], 9: [[0, 2]], 10: [[0, 1], [3, 2]], 11: [[0, 1]], 12: [[3, 1]], 13: [[2, 1]], 14: [[3, 2]] };

/** A quarter circle as a polyline (no arcs: every shape stays lines and curves svg2pdf draws alike). */
function quarter(cx, cy, radius, from) {
  const points = [];
  for (let step = 0; step <= 8; step++) {
    const a = from + (step / 8) * (Math.PI / 2);
    points.push(`${n(cx + Math.cos(a) * radius)} ${n(cy + Math.sin(a) * radius)}`);
  }
  return `M${points.join(" L")}`;
}

/**
 * The styles: a label and a draw(random, ramp, ground) returning SVG markup in the AREA field; `ground` is the colour
 * behind it, which the styles that cut their shapes apart use for the cuts.
 *
 * @type {Record<string, {label: string, draw: (random: () => number, ramp: string[], ground: string) => string}>}
 */
export const PATTERNS = {
  // topographic lines: a seeded terrain traced at even heights, every fifth line the stronger
  contours: {
    label: "Contours",
    draw(random, ramp) {
      const terrain = noise(random);
      const scale = 0.0024 + random() * 0.0016;
      const [ox, oy] = [random() * 100, random() * 100];
      const step = 9;
      const cols = Math.ceil(W / step) + 1;
      const rows = Math.ceil(H / step) + 1;
      const height = [];
      let low = Infinity;
      let high = -Infinity;
      for (let j = 0; j < rows; j++) {
        height[j] = [];
        for (let i = 0; i < cols; i++) {
          const [x, y] = [i * step, j * step];
          const value = terrain(x * scale + ox, y * scale + oy) + 0.5 * terrain(x * scale * 2 + oy, y * scale * 2 + ox) + 0.22 * terrain(x * scale * 4, y * scale * 4);
          height[j][i] = value;
          low = Math.min(low, value);
          high = Math.max(high, value);
        }
      }
      const levels = 22;
      let out = "";
      for (let k = 1; k < levels; k++) {
        const level = low + ((high - low) * k) / levels;
        let d = "";
        for (let j = 0; j < rows - 1; j++) {
          for (let i = 0; i < cols - 1; i++) {
            const [tl, tr, br, bl] = [height[j][i], height[j][i + 1], height[j + 1][i + 1], height[j + 1][i]];
            const crossings = CROSSINGS[(tl > level ? 8 : 0) | (tr > level ? 4 : 0) | (br > level ? 2 : 0) | (bl > level ? 1 : 0)];
            if (!crossings) continue;
            const [x, y] = [i * step, j * step];
            const at = (a, b) => (level - a) / (b - a);
            const edge = [[x + step * at(tl, tr), y], [x + step, y + step * at(tr, br)], [x + step * at(bl, br), y + step], [x, y + step * at(tl, bl)]];
            crossings.forEach(([a, b]) => (d += `M${n(edge[a][0])} ${n(edge[a][1])}L${n(edge[b][0])} ${n(edge[b][1])}`));
          }
        }
        const major = k % 5 === 0;
        out += `<path d="${d}" fill="none" stroke="${major ? ramp[2] : ramp[3]}" stroke-width="${major ? 2.4 : 1.3}" stroke-linecap="round" stroke-opacity="${major ? 0.85 : 0.7}"/>`;
      }
      return out;
    },
  },

  // strands carried along a seeded flow field
  flow: {
    label: "Flow",
    draw(random, ramp) {
      const field = noise(random);
      const scale = 0.0022 + random() * 0.002;
      let out = "";
      for (let i = 0; i < 70; i++) {
        let [x, y] = [random() * W, random() * H];
        let d = `M${n(x)} ${n(y)}`;
        for (let k = 0; k < 60; k++) {
          const a = field(x * scale, y * scale) * 3.2;
          x += Math.cos(a) * 9;
          y += Math.sin(a) * 9;
          d += `L${n(x)} ${n(y)}`;
        }
        out += `<path d="${d}" fill="none" stroke="${random() < 0.25 ? ramp[2] : ramp[3]}" stroke-width="${n(1.5 + random() * 3)}" stroke-linecap="round" stroke-opacity="0.9"/>`;
      }
      return out;
    },
  },

  // Truchet tiles: quarter circles turned one way or the other
  tiles: {
    label: "Tiles",
    draw(random, ramp) {
      const size = 50 + Math.floor(random() * 4) * 10;
      const half = size / 2;
      let out = "";
      for (let x = 0; x < W; x += size) {
        for (let y = 0; y < H; y += size) {
          const turned = random() < 0.5;
          const colour = random() < 0.18 ? ramp[2] : ramp[3];
          const d = turned
            ? quarter(x, y, half, 0) + quarter(x + size, y + size, half, Math.PI)
            : quarter(x + size, y, half, Math.PI / 2) + quarter(x, y + size, half, -Math.PI / 2);
          out += `<path d="${d}" fill="none" stroke="${colour}" stroke-width="${n(size * 0.14)}"/>`;
        }
      }
      return out;
    },
  },

  // circles packed without touching, some filled, some rings
  circles: {
    label: "Circles",
    draw(random, ramp) {
      const placed = [];
      for (let tries = 0; tries < 2500 && placed.length < 120; tries++) {
        const [x, y] = [random() * W, random() * H];
        let room = 90;
        for (const other of placed) room = Math.min(room, Math.hypot(x - other.x, y - other.y) - other.r - 4);
        if (room > 6) placed.push({ x, y, r: room * (0.6 + random() * 0.4) });
      }
      return placed.map(({ x, y, r }) => {
        const pick = random();
        if (pick < 0.2) return `<circle cx="${n(x)}" cy="${n(y)}" r="${n(r)}" fill="${ramp[2]}"/>`;
        if (pick < 0.6) return `<circle cx="${n(x)}" cy="${n(y)}" r="${n(r)}" fill="${ramp[4]}"/>`;
        return `<circle cx="${n(x)}" cy="${n(y)}" r="${n(r - 2)}" fill="none" stroke="${ramp[3]}" stroke-width="3"/>`;
      }).join("");
    },
  },

  // the field split again and again into rounded blocks
  blocks: {
    label: "Blocks",
    draw(random, ramp) {
      const blocks = [[0, 0, W, H]];
      for (let i = 0; i < 9; i++) {
        const [x, y, w, h] = blocks.splice(Math.floor(random() * blocks.length), 1)[0];
        const across = w > h ? random() < 0.7 : random() < 0.3;
        const part = 0.3 + random() * 0.4;
        if (across) blocks.push([x, y, w * part, h], [x + w * part, y, w * (1 - part), h]);
        else blocks.push([x, y, w, h * part], [x, y + h * part, w, h * (1 - part)]);
      }
      return blocks.map(([x, y, w, h]) => {
        const pick = random();
        return `<rect x="${n(x + 5)}" y="${n(y + 5)}" width="${n(w - 10)}" height="${n(h - 10)}" rx="6" fill="${pick < 0.25 ? ramp[2] : pick < 0.5 ? ramp[3] : ramp[4]}"/>`;
      }).join("");
    },
  },

  // a grid of dots, each as large as a seeded field is high there
  halftone: {
    label: "Halftone",
    draw(random, ramp) {
      const field = noise(random);
      const scale = 0.003 + random() * 0.002;
      const offset = random() * 50;
      const gap = 20;
      let out = "";
      for (let x = gap / 2; x < W; x += gap) {
        for (let y = gap / 2; y < H; y += gap) {
          const value = Math.max(0, Math.min(1, (field(x * scale + offset, y * scale) + 0.6) / 1.2));
          const radius = value * gap * 0.48;
          if (radius > 1.2) out += `<circle cx="${x}" cy="${y}" r="${n(radius)}" fill="${value > 0.78 ? ramp[2] : ramp[3]}"/>`;
        }
      }
      return out;
    },
  },

  // wavy bands stacked like rock layers
  strata: {
    label: "Strata",
    draw(random, ramp, ground) {
      const field = noise(random);
      const scale = 0.004 + random() * 0.003;
      const bands = 7 + Math.floor(random() * 3);
      const shades = [ramp[4], ramp[3], ramp[4], ramp[2], ramp[3], ramp[4], ramp[3], ramp[2], ramp[4], ramp[3]];
      let out = "";
      for (let band = 0; band < bands; band++) {
        const base = H * (0.12 + (band * 0.8) / bands);
        let d = `M0 ${H}`;
        for (let x = 0; x <= W; x += 12) d += `L${x} ${n(base + field(x * scale, band * 0.7) * 90)}`;
        out += `<path d="${d}L${W} ${H}Z" fill="${shades[band % shades.length]}" stroke="${ground}" stroke-width="3"/>`;
      }
      return out;
    },
  },

  // sets of concentric rings dropped at seeded points
  rings: {
    label: "Rings",
    draw(random, ramp) {
      let out = "";
      const sets = 2 + Math.floor(random() * 2);
      for (let set = 0; set < sets; set++) {
        const [cx, cy] = [random() * W, random() * H];
        const step = 18 + random() * 14;
        const count = 8 + Math.floor(random() * 8);
        for (let ring = count; ring > 0; ring--) {
          const strong = ring % 4 === 0;
          out += `<circle cx="${n(cx)}" cy="${n(cy)}" r="${n(ring * step)}" fill="none" stroke="${strong ? ramp[2] : ramp[3]}" stroke-width="${strong ? 3 : 1.6}" stroke-opacity="0.85"/>`;
        }
      }
      return out;
    },
  },

  // a jittered triangle mesh, mostly pale, a few tiles in the accent
  mosaic: {
    label: "Mosaic",
    draw(random, ramp, ground) {
      const size = 96;
      const cols = Math.ceil(W / size) + 2;
      const rows = Math.ceil(H / size) + 2;
      const point = [];
      for (let j = 0; j < rows; j++) {
        point[j] = [];
        for (let i = 0; i < cols; i++) point[j][i] = [-size / 2 + i * size + (random() - 0.5) * size * 0.7, -size / 2 + j * size + (random() - 0.5) * size * 0.7];
      }
      const shade = () => {
        const pick = random();
        return pick < 0.12 ? ramp[2] : pick < 0.45 ? ramp[3] : ramp[4];
      };
      const triangle = (a, b, c) => `<path d="M${n(a[0])} ${n(a[1])}L${n(b[0])} ${n(b[1])}L${n(c[0])} ${n(c[1])}Z" fill="${shade()}" stroke="${ground}" stroke-width="3" stroke-linejoin="round"/>`;
      let out = "";
      for (let j = 0; j < rows - 1; j++) {
        for (let i = 0; i < cols - 1; i++) {
          const [a, b, c, d] = [point[j][i], point[j][i + 1], point[j + 1][i], point[j + 1][i + 1]];
          out += random() < 0.5 ? triangle(a, b, d) + triangle(a, d, c) : triangle(a, b, c) + triangle(b, d, c);
        }
      }
      return out;
    },
  },

  // scattered points, each linked to its near neighbours
  constellation: {
    label: "Constellation",
    draw(random, ramp) {
      const points = Array.from({ length: 70 }, () => [random() * W, random() * H, random()]);
      let out = "";
      for (let i = 0; i < points.length; i++) {
        for (let j = i + 1; j < points.length; j++) {
          if (Math.hypot(points[i][0] - points[j][0], points[i][1] - points[j][1]) < 120) {
            out += `<path d="M${n(points[i][0])} ${n(points[i][1])}L${n(points[j][0])} ${n(points[j][1])}" stroke="${ramp[3]}" stroke-width="1.4" stroke-opacity="0.8"/>`;
          }
        }
      }
      points.forEach(([x, y, size]) => (out += `<circle cx="${n(x)}" cy="${n(y)}" r="${size < 0.15 ? 8 : size < 0.5 ? 4.5 : 3}" fill="${size < 0.15 ? ramp[2] : ramp[3]}"/>`));
      return out;
    },
  },

  none: { label: "Blank", draw: () => "" },
};

/**
 * The style's shapes for this seed, in the AREA field. Each style mixes its own key into the seed, so one report's
 * styles differ from each other as well as from other reports'.
 */
export function patternShapes(style, seed, ramp, ground = "#ffffff") {
  const pattern = PATTERNS[style] || PATTERNS.none;
  const salt = [...style].reduce((hash, char) => Math.imul(hash ^ char.charCodeAt(0), 16777619), 2166136261);
  return pattern.draw(seeded((seed ^ salt) >>> 0), ramp, ground);
}
