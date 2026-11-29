/**
 * The install's maps (Admin › Settings › Maps, App\Support\MapSettings), shared by every Leaflet map: Geo Location
 * questions (surveyjs/geolocation/map.js), Visualize's map cards (visualize/map-draw.js) and the settings preview.
 * <x-surveyjs> puts them in <meta name="surveyr-maps">. A question's own tile address wins only when it was changed:
 * the legacy widget's built-in OpenStreetMap address counts as not set, so legacy forms follow the install.
 *
 *   const map = tilesFor(question.tileLayerUrl, question.tileLayerAttribution, { dark: true });
 *   L.tileLayer(map.tiles, { attribution: map.attribution, maxZoom: map.maxZoom });
 */

/** The legacy widget's built-in tile address (and the question setting's default). */
export const LEGACY_TILES = "https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png";

/** OpenStreetMap, for a page without the install's settings. */
const FALLBACK = {
  tiles: "https://tile.openstreetmap.org/{z}/{x}/{y}.png",
  darkTiles: null,
  attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
  maxZoom: 19,
  search: "https://nominatim.openstreetmap.org/search",
};

let settings = null;

/** The install's maps, read once from the page. */
export function mapSettings() {
  if (!settings) {
    try {
      settings = { ...FALLBACK, ...JSON.parse(document.querySelector('meta[name="surveyr-maps"]')?.content || "{}") };
    } catch {
      settings = { ...FALLBACK };
    }
  }
  return settings;
}

/**
 * The tiles a map loads: its own address and credit when it has changed ones, else the install's (its dark address
 * when `dark` and the provider has one).
 *
 * @returns {{tiles: string, attribution: string, maxZoom: number}}
 */
export function tilesFor(ownTiles, ownAttribution, { dark = false } = {}) {
  const own = typeof ownTiles === "string" ? ownTiles.trim() : "";
  if (own && own !== LEGACY_TILES) return { tiles: own, attribution: cleanAttribution(ownAttribution), maxZoom: 19 };
  const install = mapSettings();
  return {
    tiles: dark && install.darkTiles ? install.darkTiles : install.tiles,
    attribution: cleanAttribution(install.attribution),
    maxZoom: Number(install.maxZoom) || 19,
  };
}

/** The tile attribution with only its text and plain web links kept (it's written into the page). */
export function cleanAttribution(html) {
  const source = new DOMParser().parseFromString(`<div>${html || ""}</div>`, "text/html").body.firstChild;
  const out = document.createElement("span");
  const copy = (from, to) => from.childNodes.forEach((node) => {
    if (node.nodeType === Node.TEXT_NODE) {
      to.appendChild(document.createTextNode(node.textContent));
    } else if (node.nodeType === Node.ELEMENT_NODE && node.tagName === "A" && /^https?:\/\//i.test(node.getAttribute("href") || "")) {
      const link = document.createElement("a");
      link.href = node.getAttribute("href");
      link.target = "_blank";
      link.rel = "noopener noreferrer";
      link.textContent = node.textContent;
      to.appendChild(link);
    } else if (node.nodeType === Node.ELEMENT_NODE) {
      copy(node, to);
    }
  });
  if (source) copy(source, out);
  return out.innerHTML;
}

/** Whether a colour is dark (a form theme's background, say), so a map on it takes the provider's dark tiles. */
export function isDarkColour(colour) {
  const probe = document.createElement("span");
  probe.style.color = colour;
  document.body.appendChild(probe);
  const [r, g, b] = (getComputedStyle(probe).color.match(/\d+(\.\d+)?/g) || ["255", "255", "255"]).map(Number);
  probe.remove();
  return 0.2126 * r + 0.7152 * g + 0.0722 * b < 128;
}
