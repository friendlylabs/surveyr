/**
 * The Geo Location question: a point, path or shape captured on a map. Imported by the form and creator entries; the
 * map itself (map.js, with Leaflet) loads only when a form has one of these questions.
 *   { "type": "geolocation", "name": "site", "mode": "location", "requiredAccuracy": 10 }
 * It keeps the legacy widget's settings and answers (geo.js has the answer's shape), so legacy forms and responses
 * open as they were. Added: requiredAccuracy (metres a GPS fix must reach), enableCoordinateEntry (typing latitude and
 * longitude) and showMeasurements (lengths and areas shown and saved).
 */
import { CustomWidgetCollection, ElementFactory, Serializer, SvgRegistry } from "survey-core";
import { t } from "../translate.js";
import "./geolocation.css";

const TYPE = "geolocation";

/** The toolbox icon: a filled outline with no colour of its own, so it takes the toolbox's. */
export const geolocationIcon = '<svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">'
  + '<path fill-rule="evenodd" d="M12 1.25A8.25 8.25 0 0 0 3.75 9.5c0 3.2 2.02 6.48 3.92 8.83a32.8 32.8 0 0 0 3.82 3.98.75.75 0 0 0 1.02 0 32.8 32.8 0 0 0 3.82-3.98c1.9-2.35 3.92-5.63 3.92-8.83A8.25 8.25 0 0 0 12 1.25ZM5.25 9.5a6.75 6.75 0 0 1 13.5 0c0 2.7-1.73 5.6-3.58 7.89A31.6 31.6 0 0 1 12 20.73a31.6 31.6 0 0 1-3.17-3.34C6.98 15.1 5.25 12.2 5.25 9.5ZM12 6.25a3.25 3.25 0 1 0 0 6.5 3.25 3.25 0 0 0 0-6.5ZM10.25 9.5a1.75 1.75 0 1 1 3.5 0 1.75 1.75 0 0 1-3.5 0Z"/>'
  + "</svg>";

const inMode = (...modes) => (obj) => modes.includes(obj.mode || "location");

/** The settings: the legacy widget's, in its order, then the new ones. */
const PROPERTIES = [
  { name: "mode", category: "general", default: "location", choices: ["location", "path", "shape", "multigeometry"], displayName: "Capture Mode" },
  { name: "shapeType", category: "general", default: "polygon", choices: ["polygon", "circle", "rectangle", "circlemarker"], dependsOn: ["mode"], visibleIf: inMode("shape"), displayName: "Shape Type" },
  { name: "enableAutomaticLocation", category: "general", default: true, type: "boolean", dependsOn: ["mode"], visibleIf: inMode("location"), displayName: "Enable Automatic Location" },
  { name: "enableManualPoint", category: "general", default: true, type: "boolean", dependsOn: ["mode"], visibleIf: inMode("location"), displayName: "Enable Manual Point" },
  { name: "enableLocationSearch", category: "general", default: true, type: "boolean", dependsOn: ["mode"], visibleIf: inMode("location"), displayName: "Enable Location Search" },
  { name: "enableManualTrace", category: "general", default: true, type: "boolean", dependsOn: ["mode"], visibleIf: inMode("path"), displayName: "Enable Manual Trace" },
  { name: "enableAutomaticTrace", category: "general", default: false, type: "boolean", dependsOn: ["mode"], visibleIf: inMode("path"), displayName: "Enable Automatic Trace" },
  {
    name: "allowedShapes:itemvalues",
    category: "general",
    default: ["marker", "polyline", "polygon", "circle", "rectangle", "circlemarker"],
    dependsOn: ["mode"],
    visibleIf: inMode("multigeometry"),
    displayName: "Allowed Shapes",
  },
  { name: "defaultZoom:number", category: "map", default: 13, displayName: "Default Zoom Level" },
  { name: "defaultLatitude:number", category: "map", default: 0, displayName: "Default Latitude" },
  { name: "defaultLongitude:number", category: "map", default: 0, displayName: "Default Longitude" },
  { name: "mapHeight:number", category: "map", default: 400, displayName: "Map Height (px)" },
  { name: "tileLayerUrl", category: "map", default: "https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", displayName: "Tile Layer URL" },
  { name: "tileLayerAttribution", category: "map", default: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>', displayName: "Tile Layer Attribution" },
  {
    name: "requiredAccuracy:number",
    category: "general",
    default: 0,
    minValue: 0,
    dependsOn: ["mode", "enableAutomaticLocation", "enableAutomaticTrace"],
    visibleIf: (obj) => (obj.mode === "location" && obj.enableAutomaticLocation) || (obj.mode === "path" && obj.enableAutomaticTrace),
    displayName: "Required GPS Accuracy (m, 0 for any)",
  },
  { name: "enableCoordinateEntry", category: "general", default: true, type: "boolean", dependsOn: ["mode"], visibleIf: inMode("location"), displayName: "Enable Typing Coordinates" },
  { name: "showMeasurements", category: "general", default: true, type: "boolean", dependsOn: ["mode"], visibleIf: inMode("path", "shape", "multigeometry"), displayName: "Show Length and Area" },
];

/** Settings that change how the map works: the map is drawn again when one changes (in the builder). */
const REDRAW_ON = new Set(PROPERTIES.map((property) => property.name.split(":")[0]));

/** Each question's mounted map: { teardown, root, pending }. */
const mounted = new WeakMap();

/** Draws the question's map in `root` once map.js has loaded. */
function draw(question, root) {
  const state = { teardown: null, root, cancelled: false };
  mounted.set(question, state);
  root.classList.add("surveyr-geo--loading");
  import("./map.js").then(({ mount }) => {
    if (state.cancelled || !root.isConnected) return;
    root.classList.remove("surveyr-geo--loading");
    state.teardown = mount(question, root);
  }).catch((err) => {
    console.error(err);
    root.classList.remove("surveyr-geo--loading");
    root.textContent = t("The map couldn't be loaded. Reload the page to try again.");
  });
}

function undraw(question) {
  const state = mounted.get(question);
  if (!state) return;
  state.cancelled = true;
  state.teardown?.();
  mounted.delete(question);
}

const widget = {
  name: TYPE,
  title: "Geo Location",
  iconName: "icon-geolocation",
  widgetIsLoaded: () => true,
  isFit: (question) => question.getType() === TYPE,
  htmlTemplate: '<div class="surveyr-geo"></div>',
  activatedByChanged() {
    if (Serializer.findClass(TYPE)) return;
    Serializer.addClass(TYPE, [], null, "empty");
    ElementFactory.Instance.registerCustomQuestion?.(TYPE);
    Serializer.addProperties(TYPE, PROPERTIES);
  },
  afterRender(question, el) {
    undraw(question);
    const root = el.classList?.contains("surveyr-geo") ? el : el.querySelector(".surveyr-geo") || el;
    draw(question, root);
    // the builder: a changed setting draws the map again
    question.__surveyrGeoRedraw ??= (_, options) => {
      const state = mounted.get(question);
      if (!state || !REDRAW_ON.has(options.name)) return;
      undraw(question);
      draw(question, state.root);
    };
    question.onPropertyChanged.remove(question.__surveyrGeoRedraw);
    question.onPropertyChanged.add(question.__surveyrGeoRedraw);
  },
  willUnmount(question) {
    undraw(question);
    if (question.__surveyrGeoRedraw) question.onPropertyChanged.remove(question.__surveyrGeoRedraw);
  },
  pdfQuestionType: "text",
};

SvgRegistry.registerIconFromSvg?.("geolocation", geolocationIcon);
CustomWidgetCollection.Instance.addCustomWidget(widget, "customtype");
