/**
 * The studio's Design panel (app/reports/partials/studio/inspect-design): the report's PDF design, saved as it's picked.
 * Paints the accent swatches from the shared palettes, draws each pattern tile as this report's own variation (its
 * seed, its accent) and previews of the cover and a section page, all with the PDF's own pattern code, so what's shown
 * is what downloads; Shuffle picks a new seed. Each change posts the whole look (ReportEditorController@updateLook); the
 * panel isn't reloaded, and a failed save is toasted.
 */
import { AREA, patternShapes } from "./pdf/patterns.js";
import { accentRamp } from "./pdf/theme.js";
import { PALETTES } from "../surveyjs/palettes.js";

/** The page's size, as the PDF draws it. */
const W = 1280;
const H = 720;

/** How long the panel waits after a change before saving it (a colour dragged across the picker settles first). */
const SAVE_DELAY = 300;

/** The look the form holds now. */
function lookOf(form) {
  const value = (name) => form.querySelector(`[name="${name}"]:checked`)?.value;
  return {
    palette: value("palette") || "surveyr",
    color: form.querySelector("[data-look-colour]").value,
    pattern: value("pattern") || "none",
    seed: Number(form.querySelector("[data-look-seed]").value) >>> 0,
    pages: form.querySelector('[name="pages"]').checked,
  };
}

/** Text safe inside SVG markup. */
const escape = (text) => String(text).replace(/[&<>"]/g, (char) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" })[char]);

/** A whole page as SVG, scaled to its box. */
const page = (content) => `<svg viewBox="0 0 ${W} ${H}" xmlns="http://www.w3.org/2000/svg" role="presentation">${content}</svg>`;

/** The cover: the pattern on the right, the accent's bar and the report's title on the left (pdf/render.js cover). */
function coverPreview(look, ramp, title) {
  const lines = String(title).split(/\s+/).reduce((out, word) => {
    const last = out.at(-1);
    if (last && (last + " " + word).length <= 20) out[out.length - 1] = `${last} ${word}`;
    else out.push(word);
    return out;
  }, []).slice(0, 3);
  return page(
    `<rect width="${W}" height="${H}" fill="#ffffff"/>`
    + `<g transform="translate(${W - AREA.width} 0)">${patternShapes(look.pattern, look.seed, ramp)}</g>`
    + `<rect x="64" y="230" width="56" height="8" fill="${ramp[2]}"/>`
    + lines.map((line, index) => `<text x="64" y="${306 + index * 62}" font-size="54" font-weight="700" fill="#141824" font-family="Nunito Sans, sans-serif">${escape(line)}</text>`).join("")
    + `<rect x="64" y="${330 + lines.length * 62}" width="380" height="14" rx="4" fill="#cbd0dd"/><rect x="64" y="624" width="200" height="12" rx="4" fill="#e3e6ed"/>`,
  );
}

/** A section page: the faint corner (pdf/render.js pageCorner), the strip, the heading and a card. */
function pagePreview(look, ramp) {
  const [, mid, accent, light, tint] = ramp;
  const corner = look.pages && look.pattern !== "none"
    ? `<defs><clipPath id="lookCorner"><circle cx="${W}" cy="0" r="300"/></clipPath></defs><g clip-path="url(#lookCorner)"><g opacity="0.6" transform="translate(${W - 300} 0) scale(0.62)">${patternShapes(look.pattern, look.seed, [light, light, light, tint, tint], "#f5f7fa")}</g></g>`
    : "";
  const bars = [0.9, 0.62, 0.5, 0.38, 0.3].map((share, index) => `<rect x="600" y="${210 + index * 76}" width="${Math.round(540 * share)}" height="40" rx="4" fill="${accent}"/>`).join("");
  return page(
    `<rect width="${W}" height="${H}" fill="#f5f7fa"/>${corner}<rect width="${W}" height="8" fill="${accent}"/>`
    + `<text x="64" y="96" font-size="52" font-weight="700" fill="${accent}" font-family="Nunito Sans, sans-serif">01</text>`
    + `<rect x="150" y="62" width="300" height="34" rx="6" fill="#141824"/>`
    + `<rect x="64" y="150" width="420" height="14" rx="4" fill="#cbd0dd"/><rect x="64" y="182" width="380" height="14" rx="4" fill="#cbd0dd"/><rect x="164" y="212" width="80" height="22" rx="4" fill="${tint}"/>`
    + `<rect x="540" y="140" width="676" height="500" rx="8" fill="#ffffff"/>${bars}`
    + `<rect x="${W - 64 - 150}" y="672" width="150" height="30" rx="6" fill="${tint}"/><rect x="${W - 64 - 120}" y="682" width="90" height="10" rx="3" fill="${mid}"/>`,
  );
}

/** Brings one Design panel in line with its form: swatches, tiles, previews and the accent's name. */
function paint(form, title) {
  const look = lookOf(form);
  const ramp = accentRamp(look);
  form.querySelectorAll("[data-look-swatch]").forEach((swatch) => {
    const key = swatch.dataset.lookSwatch;
    swatch.style.background = key === "custom" ? form.querySelector("[data-look-colour]").value : PALETTES[key]?.ramp[2];
  });
  form.querySelectorAll("[data-look-tile]").forEach((tile) => {
    tile.innerHTML = page(`<rect width="${W}" height="${H}" fill="#ffffff"/><g transform="scale(${W / AREA.width})">${patternShapes(tile.dataset.lookTile, look.seed, ramp)}</g>`);
  });
  form.querySelector('[data-look-preview="cover"]').innerHTML = coverPreview(look, ramp, title);
  form.querySelector('[data-look-preview="page"]').innerHTML = pagePreview(look, ramp);
  const checked = form.querySelector('[name="palette"]:checked');
  form.querySelector("[data-look-accent-name]").textContent = checked?.closest("label")?.dataset.pcTooltip || "";
}

/**
 * Sets up the Design panel inside `scope` (the page, or the panes the studio has just swapped in).
 *
 * @param {Element|Document} scope
 * @param {{ title: string, failed: string }} options the report's title, and the message a failed save shows
 */
export function designPanel(scope, { title, failed }) {
  const form = scope.querySelector("[data-report-look]");
  if (!form || form.dataset.lookReady) return;
  form.dataset.lookReady = "1";
  const token = document.querySelector('meta[name="csrf-token"]')?.content;
  let timer;

  const save = () => {
    clearTimeout(timer);
    timer = setTimeout(async () => {
      const look = lookOf(form);
      try {
        const response = await fetch(form.action, {
          method: "POST",
          headers: { "Content-Type": "application/json", Accept: "application/json", "X-Requested-With": "XMLHttpRequest", "X-CSRF-TOKEN": token },
          body: JSON.stringify({ ...look, color: look.palette === "custom" ? look.color : null, pages: look.pages ? 1 : 0 }),
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok || data.success === false) throw new Error(data.message || failed);
      } catch (error) {
        window.toast?.error({ message: error.message || failed });
      }
    }, SAVE_DELAY);
  };

  // the custom circle: a click picks it (with the colour it holds) and opens its picker; picking a colour keeps it picked
  const custom = form.querySelector('[name="palette"][value="custom"]');
  form.querySelector("[data-look-colour]").addEventListener("click", () => {
    if (custom.checked) return;
    custom.checked = true;
    form.dispatchEvent(new Event("change"));
  });
  form.querySelector("[data-look-colour]").addEventListener("input", () => {
    custom.checked = true;
  });
  form.querySelector("[data-look-shuffle]").addEventListener("click", () => {
    // 31 bits: the server keeps seeds to what 32-bit PHP holds as an integer (Look::MAX_SEED)
    form.querySelector("[data-look-seed]").value = String(crypto.getRandomValues(new Uint32Array(1))[0] >>> 1);
    form.dispatchEvent(new Event("change"));
  });
  form.addEventListener("change", () => {
    paint(form, title);
    save();
  });
  form.querySelector("[data-look-colour]").addEventListener("input", () => paint(form, title));
  form.addEventListener("submit", (event) => event.preventDefault());

  paint(form, title);
}
