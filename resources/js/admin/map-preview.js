/**
 * Admin settings' Maps section (admin/settings): shows only the chosen provider's fields (the others' are disabled, so
 * they aren't sent) and the search address only for your own search server, and draws a live preview of the map as
 * respondents will see it, loading tiles in this browser, redrawn as the provider, style, key or address change.
 * The tile addresses come from the page (data-map-catalog, MapSettings::tiles with the key left as __KEY__).
 */
import L from "leaflet";
import "leaflet/dist/leaflet.css";
import { cleanAttribution } from "../maps/tiles.js";

function setUp() {
  const form = document.querySelector("[data-map-form]");
  const preview = form?.querySelector("[data-map-preview]");
  if (!form || !preview) return;

  const catalog = JSON.parse(preview.dataset.mapCatalog || "{}");
  const field = (selector) => form.querySelector(selector);
  const provider = () => field("[data-map-provider]").value;

  /** Shows the chosen provider's line and fields, and the search address for your own search server. */
  function syncFields() {
    const chosen = provider();
    form.querySelectorAll("[data-map-hint]").forEach((hint) => (hint.hidden = hint.dataset.mapHint !== chosen));
    form.querySelectorAll("[data-map-fields]").forEach((fields) => {
      const on = fields.dataset.mapFields === chosen;
      fields.hidden = !on;
      fields.querySelectorAll("input, select").forEach((input) => (input.disabled = !on));
    });
    const own = field("[data-map-search]").value === "custom";
    const searchFields = field("[data-map-search-fields]");
    searchFields.hidden = !own;
    searchFields.querySelectorAll("input").forEach((input) => (input.disabled = !own));
  }

  /** The map the form describes now: tile address, credit, maximum zoom (the app's mode picks "auto"'s address). */
  function chosenMap() {
    const chosen = provider();
    if (chosen === "custom") {
      return {
        tiles: field("[data-map-url]").value.trim(),
        attribution: field("[data-map-credit]").value,
        maxZoom: Math.min(22, Math.max(1, Number(field("[data-map-zoom]").value) || 19)),
      };
    }
    const fields = form.querySelector(`[data-map-fields="${chosen}"]`);
    const style = fields.querySelector("[data-map-style]").value;
    const entry = catalog[chosen]?.[style];
    if (!entry) return null;
    const key = encodeURIComponent(fields.querySelector("[data-map-key]")?.value.trim() || "");
    const dark = document.documentElement.dataset.pcTheme === "dark" && entry.darkTiles;
    return { ...entry, tiles: (dark ? entry.darkTiles : entry.tiles).replace("__KEY__", key) };
  }

  const map = L.map(preview, { zoomSnap: 0.5, attributionControl: true }).setView([-6.8, 37.0], 5);
  map.attributionControl.setPrefix('<a href="https://leafletjs.com" target="_blank" rel="noopener noreferrer">Leaflet</a>');
  let layer = null;
  let shown = "";

  /** Draws the chosen map, unless it's the one already showing. */
  function draw() {
    const chosen = chosenMap();
    const signature = JSON.stringify(chosen);
    if (signature === shown) return;
    shown = signature;
    layer?.remove();
    layer = null;
    if (!chosen?.tiles || !/\{z\}/.test(chosen.tiles)) return;
    layer = L.tileLayer(chosen.tiles, { attribution: cleanAttribution(chosen.attribution), maxZoom: chosen.maxZoom }).addTo(map);
    map.setMaxZoom(chosen.maxZoom);
  }

  let timer = 0;
  const later = () => {
    clearTimeout(timer);
    timer = setTimeout(draw, 400);
  };
  form.addEventListener("change", () => {
    syncFields();
    draw();
  });
  form.addEventListener("input", later);
  document.addEventListener("pc:theme", draw);
  new ResizeObserver(() => map.invalidateSize()).observe(preview);

  syncFields();
  draw();
}

if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", setUp);
else setUp();
