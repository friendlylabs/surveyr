/**
 * The PDF's look: a 16:9 page, its margins and type, and the app's light palette (app.css @theme: the PDF is always
 * light, whatever theme the reader has on), its brand colours following the report's accent (applyAccent). Every length
 * is in PDF points; the page is drawn at 1280 × 720.
 */
import { PALETTES, rampFrom, rgb } from "../../surveyjs/palettes.js";

export const PAGE = { width: 1280, height: 720 };

/** The space between the page's edges and its content, the header band and the footer line. */
export const MARGIN = 64;
export const HEADER_BASELINE = 76;
export const BODY_TOP = 120;
export const BODY_BOTTOM = 650;
export const FOOTER_BASELINE = 690;
export const BODY_WIDTH = PAGE.width - 2 * MARGIN;
export const BODY_HEIGHT = BODY_BOTTOM - BODY_TOP;

/** The space between cards, and between the text and what follows it. */
export const GAP = 24;

/** The family the fonts are registered under (index.js), in the PDF and in the charts' SVG alike. */
export const FONT = "Nunito Sans";
export const FONT_SEMIBOLD = "Nunito Sans SemiBold";

/** Body text: its size, line height, the gap between paragraphs, and the widest a line runs. */
export const TEXT = { size: 16, line: 26, paragraphGap: 12, maxWidth: 820 };

/** The app's light tokens the PDF draws with, by token name (as chart options name them) and by role. */
export const TOKENS = {
  "--color-pc-chart-1": "#19b394",
  "--color-pc-chart-2": "#eda100",
  "--color-pc-chart-3": "#e87ba4",
  "--color-pc-chart-4": "#008300",
  "--color-pc-chart-5": "#6250d6",
  "--color-pc-chart-6": "#e34948",
  "--color-pc-chart-7": "#2a78d6",
  "--color-pc-chart-8": "#eb6834",
  "--color-pc-brand": "#19b394",
  "--color-pc-brand-soft": "#dbf4ee",
  "--color-pc-brand-ink": "#079578",
  "--color-pc-on-brand": "#ffffff",
  "--color-pc-ink": "#141824",
  "--color-pc-text": "#31374a",
  "--color-pc-text-2": "#3e465b",
  "--color-pc-muted": "#6e7891",
  "--color-pc-muted-2": "#9fa6bc",
  "--color-pc-muted-3": "#cbd0dd",
  "--color-pc-border-soft": "#e3e6ed",
  "--color-pc-border-faint": "#eff2f6",
  "--color-pc-surface-alt": "#f5f7fa",
};

export const COLOR = {
  ink: TOKENS["--color-pc-ink"],
  text: TOKENS["--color-pc-text"],
  text2: TOKENS["--color-pc-text-2"],
  muted: TOKENS["--color-pc-muted"],
  muted2: TOKENS["--color-pc-muted-2"],
  border: TOKENS["--color-pc-border-soft"],
  faint: TOKENS["--color-pc-border-faint"],
  surfaceAlt: TOKENS["--color-pc-surface-alt"],
  brand: TOKENS["--color-pc-brand"],
  brandSoft: TOKENS["--color-pc-brand-soft"],
  brandInk: TOKENS["--color-pc-brand-ink"],
  // the PDF's own shades of the accent (applyAccent sets them from the report's): the contents' deep panel and its
  // rules, and a light shade
  deep: "#0e3b32",
  deepRule: "#2c4a42",
  brandMid: "#7fd8c3",
  white: "#ffffff",
};

/** Categorical series colours, in the charts' order (analytics PALETTE). */
export const PALETTE = [1, 2, 3, 4, 5, 6, 7, 8].map((step) => TOKENS[`--color-pc-chart-${step}`]);

/** One colour part way to another (0 keeps the first, 1 gives the second). */
function mix(from, to, amount) {
  const [a, b] = [rgb(from), rgb(to)];
  return `#${a.map((value, index) => Math.round(value + (b[index] - value) * amount).toString(16).padStart(2, "0")).join("")}`;
}

/** A look's accent ramp (App\Support\Reports\Look): its palette's, or one worked out around its custom colour. */
export function accentRamp(look) {
  return look?.palette === "custom" && look.color ? rampFrom(look.color) : (PALETTES[look?.palette] || PALETTES.surveyr).ramp;
}

/**
 * Points the PDF's brand colours at the report's accent ramp (ink, mid, accent, light, tint; Look in
 * App\Support\Reports): the strip, the numbers and the first chart colour take the accent, the chips and the page pill
 * its tint with its mid as their text, the contents panel its ink. Set once at the start of each export, before
 * anything is drawn.
 *
 * @param {string[]} ramp
 */
export function applyAccent(ramp) {
  const [ink, mid, accent, light, tint] = ramp;
  Object.assign(COLOR, { brand: accent, brandInk: mid, brandSoft: tint, brandMid: light, deep: ink, deepRule: mix(ink, light, 0.2) });
  Object.assign(TOKENS, { "--color-pc-brand": accent, "--color-pc-brand-ink": mid, "--color-pc-brand-soft": tint, "--color-pc-chart-1": accent });
  PALETTE[0] = accent;
}

/** Options with every "--color-…" string swapped for its light value (charts/index.js resolveTokens, light only). */
export function resolveTokens(value) {
  if (typeof value === "string") return value.startsWith("--color-") ? TOKENS[value] || COLOR.brand : value;
  if (Array.isArray(value)) return value.map(resolveTokens);
  if (value && typeof value === "object" && Object.getPrototypeOf(value) === Object.prototype) {
    return Object.fromEntries(Object.entries(value).map(([key, item]) => [key, resolveTokens(item)]));
  }
  return value;
}
