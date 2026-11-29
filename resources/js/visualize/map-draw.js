/**
 * One Visualize map (Leaflet), from a location summary (App\Support\Analytics\Summaries\LocationSummary): every
 * response's points, lines and shapes, each named by the chart's label question when it has one (on hover and in its
 * popup) and opening its response in the side panel from the popup, coloured by the chart's colour question when it
 * has one (the legend's order picks the colours, as the card's legend does). The density mode shades a grid instead:
 * squares of CELL pixels, darker where more responses fall, worked out again as the map moves. The map opens fitted to
 * the responses; Reset view brings that back; the wheel zooms. Drawn on a canvas, so thousands of shapes stay quick.
 *
 *   const map = drawMap(element, summary, { responseUrl: (hash) => url, strings });
 *   map.setMode("density");
 *   map.destroy();
 */
import L from "leaflet";
import "leaflet/dist/leaflet.css";
import { tilesFor } from "../maps/tiles.js";

/** The density grid's square, in screen pixels. */
const CELL = 36;

/** Below this zoom, lines, shapes and circles also show as a dot at their middle (they'd be too small to see). */
const DOTS_BELOW = 14;

/** Text made safe to put in markup. */
function escape(text) {
  return String(text).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]);
}

/** A CSS colour token's value. */
function token(name) {
  return getComputedStyle(document.documentElement).getPropertyValue(name).trim();
}

/** [lng, lat] → [lat, lng]. */
const latLng = ([lng, lat]) => [Number(lat), Number(lng)];

/** Metres and square metres for people. */
function metres(value) {
  return value < 1000 ? `${Math.round(value)} m` : `${(value / 1000).toFixed(2)} km`;
}
function squareMetres(value) {
  if (value < 10000) return `${Math.round(value)} m²`;
  return value < 1000000 ? `${(value / 10000).toFixed(2)} ha` : `${(value / 1000000).toFixed(2)} km²`;
}

/** Where a shape counts in the density grid: a point's place, or the middle of a line's or shape's points. */
function anchor(geometry) {
  if (geometry.type === "Point") return latLng(geometry.coordinates);
  const points = (geometry.type === "Polygon" ? geometry.coordinates[0].slice(0, -1) : geometry.coordinates).map(latLng);
  return [points.reduce((sum, [lat]) => sum + lat, 0) / points.length, points.reduce((sum, [, lng]) => sum + lng, 0) / points.length];
}

export function drawMap(element, summary, { responseUrl, strings = {} }) {
  const t = (key, fallback) => strings[key] || fallback;
  const settings = summary.map || {};
  const map = L.map(element, { preferCanvas: true, zoomSnap: 0.5, worldCopyJump: true });
  map.attributionControl.setPrefix('<a href="https://leafletjs.com" target="_blank" rel="noopener noreferrer">Leaflet</a>');
  // the install's map (Admin › Settings › Maps) unless the question set its own; its dark tiles in dark mode
  const tiles = tilesFor(settings.tiles, settings.attribution, { dark: document.documentElement.dataset.pcTheme === "dark" });
  const tileLayer = L.tileLayer(tiles.tiles, { attribution: tiles.attribution, maxZoom: tiles.maxZoom }).addTo(map);
  map.setMaxZoom(tiles.maxZoom);
  const followTheme = () => tileLayer.setUrl(tilesFor(settings.tiles, settings.attribution, { dark: document.documentElement.dataset.pcTheme === "dark" }).tiles);
  document.addEventListener("pc:theme", followTheme);

  // the colours: one per legend row, in its order, the folded and unanswered rows muted (as the card's legend)
  const muted = token("--color-pc-muted-3") || "#9ca3af";
  const primary = token("--color-pc-chart-1") || "#19b394";
  const colourOf = new Map((summary.colours || []).map((row, index) => [row.special === "none" ? null : row.label, row.special ? muted : token(`--color-pc-chart-${(index % 8) + 1}`) || primary]));
  const colour = (feature) => (summary.colourBy ? colourOf.get(feature.colour ?? null) || muted : primary);

  const shapes = L.featureGroup();
  const bounds = L.latLngBounds([]);
  (summary.features || []).forEach((feature) => {
    const { geometry } = feature;
    const properties = geometry.properties || {};
    const style = { color: colour(feature), weight: 2.5, opacity: 0.95, fillColor: colour(feature), fillOpacity: 0.25 };
    let layer;
    if (geometry.type === "Point" && properties.shapeType === "circle") {
      layer = L.circle(latLng(geometry.coordinates), { radius: Number(properties.radius) || 10, ...style });
      bounds.extend(L.latLng(latLng(geometry.coordinates)).toBounds((Number(properties.radius) || 10) * 2));
    } else if (geometry.type === "Point") {
      layer = L.circleMarker(latLng(geometry.coordinates), { radius: 6, ...style, color: "#fff", weight: 1.5, fillOpacity: 0.95 });
      bounds.extend(latLng(geometry.coordinates));
    } else if (geometry.type === "LineString") {
      layer = L.polyline(geometry.coordinates.map(latLng), { ...style, weight: 3 });
      geometry.coordinates.forEach((point) => bounds.extend(latLng(point)));
    } else {
      layer = L.polygon(geometry.coordinates[0].slice(0, -1).map(latLng), style);
      geometry.coordinates[0].forEach((point) => bounds.extend(latLng(point)));
    }

    // the popup: the response (a link to it), where, and its size or accuracy
    const at = anchor(geometry);
    const details = [
      `${at[0].toFixed(5)}, ${at[1].toFixed(5)}`,
      Number.isFinite(Number(properties.accuracy)) && properties.accuracy !== undefined ? `±${Math.round(properties.accuracy)} m` : "",
      properties.length ? metres(Number(properties.length)) : "",
      properties.area ? squareMetres(Number(properties.area)) : "",
      properties.shapeType === "circle" && properties.radius ? `${t("radius", "radius")} ${metres(Number(properties.radius))}` : "",
    ].filter(Boolean).join(" · ");
    const answer = summary.colourBy ? `<br><span class="pc-viz-map-popup-meta">${escape(summary.colourBy.title)}: ${escape(feature.colour ?? t("noAnswer", "No answer"))}</span>` : "";
    // named by the label question's answer when the chart has one (the response's reference under it), else by the
    // reference; the reference opens the response in the side panel (pages/responses.js), the link a fallback
    const link = `<a class="${feature.caption ? "pc-viz-map-popup-ref" : "pc-viz-map-popup-title"}" href="${escape(responseUrl(feature.response))}" data-pc-response-open="${escape(feature.response)}">${escape(feature.reference)}</a>`;
    const heading = feature.caption ? `<strong class="pc-viz-map-popup-title">${escape(feature.caption)}</strong><br>${link}` : link;
    layer.bindPopup(`${heading}<br><span class="pc-viz-map-popup-meta">${escape(details)}</span>${answer}`);
    // on hover: the label question's answer, else the response's reference
    layer.bindTooltip(escape(feature.caption || feature.reference), { direction: "top", offset: [0, -6], className: "pc-viz-map-tooltip" });
    // never over its own popup, which already names it
    layer.on("popupopen", () => layer.closeTooltip());
    layer.on("tooltipopen", () => layer.isPopupOpen() && layer.closeTooltip());
    layer.addTo(shapes);
  });

  // shapes too small to see at this zoom (a plot when the map spans several villages) show as dots at their middle
  const dots = L.layerGroup();
  (summary.features || []).forEach((feature) => {
    const { geometry } = feature;
    if (geometry.type === "Point" && geometry.properties?.shapeType !== "circle") return;
    L.circleMarker(anchor(geometry), { radius: 4, color: "#fff", weight: 1, fillColor: colour(feature), fillOpacity: 0.95, interactive: false }).addTo(dots);
  });
  /** Shows the dots while the shapes are too small to make out. */
  function syncDots() {
    if (mode === "map" && map.getZoom() < DOTS_BELOW) dots.addTo(map);
    else dots.remove();
  }
  map.on("zoomend", () => syncDots());

  /** The responses' extent, or the question's starting view, or the world. */
  function fit() {
    if (bounds.isValid()) {
      map.fitBounds(bounds, { padding: [28, 28], maxZoom: 16 });
    } else if (Number(settings.latitude) || Number(settings.longitude)) {
      map.setView([Number(settings.latitude), Number(settings.longitude)], Number(settings.zoom) || 13);
    } else {
      map.setView([15, 10], 2);
    }
  }

  // Reset view, under the zoom buttons
  const reset = L.control({ position: "topleft" });
  reset.onAdd = () => {
    const button = L.DomUtil.create("button", "pc-viz-map-reset");
    button.type = "button";
    button.textContent = t("reset", "Reset view");
    L.DomEvent.disableClickPropagation(button);
    L.DomEvent.on(button, "click", (e) => {
      L.DomEvent.preventDefault(e);
      map.closePopup();
      fit();
    });
    return button;
  };
  reset.addTo(map);

  // the density grid: squares of CELL pixels at the current zoom, darker where more responses fall
  const grid = L.layerGroup();
  const anchors = (summary.features || []).map((feature) => L.latLng(anchor(feature.geometry)));
  function drawGrid() {
    grid.clearLayers();
    const counts = new Map();
    anchors.forEach((point) => {
      const pixel = map.project(point);
      const key = `${Math.floor(pixel.x / CELL)}:${Math.floor(pixel.y / CELL)}`;
      counts.set(key, (counts.get(key) || 0) + 1);
    });
    const most = Math.max(1, ...counts.values());
    counts.forEach((count, key) => {
      const [x, y] = key.split(":").map(Number);
      const cell = L.latLngBounds(map.unproject([x * CELL, y * CELL]), map.unproject([(x + 1) * CELL, (y + 1) * CELL]));
      L.rectangle(cell, { stroke: false, fillColor: primary, fillOpacity: 0.15 + 0.7 * (count / most) })
        .bindTooltip(`${count.toLocaleString(document.documentElement.lang)} · ${t("locations", "locations")}`, { direction: "top" })
        .addTo(grid);
    });
  }
  const scale = L.control({ position: "bottomleft" });
  scale.onAdd = () => {
    const box = L.DomUtil.create("div", "pc-viz-map-scale");
    box.innerHTML = `<span>${escape(t("fewer", "Fewer"))}</span>`
      + [0.2, 0.5, 0.85].map((opacity) => `<i style="background:${primary};opacity:${opacity}"></i>`).join("")
      + `<span>${escape(t("more", "More"))}</span>`;
    return box;
  };

  let mode = null;
  /** Shows the pins and shapes ("map") or the shaded grid ("density"). */
  function setMode(next) {
    if (next === mode) return;
    mode = next;
    map.closePopup();
    if (mode === "density") {
      shapes.remove();
      grid.addTo(map);
      scale.addTo(map);
      drawGrid();
    } else {
      grid.remove();
      scale.remove();
      shapes.addTo(map);
    }
    syncDots();
  }
  map.on("zoomend moveend", () => mode === "density" && drawGrid());

  // the map follows its box (columns re-dealt, the window resized, the pane shown again); a map drawn while its pane
  // was hidden (a card opening as its table) fits to the responses once it first has a size
  let fitted = false;
  const fitWhenShown = () => {
    if (fitted || !element.clientWidth || !element.clientHeight) return;
    fitted = true;
    fit();
  };
  const resize = new ResizeObserver(() => {
    map.invalidateSize();
    fitWhenShown();
  });
  resize.observe(element);

  // a view to start from, so the map works before it's fitted
  map.setView([15, 10], 2);
  fitWhenShown();
  setMode("map");

  return {
    setMode,
    /** After the map's pane is shown again: its size taken afresh, and fitted if it never was. */
    shown() {
      map.invalidateSize();
      fitWhenShown();
    },
    destroy() {
      document.removeEventListener("pc:theme", followTheme);
      resize.disconnect();
      map.remove();
    },
  };
}
