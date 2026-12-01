/**
 * The PDF's look: a 16:9 page, its margins and type, and the app's light palette (app.css @theme: the PDF is always
 * light, whatever theme the reader has on). Every length is in PDF points; the page is drawn at 1280 × 720.
 */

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
  // the PDF's own shades of the brand: the contents' deep green panel and its rules, and a mid green for the cover's
  // pattern
  deep: "#0f2a24",
  deepRule: "#2c4a42",
  brandMid: "#8fdcc9",
  white: "#ffffff",
};

/** Categorical series colours, in the charts' order (analytics PALETTE). */
export const PALETTE = [1, 2, 3, 4, 5, 6, 7, 8].map((step) => TOKENS[`--color-pc-chart-${step}`]);

/** Options with every "--color-…" string swapped for its light value (charts/index.js resolveTokens, light only). */
export function resolveTokens(value) {
  if (typeof value === "string") return value.startsWith("--color-") ? TOKENS[value] || COLOR.brand : value;
  if (Array.isArray(value)) return value.map(resolveTokens);
  if (value && typeof value === "object" && Object.getPrototypeOf(value) === Object.prototype) {
    return Object.fromEntries(Object.entries(value).map(([key, item]) => [key, resolveTokens(item)]));
  }
  return value;
}
