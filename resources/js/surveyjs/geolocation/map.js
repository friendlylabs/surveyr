/**
 * The Geo Location question's map (Leaflet, loaded only when a form has one): draws one question's map in `root` and
 * returns its teardown. index.js registers the question and its settings; geo.js reads and writes the answer.
 *   - location: one point, placed by tapping the map, from the device's GPS (with its accuracy, optionally waiting for a
 *     required accuracy), by searching for a place or by typing coordinates.
 *   - path: lines drawn by tapping, or traced from GPS while walking. shape: the question's shape type.
 *     multigeometry: any of the allowed shapes, as many as needed.
 * A finished shape is selected by tapping it: its points can be dragged and it can be deleted. Lengths and areas show
 * while drawing. Its own controls are drawn with the form theme's variables. The scroll wheel, the zoom buttons, a pinch
 * or a double tap zoom the map.
 */
import L from "leaflet";
import "leaflet/dist/leaflet.css";
import { t, escape } from "../translate.js";
import { isDarkColour, mapSettings, tilesFor } from "../../maps/tiles.js";
import { boxCorners, distance, formatArea, formatLength, fromValue, measure, parseCoordinates, pathLength, ringArea, toValue } from "./geo.js";

/** The map's height in the builder's design view, in pixels (the Preview tab and the form use the question's own). */
const DESIGN_HEIGHT = 160;

/** How long finding a location may take before giving up, in milliseconds. */
const LOCATE_TIMEOUT = 60000;

/** Fixes worse than this many metres don't add to a traced path (unless the question asks for better). */
const TRACK_ACCURACY = 50;

/** 24px stroke icons for the map's controls. */
const ICONS = {
  locate: '<circle cx="12" cy="12" r="7"/><circle cx="12" cy="12" r="2.5" fill="currentColor" stroke="none"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/>',
  point: '<path d="M12 21s-6.5-6.2-6.5-11.2a6.5 6.5 0 0 1 13 0C18.5 14.8 12 21 12 21Z"/><circle cx="12" cy="9.8" r="2.3"/>',
  line: '<path d="M4 18 9.5 8l5 6L20 5"/><circle cx="4" cy="18" r="1.6" fill="currentColor"/><circle cx="20" cy="5" r="1.6" fill="currentColor"/>',
  polygon: '<path d="M12 3.5 20 9l-3 10H7L4 9Z"/>',
  rectangle: '<rect x="4" y="6" width="16" height="12" rx="1"/>',
  circle: '<circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="1.4" fill="currentColor" stroke="none"/>',
  circlemarker: '<circle cx="12" cy="12" r="4.5"/>',
  track: '<path d="M5 19c3-1 4-4 7-4s4 3 7 2"/><circle cx="6" cy="7" r="2"/><path d="M6 9v4M14 4l4 4-4 4"/>',
  search: '<circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.5 4.5"/>',
  type: '<rect x="3" y="6" width="18" height="12" rx="2"/><path d="M7 10h.01M11 10h.01M15 10h.01M7 14h10"/>',
  clear: '<path d="M4 7h16M10 11v6M14 11v6M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12M9 7V4h6v3"/>',
  alert: '<circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5M12 16.5h.01"/>',
};

/** The pin for a point: the theme's colour with a white dot. */
const PIN = '<svg viewBox="0 0 28 36" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path d="M14 35s12-11.3 12-21A12 12 0 0 0 2 14c0 9.7 12 21 12 21Z" fill="currentColor" stroke="#fff" stroke-width="2"/><circle cx="14" cy="14" r="4.5" fill="#fff"/></svg>';

/** The legacy widget's allowed shape names → drawing tools. */
const TOOL_OF_SHAPE = { marker: "point", point: "point", polyline: "line", path: "line", polygon: "polygon", rectangle: "rectangle", circle: "circle", circlemarker: "circlemarker" };

function icon(name) {
  return `<svg class="surveyr-geo__icon" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${ICONS[name]}</svg>`;
}

/** A shape's name for people. */
function kindLabel(kind) {
  return { point: t("Point"), line: t("Line"), polygon: t("Polygon"), rectangle: t("Rectangle"), circle: t("Circle"), circlemarker: t("Small circle") }[kind] || kind;
}

/** A tool's button label. */
function toolLabel(tool) {
  return { point: t("Add a point"), line: t("Draw a line"), polygon: t("Draw a polygon"), rectangle: t("Draw a rectangle"), circle: t("Draw a circle"), circlemarker: t("Add a small circle") }[tool];
}

/** A feature's measurement for people ("1.24 km", "2.35 ha"), or "". */
function measureText(feature) {
  const value = measure(feature);
  if (!value) return "";
  return value.length !== undefined ? formatLength(value.length) : formatArea(value.area);
}

/** Why the device's location couldn't be read. */
function locationError(err) {
  if (err?.code === 1) return t("Location access is blocked. Allow it in your browser's site settings, then try again.");
  if (err?.code === 3) return t("Finding your location took too long. Try again.");
  return t("Your location isn't available right now. Check that location is turned on, then try again.");
}

/** A point `metres` east of another, for a circle's radius handle. */
function eastOf([lat, lng], metres) {
  return [lat, lng + (metres / (6378137 * Math.cos((lat * Math.PI) / 180))) * (180 / Math.PI)];
}

export function mount(question, root) {
  const design = !!question.isDesignMode;
  const readOnly = () => question.isReadOnly || design;
  const mode = ["location", "path", "shape", "multigeometry"].includes(question.mode) ? question.mode : "location";
  const measured = question.showMeasurements !== false;
  const requiredAccuracy = () => Math.max(0, Number(question.requiredAccuracy) || 0);

  let features = fromValue(question.value);
  let selected = null; // index into features
  let drawing = null; // { tool, points: [[lat, lng]], cursor: [lat, lng] | null }
  let watch = null; // { kind: "locate" | "track", id, timer, accuracy, points }
  let confirmClear = false;
  let panel = null; // "search" | "coords"
  let searchState = { query: "", results: [], loading: false, error: "" };
  let coordsError = "";
  let message = "";
  let ignoreValue = false;
  let destroyed = false;

  root.innerHTML = `<div class="surveyr-geo__frame">`
    + `<div class="surveyr-geo__map" aria-label="${escape(t("Map"))}"></div>`
    + `<div class="surveyr-geo__tools" role="toolbar" aria-label="${escape(t("Map tools"))}"></div>`
    + `<div class="surveyr-geo__chip" hidden></div>`
    + `</div><div class="surveyr-geo__panel" hidden></div>`
    + `<div class="surveyr-geo__status" aria-live="polite"></div>`;
  const mapEl = root.querySelector(".surveyr-geo__map");
  const toolsEl = root.querySelector(".surveyr-geo__tools");
  const chipEl = root.querySelector(".surveyr-geo__chip");
  const panelEl = root.querySelector(".surveyr-geo__panel");
  const statusEl = root.querySelector(".surveyr-geo__status");
  // the builder's design view shows a short preview so the form stays easy to scan; respondents get the full height
  const height = Math.max(160, Number(question.mapHeight) || 400);
  mapEl.style.height = `${design ? Math.min(height, DESIGN_HEIGHT) : height}px`;

  const map = L.map(mapEl, {
    zoomControl: false,
    scrollWheelZoom: !design,
    dragging: !design,
    touchZoom: !design,
    doubleClickZoom: !design,
    boxZoom: false,
    keyboard: !design,
    zoomSnap: 0.5,
  });
  // the zoom buttons go top right: the question's tools have the top left
  if (!design) L.control.zoom({ position: "topright", zoomInTitle: t("Zoom in"), zoomOutTitle: t("Zoom out") }).addTo(map);
  map.attributionControl.setPrefix('<a href="https://leafletjs.com" target="_blank" rel="noopener noreferrer">Leaflet</a>');
  // the install's map (Admin › Settings › Maps) unless the question set its own; its dark tiles on a dark form
  const background = getComputedStyle(root).getPropertyValue("--sjs-general-backcolor").trim();
  const tiles = tilesFor(question.tileLayerUrl, question.tileLayerAttribution, { dark: !!background && isDarkColour(background) });
  L.tileLayer(tiles.tiles, { attribution: tiles.attribution, maxZoom: tiles.maxZoom }).addTo(map);
  map.setMaxZoom(tiles.maxZoom);

  const shapes = L.featureGroup().addTo(map);
  const handles = L.layerGroup().addTo(map);
  const draft = L.layerGroup().addTo(map);
  const fix = L.layerGroup().addTo(map);

  const colour = () => getComputedStyle(root).getPropertyValue("--sjs-primary-backcolor").trim() || "#19b394";
  const style = (isSelected) => ({ color: colour(), weight: isSelected ? 4 : 3, opacity: 0.95, fillColor: colour(), fillOpacity: isSelected ? 0.28 : 0.15 });
  const accuracyStyle = () => ({ color: colour(), weight: 1, opacity: 0.6, fillColor: colour(), fillOpacity: 0.1, interactive: false });
  const pinIcon = L.divIcon({ className: "surveyr-geo__pin", html: PIN, iconSize: [28, 36], iconAnchor: [14, 34] });
  const handleIcon = L.divIcon({ className: "surveyr-geo__handle", iconSize: [16, 16], iconAnchor: [8, 8] });

  /** The tools this question offers. */
  function tools() {
    if (mode === "location") return question.enableManualPoint ? ["point"] : [];
    if (mode === "path") return question.enableManualTrace ? ["line"] : [];
    if (mode === "shape") return [TOOL_OF_SHAPE[question.shapeType] || "polygon"];
    let allowed = question.allowedShapes;
    allowed = Array.isArray(allowed) && allowed.length ? allowed : ["marker", "polyline", "polygon", "circle", "rectangle", "circlemarker"];
    return [...new Set(allowed.map((item) => TOOL_OF_SHAPE[item && typeof item === "object" ? item.value ?? item.id : item]).filter(Boolean))];
  }

  /** Stores the features as the answer. */
  function commit() {
    const value = toValue(features, measured);
    ignoreValue = true;
    if (value) {
      question.value = value;
    } else {
      question.clearValue();
    }
    ignoreValue = false;
  }

  /** Draws the features (the selected one with its handles). */
  function drawShapes() {
    shapes.clearLayers();
    handles.clearLayers();
    features.forEach((feature, index) => {
      const isSelected = index === selected;
      const [first] = feature.points;
      let layer;
      if (feature.kind === "point") {
        if (Number.isFinite(feature.accuracy) && feature.accuracy > 0) L.circle(first, { radius: feature.accuracy, ...accuracyStyle() }).addTo(shapes);
        const draggable = !readOnly() && !drawing && !watch && (mode !== "location" || !!question.enableManualPoint);
        layer = L.marker(first, { icon: pinIcon, draggable, keyboard: false, title: kindLabel("point") });
        layer.on("dragend", () => {
          const at = layer.getLatLng();
          feature.points = [[at.lat, at.lng]];
          delete feature.accuracy;
          commit();
          refresh();
        });
      } else if (feature.kind === "circlemarker") {
        layer = L.circleMarker(first, { radius: feature.radius, ...style(isSelected) });
      } else if (feature.kind === "circle") {
        layer = L.circle(first, { radius: feature.radius, ...style(isSelected) });
      } else if (feature.kind === "line") {
        layer = L.polyline(feature.points, style(isSelected));
      } else {
        layer = L.polygon(feature.points, style(isSelected));
      }
      if (mode !== "location" || feature.kind !== "point") {
        layer.on("click", (e) => {
          if (drawing || watch || readOnly()) return;
          L.DomEvent.stopPropagation(e);
          selected = index === selected ? null : index;
          confirmClear = false;
          refresh();
        });
      }
      layer.addTo(shapes);
      if (isSelected && !readOnly()) addHandles(feature, layer);
    });
  }

  /** Draggable handles on the selected shape's points. */
  function addHandles(feature, layer) {
    const handle = (point, onDrag) => {
      const marker = L.marker(point, { icon: handleIcon, draggable: true, keyboard: false, zIndexOffset: 1000 }).addTo(handles);
      marker.on("drag", (e) => {
        onDrag([e.latlng.lat, e.latlng.lng]);
        renderChip();
      });
      marker.on("dragend", () => {
        commit();
        refresh();
      });
      return marker;
    };
    if (feature.kind === "line" || feature.kind === "polygon") {
      feature.points.forEach((point, i) => handle(point, (at) => {
        feature.points[i] = at;
        layer.setLatLngs(feature.points);
      }));
    } else if (feature.kind === "rectangle") {
      feature.points.forEach((point, i) => {
        const opposite = feature.points[(i + 2) % 4];
        handle(point, (at) => {
          feature.points = boxCorners(opposite, at);
          layer.setLatLngs(feature.points);
        });
      });
    } else if (feature.kind === "circle") {
      let edge = null;
      handle(feature.points[0], (at) => {
        feature.points = [at];
        layer.setLatLng(at);
        edge?.setLatLng(eastOf(at, feature.radius));
      });
      edge = handle(eastOf(feature.points[0], feature.radius), (at) => {
        feature.radius = Math.max(1, distance(feature.points[0], at));
        layer.setRadius(feature.radius);
      });
    } else if (feature.kind === "circlemarker") {
      handle(feature.points[0], (at) => {
        feature.points = [at];
        layer.setLatLng(at);
      });
    }
  }

  /** The shape being drawn, with a dashed guide to the pointer. */
  function drawDraft() {
    draft.clearLayers();
    if (!drawing) return;
    const { tool, points, cursor } = drawing;
    const live = cursor ? [...points, cursor] : points;
    const lineStyle = { ...style(true), interactive: false };
    if ((tool === "line" || tool === "polygon") && points.length) {
      if (tool === "polygon" && live.length >= 3) L.polygon(live, { ...lineStyle, weight: 0 }).addTo(draft);
      L.polyline(points, lineStyle).addTo(draft);
      if (cursor) L.polyline([points[points.length - 1], cursor], { ...lineStyle, weight: 2, dashArray: "6 6" }).addTo(draft);
      points.forEach((point, i) => L.circleMarker(point, {
        radius: i === 0 && tool === "polygon" ? 7 : 5, color: colour(), weight: 2, fillColor: "#fff", fillOpacity: 1, interactive: false,
      }).addTo(draft));
    } else if (tool === "rectangle" && points.length && cursor) {
      L.polygon(boxCorners(points[0], cursor), lineStyle).addTo(draft);
    } else if (tool === "circle" && points.length && cursor) {
      L.circle(points[0], { radius: distance(points[0], cursor), ...lineStyle }).addTo(draft);
      L.polyline([points[0], cursor], { ...lineStyle, weight: 2, dashArray: "6 6" }).addTo(draft);
    }
  }

  /** The measurement of what's being drawn. */
  function draftMeasure() {
    if (!drawing) return "";
    const { tool, points, cursor } = drawing;
    const live = cursor ? [...points, cursor] : points;
    if (tool === "line" && live.length >= 2) return formatLength(pathLength(live));
    if (tool === "polygon" && live.length >= 3) return formatArea(ringArea(live));
    if (tool === "rectangle" && points.length && cursor) return formatArea(ringArea(boxCorners(points[0], cursor)));
    if (tool === "circle" && points.length && cursor) {
      const radius = distance(points[0], cursor);
      return `${t("Radius")} ${formatLength(radius)} · ${formatArea(Math.PI * radius ** 2)}`;
    }
    return "";
  }

  function startTool(tool) {
    stopWatch();
    confirmClear = false;
    selected = null;
    message = "";
    drawing = drawing?.tool === tool ? null : { tool, points: [], cursor: null };
    map.doubleClickZoom[drawing ? "disable" : "enable"]();
    mapEl.classList.toggle("surveyr-geo__map--drawing", !!drawing);
    refresh();
    if (drawing) mapEl.focus({ preventScroll: true });
  }

  function stopDrawing() {
    drawing = null;
    draft.clearLayers();
    if (!design) map.doubleClickZoom.enable();
    mapEl.classList.remove("surveyr-geo__map--drawing");
  }

  /** Adds a finished shape (in location mode the point replaces the last one). */
  function add(feature) {
    stopDrawing();
    if (mode === "location") {
      features = [feature];
      selected = null;
    } else {
      features.push(feature);
      selected = feature.kind === "point" ? null : features.length - 1;
    }
    message = "";
    commit();
    refresh();
  }

  /** Finishes a line or polygon from its points so far. */
  function finishDrawing() {
    if (!drawing) return;
    const { tool, points } = drawing;
    if (tool === "line" && points.length >= 2) return add({ kind: "line", points: [...points] });
    if (tool === "polygon" && points.length >= 3) return add({ kind: "polygon", points: [...points] });
  }

  function onMapClick(e) {
    if (readOnly() || watch) return;
    const at = [e.latlng.lat, e.latlng.lng];
    if (drawing) {
      const { tool, points } = drawing;
      if (tool === "point") return add({ kind: "point", points: [at] });
      if (tool === "circlemarker") return add({ kind: "circlemarker", points: [at], radius: 10 });
      if (tool === "circle") {
        if (!points.length) points.push(at);
        else return add({ kind: "circle", points: [points[0]], radius: Math.max(1, distance(points[0], at)) });
      } else if (tool === "rectangle") {
        if (!points.length) points.push(at);
        else return add({ kind: "rectangle", points: boxCorners(points[0], at) });
      } else {
        // a tap on the first point closes a polygon
        const near = (point) => map.latLngToContainerPoint(point).distanceTo(e.containerPoint) < 14;
        if (tool === "polygon" && points.length >= 3 && near(points[0])) return finishDrawing();
        if (tool === "line" && points.length >= 2 && near(points[points.length - 1])) return finishDrawing();
        points.push(at);
      }
      drawDraft();
      renderChip();
      return;
    }
    if (selected !== null || confirmClear) {
      selected = null;
      confirmClear = false;
      return refresh();
    }
    if (mode === "location" && question.enableManualPoint) add({ kind: "point", points: [at] });
  }

  map.on("click", onMapClick);
  map.on("mousemove", (e) => {
    if (!drawing || !drawing.points.length) return;
    drawing.cursor = [e.latlng.lat, e.latlng.lng];
    drawDraft();
    renderChip();
  });
  mapEl.addEventListener("keydown", (e) => {
    if (!drawing) return;
    if (e.key === "Escape") {
      e.preventDefault();
      stopDrawing();
      refresh();
    } else if (e.key === "Enter") {
      e.preventDefault();
      finishDrawing();
    } else if (e.key === "Backspace" && drawing.points.length) {
      e.preventDefault();
      drawing.points.pop();
      drawDraft();
      renderChip();
    }
  });

  /** Stops watching the device's position. */
  function stopWatch() {
    if (!watch) return;
    navigator.geolocation?.clearWatch(watch.id);
    clearTimeout(watch.timer);
    watch = null;
    fix.clearLayers();
  }

  /** Whether the device's location can be asked for here; sets the message when not. */
  function canLocate() {
    if (!window.isSecureContext) message = t("Finding your location needs a secure (https) page.");
    else if (!navigator.geolocation) message = t("This browser can't share its location.");
    else return true;
    refresh();
    return false;
  }

  /** Shows a fix that isn't kept yet: a pulsing dot in its accuracy circle. */
  function showFix(point, accuracy) {
    fix.clearLayers();
    L.circle(point, { radius: accuracy, ...accuracyStyle(), dashArray: "4 4" }).addTo(fix);
    L.circleMarker(point, { radius: 7, color: "#fff", weight: 2, fillColor: colour(), fillOpacity: 1, interactive: false, className: "surveyr-geo__fix" }).addTo(fix);
    map.setView(point, Math.max(map.getZoom(), 16));
  }

  /** The device's location as the answer, waiting for the required accuracy when the question sets one. */
  function locate() {
    if (!canLocate()) return;
    stopDrawing();
    stopWatch();
    message = "";
    const required = requiredAccuracy();
    watch = { kind: "locate", accuracy: null };
    watch.id = navigator.geolocation.watchPosition((position) => {
      const { latitude, longitude, accuracy } = position.coords;
      watch.accuracy = accuracy;
      showFix([latitude, longitude], accuracy);
      if (!required || accuracy <= required) {
        stopWatch();
        add({ kind: "point", points: [[latitude, longitude]], accuracy });
        map.setView([latitude, longitude], Math.max(map.getZoom(), 16));
      } else {
        renderChip();
      }
    }, (err) => {
      stopWatch();
      message = locationError(err);
      refresh();
    }, { enableHighAccuracy: true, maximumAge: 0, timeout: LOCATE_TIMEOUT });
    watch.timer = setTimeout(() => {
      if (watch?.kind !== "locate") return;
      stopWatch();
      message = required
        ? t("Couldn't get within ±:metres m. Move somewhere with a clear view of the sky, then try again.", { metres: required })
        : t("Finding your location took too long. Try again.");
      refresh();
    }, LOCATE_TIMEOUT);
    refresh();
  }

  /** Traces a path from the device's position while walking; stopping keeps it as a line. */
  function track() {
    if (watch?.kind === "track") return stopTrack();
    if (!canLocate()) return;
    stopDrawing();
    stopWatch();
    selected = null;
    message = "";
    const limit = requiredAccuracy() || TRACK_ACCURACY;
    const trace = L.polyline([], { ...style(true), interactive: false });
    watch = { kind: "track", accuracy: null, points: [] };
    watch.id = navigator.geolocation.watchPosition((position) => {
      const { latitude, longitude, accuracy } = position.coords;
      watch.accuracy = accuracy;
      if (accuracy <= limit) {
        const point = [latitude, longitude];
        const last = watch.points[watch.points.length - 1];
        if (!last || distance(last, point) >= 3) {
          watch.points.push(point);
          fix.clearLayers();
          trace.setLatLngs(watch.points).addTo(fix);
          L.circleMarker(point, { radius: 7, color: "#fff", weight: 2, fillColor: colour(), fillOpacity: 1, interactive: false, className: "surveyr-geo__fix" }).addTo(fix);
          map.setView(point, Math.max(map.getZoom(), 17));
        }
      }
      renderChip();
    }, (err) => {
      const points = watch?.points || [];
      stopWatch();
      message = locationError(err);
      if (points.length >= 2) add({ kind: "line", points });
      else refresh();
    }, { enableHighAccuracy: true, maximumAge: 0 });
    refresh();
  }

  function stopTrack() {
    const points = watch?.points || [];
    stopWatch();
    if (points.length >= 2) return add({ kind: "line", points });
    message = t("Not enough movement was recorded to make a path.");
    refresh();
  }

  /** Looks a place up (OpenStreetMap's Nominatim) and lists what it finds. */
  async function search(query) {
    searchState = { query, results: [], loading: true, error: "" };
    renderPanel();
    try {
      const language = document.documentElement.lang || navigator.language || "en";
      const url = `${mapSettings().search}?format=jsonv2&limit=5&q=${encodeURIComponent(query)}&accept-language=${encodeURIComponent(language)}`;
      const response = await fetch(url, { headers: { Accept: "application/json" } });
      if (!response.ok) throw new Error();
      const found = await response.json();
      searchState.results = (Array.isArray(found) ? found : [])
        .map((place) => ({ name: String(place.display_name || ""), point: [parseFloat(place.lat), parseFloat(place.lon)] }))
        .filter((place) => place.name && Number.isFinite(place.point[0]) && Number.isFinite(place.point[1]));
      if (!searchState.results.length) searchState.error = t("No places found. Try other words.");
    } catch (err) {
      searchState.error = t("The search isn't available right now. Try again, or place the point on the map.");
    }
    searchState.loading = false;
    if (!destroyed) renderPanel();
  }

  /** Fits the map to the answer, or to the question's starting view. */
  function fit() {
    const zoom = Number(question.defaultZoom) || 13;
    if (features.length === 1 && features[0].kind === "point") {
      map.setView(features[0].points[0], Math.max(zoom, 15));
    } else if (features.length) {
      // from the shapes themselves: a circle's own bounds need a map that already has a view
      const bounds = L.latLngBounds([]);
      features.forEach((feature) => {
        if (feature.kind === "circle") bounds.extend(L.latLng(feature.points[0]).toBounds(feature.radius * 2));
        else feature.points.forEach((point) => bounds.extend(point));
      });
      map.fitBounds(bounds, { padding: [32, 32], maxZoom: 17 });
    } else if (Number(question.defaultLatitude) || Number(question.defaultLongitude)) {
      map.setView([Number(question.defaultLatitude), Number(question.defaultLongitude)], zoom);
    } else {
      // no starting point set: the world, then where the device is if it already shares its location
      map.setView([15, 10], 2);
      if (!readOnly() && navigator.permissions?.query) {
        navigator.permissions.query({ name: "geolocation" }).then((status) => {
          if (status.state !== "granted") return;
          navigator.geolocation.getCurrentPosition((position) => {
            if (!destroyed && !features.length && !drawing && !watch) map.setView([position.coords.latitude, position.coords.longitude], zoom);
          }, () => {}, { maximumAge: 300000, timeout: 10000 });
        }).catch(() => {});
      }
    }
  }

  function renderTools() {
    if (readOnly()) {
      toolsEl.hidden = true;
      return;
    }
    toolsEl.hidden = false;
    const button = (action, name, label, pressed = null) =>
      `<button type="button" class="surveyr-geo__tool" data-action="${action}" title="${escape(label)}" aria-label="${escape(label)}"${pressed === null ? "" : ` aria-pressed="${pressed}"`}${design ? " disabled" : ""}>${icon(name)}</button>`;
    let html = "";
    if (mode === "location" && question.enableAutomaticLocation) html += button("locate", "locate", t("Use my location"), watch?.kind === "locate");
    if (mode === "path" && question.enableAutomaticTrace) html += button("track", "track", watch?.kind === "track" ? t("Stop tracing") : t("Trace my path"), watch?.kind === "track");
    if (mode !== "location") tools().forEach((tool) => { html += button(`tool:${tool}`, tool, toolLabel(tool), drawing?.tool === tool); });
    // search is off when the install turned it off (Admin › Settings › Maps)
    if (mode === "location" && question.enableLocationSearch && mapSettings().search) html += button("panel:search", "search", t("Search for a place"), panel === "search");
    if (mode === "location" && question.enableCoordinateEntry !== false) html += button("panel:coords", "type", t("Type coordinates"), panel === "coords");
    if (features.length) html += button("clear", "clear", mode === "location" ? t("Remove the point") : t("Remove everything"));
    toolsEl.innerHTML = html;
    toolsEl.hidden = html === "";
  }

  function renderChip() {
    let text = "";
    let actions = "";
    const textButton = (action, label) => `<button type="button" class="surveyr-geo__text-button" data-action="${action}">${escape(label)}</button>`;
    const primary = (action, label, danger = false) => `<button type="button" class="surveyr-geo__button"${danger ? " data-danger" : ""} data-action="${action}">${escape(label)}</button>`;

    if (watch?.kind === "locate") {
      const required = requiredAccuracy();
      text = watch.accuracy === null
        ? t("Finding your location…")
        : required
          ? t("Accuracy ±:now m. Waiting for ±:required m or better…", { now: Math.round(watch.accuracy), required })
          : t("Accuracy ±:now m", { now: Math.round(watch.accuracy) });
      actions = primary("stop-watch", t("Stop"));
    } else if (watch?.kind === "track") {
      const parts = [t("Tracing"), formatLength(pathLength(watch.points))];
      if (watch.accuracy !== null) parts.push(`±${Math.round(watch.accuracy)} m`);
      text = parts.join(" · ");
      actions = primary("track", t("Stop"));
    } else if (drawing) {
      const { tool, points } = drawing;
      const hints = {
        point: t("Tap the map to place the point."),
        circlemarker: t("Tap the map to place the circle."),
        circle: points.length ? t("Tap again to set the radius.") : t("Tap the centre of the circle."),
        rectangle: points.length ? t("Tap the opposite corner.") : t("Tap one corner of the rectangle."),
        line: points.length < 2 ? t("Tap the map to add points.") : t("Keep tapping, then Finish."),
        polygon: points.length < 3 ? t("Tap the map to add corners.") : t("Tap the first corner or Finish to close it."),
      };
      const measurement = draftMeasure();
      text = measurement ? `${hints[tool]} <strong>${escape(measurement)}</strong>` : escape(hints[tool]);
      const canUndo = (tool === "line" || tool === "polygon" || tool === "circle" || tool === "rectangle") && points.length;
      actions = (canUndo ? textButton("undo", t("Undo")) : "") + textButton("cancel", t("Cancel"));
      if (tool === "line" || tool === "polygon") {
        const enough = points.length >= (tool === "line" ? 2 : 3);
        actions += `<button type="button" class="surveyr-geo__button" data-action="finish"${enough ? "" : " disabled"}>${escape(t("Finish"))}</button>`;
      }
      chipEl.hidden = false;
      chipEl.innerHTML = `<span class="surveyr-geo__chip-text">${text}</span><span class="surveyr-geo__chip-actions">${actions}</span>`;
      return;
    } else if (confirmClear) {
      text = mode === "location" ? t("Remove the point?") : t("Remove everything on the map?");
      actions = textButton("keep", t("Keep it")) + primary("clear-confirmed", t("Remove"), true);
    } else if (selected !== null && features[selected]) {
      const feature = features[selected];
      text = [kindLabel(feature.kind), measureText(feature)].filter(Boolean).join(" · ");
      actions = textButton("deselect", t("Done")) + primary("delete", t("Delete"), true);
    }

    chipEl.hidden = !text;
    chipEl.innerHTML = text ? `<span class="surveyr-geo__chip-text">${escape(text)}</span><span class="surveyr-geo__chip-actions">${actions}</span>` : "";
  }

  function renderPanel() {
    panelEl.hidden = !panel || readOnly();
    if (panelEl.hidden) {
      panelEl.innerHTML = "";
      return;
    }
    if (panel === "search") {
      const results = searchState.results.map((place, i) =>
        `<li><button type="button" class="surveyr-geo__result" data-action="result:${i}">${icon("point")}<span>${escape(place.name)}</span></button></li>`).join("");
      panelEl.innerHTML = `<div class="surveyr-geo__form" data-form="search" role="search">`
        + `<input type="search" class="surveyr-geo__input" name="query" value="${escape(searchState.query)}" placeholder="${escape(t("Search for a place"))}" aria-label="${escape(t("Search for a place"))}" autocomplete="off">`
        + `<button type="button" class="surveyr-geo__button" data-action="submit"${searchState.loading ? " disabled" : ""}>${escape(searchState.loading ? t("Searching…") : t("Search"))}</button></div>`
        + (results ? `<ul class="surveyr-geo__results">${results}</ul>` : "")
        + (searchState.error ? `<p class="surveyr-geo__hint">${escape(searchState.error)}</p>` : "");
    } else {
      panelEl.innerHTML = `<div class="surveyr-geo__form" data-form="coords">`
        + `<input type="text" class="surveyr-geo__input" name="coords" inputmode="decimal" placeholder="${escape(t("Latitude, longitude"))}" aria-label="${escape(t("Latitude, longitude"))}" autocomplete="off">`
        + `<button type="button" class="surveyr-geo__button" data-action="submit">${escape(t("Place point"))}</button></div>`
        + `<p class="surveyr-geo__hint${coordsError ? " surveyr-geo__hint--error" : ""}">${escape(coordsError || t("For example -6.7924, 39.2083 or 6.7924 S, 39.2083 E"))}</p>`;
    }
  }

  function renderStatus() {
    let summary;
    if (mode === "location") {
      const point = features[0];
      if (point) {
        const [lat, lng] = point.points[0];
        summary = `${lat.toFixed(6)}, ${lng.toFixed(6)}${Number.isFinite(point.accuracy) ? ` · ${t("accuracy")} ±${Math.round(point.accuracy)} m` : ""}`;
      } else {
        summary = readOnly() ? t("No location") : question.enableManualPoint ? t("Tap the map to place a point.") : t("No location yet.");
      }
    } else if (features.length) {
      summary = features.slice(0, 4).map((feature) => [kindLabel(feature.kind), measureText(feature)].filter(Boolean).join(" ")).join(" · ")
        + (features.length > 4 ? ` · ${t("+:count more", { count: features.length - 4 })}` : "");
    } else {
      summary = readOnly() ? t("Nothing drawn") : t("Nothing drawn yet.");
    }
    statusEl.innerHTML = `<span class="surveyr-geo__summary">${escape(summary)}</span>`
      + (message ? `<p class="surveyr-geo__error" role="alert">${icon("alert")}<span>${escape(message)}</span></p>` : "");
  }

  /** Redraws everything from the current state. */
  function refresh() {
    if (destroyed) return;
    drawShapes();
    drawDraft();
    renderTools();
    renderChip();
    renderPanel();
    renderStatus();
  }

  root.addEventListener("click", (e) => {
    const button = e.target.closest("button[data-action]");
    if (!button || button.disabled || readOnly()) return;
    const action = button.dataset.action;
    if (action.startsWith("tool:")) return startTool(action.slice(5));
    if (action.startsWith("panel:")) {
      const next = action.slice(6);
      panel = panel === next ? null : next;
      coordsError = "";
      refresh();
      panelEl.querySelector("input")?.focus();
      return;
    }
    if (action.startsWith("result:")) {
      const place = searchState.results[Number(action.slice(7))];
      if (!place) return;
      panel = null;
      add({ kind: "point", points: [place.point] });
      map.setView(place.point, 16);
      return;
    }
    switch (action) {
      case "submit": return submit(button.closest("[data-form]"));
      case "locate": return watch?.kind === "locate" ? (stopWatch(), refresh()) : locate();
      case "track": return track();
      case "stop-watch": stopWatch(); return refresh();
      case "finish": return finishDrawing();
      case "undo":
        drawing?.points.pop();
        drawDraft();
        return renderChip();
      case "cancel": stopDrawing(); return refresh();
      case "clear": confirmClear = true; selected = null; stopDrawing(); return refresh();
      case "keep": confirmClear = false; return refresh();
      case "clear-confirmed":
        confirmClear = false;
        features = [];
        selected = null;
        commit();
        return refresh();
      case "deselect": selected = null; return refresh();
      case "delete":
        if (selected !== null) features.splice(selected, 1);
        selected = null;
        commit();
        return refresh();
    }
  });

  // the survey is itself a <form>, so these fields have none of their own: Enter (or the button) submits them here
  panelEl.addEventListener("keydown", (e) => {
    const form = e.target.closest("[data-form]");
    if (e.key !== "Enter" || !form || e.isComposing) return;
    e.preventDefault();
    e.stopPropagation();
    submit(form);
  });

  /** Runs the search, or places the typed coordinates. */
  function submit(form) {
    if (form.dataset.form === "search") {
      const query = form.querySelector("[name=query]").value.trim();
      if (query) search(query);
      return;
    }
    const point = parseCoordinates(form.querySelector("[name=coords]").value);
    if (!point) {
      coordsError = t("Enter a latitude and longitude, like -6.7924, 39.2083.");
      renderPanel();
      panelEl.querySelector("input")?.focus();
      return;
    }
    coordsError = "";
    panel = null;
    add({ kind: "point", points: [point] });
    map.setView(point, Math.max(map.getZoom(), 16));
  }

  // the answer changed from outside (cleared, loaded): show it, unless something is being drawn
  question.valueChangedCallback = () => {
    if (ignoreValue || drawing || watch) return;
    features = fromValue(question.value);
    selected = null;
    confirmClear = false;
    refresh();
    fit();
  };
  question.readOnlyChangedCallback = () => {
    stopDrawing();
    stopWatch();
    selected = null;
    refresh();
  };

  // the map follows its box (pages, panels opening, the Creator's preview)
  const resize = new ResizeObserver(() => map.invalidateSize());
  resize.observe(mapEl);

  refresh();
  fit();

  return () => {
    destroyed = true;
    stopWatch();
    resize.disconnect();
    map.remove();
    question.valueChangedCallback = undefined;
    question.readOnlyChangedCallback = undefined;
  };
}
