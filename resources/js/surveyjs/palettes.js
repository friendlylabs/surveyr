/**
 * The accent palettes the form builder's themes (theme.js) and the reports' PDF design (reports/pdf) share, and the ramp
 * worked out around a custom colour. Kept apart from theme.js so the reports needn't load SurveyJS for them; the keys
 * must match App\Support\FormTheme::PALETTES.
 */

/** Five stops each, darkest to lightest: ink, mid, accent, light, tint. */
export const PALETTES = {
  surveyr: { label: "Surveyr", ramp: ["#0e3b32", "#13705d", "#19b394", "#7fd8c3", "#e6f7f3"] },
  crimson: { label: "Crimson", ramp: ["#5a1418", "#9b1c20", "#d4262c", "#f6888c", "#fdeeee"] },
  ember: { label: "Ember", ramp: ["#5c2c1d", "#a3532a", "#e6852f", "#fdc07f", "#fff2e6"] },
  saffron: { label: "Saffron", ramp: ["#463718", "#7a5d26", "#c99a17", "#f7e48a", "#fdf8e1"] },
  lagoon: { label: "Lagoon", ramp: ["#24464a", "#3d7e81", "#36a29c", "#a9dfe4", "#eef8fa"] },
  ocean: { label: "Ocean", ramp: ["#233a54", "#2f5f92", "#3d88c8", "#9ccaf0", "#e7f1fb"] },
  violet: { label: "Violet", ramp: ["#382160", "#5d3f9c", "#7f5fb4", "#c7aed6", "#f5e9f2"] },
  berry: { label: "Berry", ramp: ["#4a1028", "#99194c", "#d2335f", "#f6a6bf", "#fde9f1"] },
  slate: { label: "Slate", ramp: ["#1f2633", "#465264", "#5c6879", "#b9c0cc", "#f2f3f7"] },
};

/** "#rrggbb" → [r, g, b]. */
export function rgb(hex) {
  return [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16));
}

/** [h, s, l] (0–360, 0–1, 0–1) → "#rrggbb". */
function fromHsl(h, s, l) {
  const k = (n) => (n + h / 30) % 12;
  const a = s * Math.min(l, 1 - l);
  const f = (n) => l - a * Math.max(-1, Math.min(k(n) - 3, Math.min(9 - k(n), 1)));
  return "#" + [f(0), f(8), f(4)].map((x) => Math.round(x * 255).toString(16).padStart(2, "0")).join("");
}

/** "#rrggbb" → [h, s, l]. */
function toHsl(hex) {
  const [r, g, b] = rgb(hex).map((x) => x / 255);
  const max = Math.max(r, g, b);
  const min = Math.min(r, g, b);
  const l = (max + min) / 2;
  if (max === min) return [0, 0, l];
  const d = max - min;
  const s = l > 0.5 ? d / (2 - max - min) : d / (max + min);
  const h = max === r ? (g - b) / d + (g < b ? 6 : 0) : max === g ? (b - r) / d + 2 : (r - g) / d + 4;
  return [h * 60, s, l];
}

/** A five-stop ramp around one brand colour, which stays the accent. */
export function rampFrom(hex) {
  const [h, s] = toHsl(hex);
  return [fromHsl(h, s * 0.55, 0.16), fromHsl(h, s * 0.6, 0.32), hex.toLowerCase(), fromHsl(h, s * 0.75, 0.78), fromHsl(h, s * 0.6, 0.96)];
}
