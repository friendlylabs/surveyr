/**
 * The Geo Location question's geometry, without the map: its answer (the legacy widget's shapes, kept as they were) to
 * and from plain features, and lengths and areas measured on the globe.
 * Answer: a geometry, or a GeometryCollection of them when there are several.
 *   { type: "Point", coordinates: [lng, lat], properties?: { accuracy } }
 *   { type: "Point", coordinates: [lng, lat], properties: { radius, shapeType: "circle" | "circlemarker" } }
 *   { type: "LineString", coordinates: [[lng, lat], …], properties?: { length } }
 *   { type: "Polygon", coordinates: [[[lng, lat], …, first]], properties: { shapeType: "polygon" | "rectangle", area } }
 * radius, length and accuracy are metres, area square metres; length and area are added when measuring is on.
 * Feature: { kind: point | circlemarker | circle | line | polygon | rectangle, points: [[lat, lng], …], radius?, accuracy? }
 */

const EARTH_RADIUS = 6378137;
const rad = (degrees) => (degrees * Math.PI) / 180;

/** Metres between two [lat, lng] points (haversine). */
export function distance([lat1, lng1], [lat2, lng2]) {
  const a = Math.sin(rad(lat2 - lat1) / 2) ** 2 + Math.cos(rad(lat1)) * Math.cos(rad(lat2)) * Math.sin(rad(lng2 - lng1) / 2) ** 2;
  return 2 * EARTH_RADIUS * Math.asin(Math.min(1, Math.sqrt(a)));
}

/** A path's length in metres. */
export function pathLength(points) {
  let total = 0;
  for (let i = 1; i < points.length; i++) total += distance(points[i - 1], points[i]);
  return total;
}

/** A ring's area in square metres, on the sphere. */
export function ringArea(points) {
  if (points.length < 3) return 0;
  let total = 0;
  for (let i = 0; i < points.length; i++) {
    const [lat1, lng1] = points[i];
    const [lat2, lng2] = points[(i + 1) % points.length];
    total += rad(lng2 - lng1) * (2 + Math.sin(rad(lat1)) + Math.sin(rad(lat2)));
  }
  return Math.abs((total * EARTH_RADIUS * EARTH_RADIUS) / 2);
}

/** The four corners of the box two opposite corners span, going round. */
export function boxCorners([lat1, lng1], [lat2, lng2]) {
  return [[lat1, lng1], [lat1, lng2], [lat2, lng2], [lat2, lng1]];
}

/** A feature's length (lines) or area (shapes), for showing; null for points. */
export function measure(feature) {
  if (feature.kind === "line") return { length: pathLength(feature.points) };
  if (feature.kind === "polygon" || feature.kind === "rectangle") return { area: ringArea(feature.points) };
  if (feature.kind === "circle") return { area: Math.PI * feature.radius ** 2 };
  return null;
}

const round = (value, places) => Math.round(value * 10 ** places) / 10 ** places;
const pair = ([lat, lng]) => [round(lng, 7), round(lat, 7)];

/** One feature as the answer's geometry; `measured` adds length / area. */
export function toGeometry(feature, measured) {
  const { kind, points } = feature;
  if (kind === "point") {
    const accuracy = Number.isFinite(feature.accuracy) ? { properties: { accuracy: round(feature.accuracy, 1) } } : {};
    return { type: "Point", coordinates: pair(points[0]), ...accuracy };
  }
  if (kind === "circle" || kind === "circlemarker") {
    return { type: "Point", coordinates: pair(points[0]), properties: { radius: round(feature.radius, 2), shapeType: kind } };
  }
  if (kind === "line") {
    return { type: "LineString", coordinates: points.map(pair), ...(measured ? { properties: { length: round(pathLength(points), 1) } } : {}) };
  }
  const ring = points.map(pair);
  ring.push(ring[0]);
  return {
    type: "Polygon",
    coordinates: [ring],
    properties: { shapeType: kind, ...(measured ? { area: round(ringArea(points), 1) } : {}) },
  };
}

/** The features as the answer: null, one geometry, or a GeometryCollection. */
export function toValue(features, measured) {
  const geometries = features.filter(isComplete).map((feature) => toGeometry(feature, measured));
  if (!geometries.length) return null;
  return geometries.length === 1 ? geometries[0] : { type: "GeometryCollection", geometries };
}

/** Whether a feature has the points it needs to be kept. */
export function isComplete(feature) {
  const need = { line: 2, polygon: 3, rectangle: 4 }[feature.kind] ?? 1;
  return feature.points.length >= need && (feature.kind !== "circle" || feature.radius > 0);
}

const latLng = (coordinate) => {
  const [lng, lat] = Array.isArray(coordinate) ? coordinate.map(Number) : [];
  return Number.isFinite(lat) && Number.isFinite(lng) ? [lat, lng] : null;
};

/** One geometry as a feature, or null when it can't be read. */
function fromGeometry(geometry) {
  if (!geometry || typeof geometry !== "object") return null;
  const properties = geometry.properties && typeof geometry.properties === "object" ? geometry.properties : {};
  if (geometry.type === "Point") {
    const point = latLng(geometry.coordinates);
    if (!point) return null;
    if (properties.shapeType === "circle" || properties.shapeType === "circlemarker") {
      return { kind: properties.shapeType, points: [point], radius: Number(properties.radius) || 10 };
    }
    const accuracy = properties.accuracy === undefined || properties.accuracy === null ? NaN : Number(properties.accuracy);
    return { kind: "point", points: [point], ...(Number.isFinite(accuracy) ? { accuracy } : {}) };
  }
  if (geometry.type === "LineString") {
    const points = (geometry.coordinates || []).map(latLng).filter(Boolean);
    return points.length >= 2 ? { kind: "line", points } : null;
  }
  if (geometry.type === "Polygon") {
    const points = ((geometry.coordinates || [])[0] || []).map(latLng).filter(Boolean);
    const [first, last] = [points[0], points[points.length - 1]];
    if (points.length > 1 && first[0] === last[0] && first[1] === last[1]) points.pop();
    if (points.length < 3) return null;
    return { kind: properties.shapeType === "rectangle" && points.length === 4 ? "rectangle" : "polygon", points };
  }
  return null;
}

/** The answer as features (a GeometryCollection gives one each). */
export function fromValue(value) {
  if (!value || typeof value !== "object") return [];
  const geometries = value.type === "GeometryCollection" ? value.geometries || [] : [value];
  return geometries.map(fromGeometry).filter(Boolean);
}

/** Metres for people: 850 m, 1.24 km. */
export function formatLength(metres) {
  return metres < 1000 ? `${Math.round(metres)} m` : `${(metres / 1000).toFixed(metres < 10000 ? 2 : 1)} km`;
}

/** Square metres for people: 420 m², 2.35 ha, 12.4 km². */
export function formatArea(squareMetres) {
  if (squareMetres < 10000) return `${Math.round(squareMetres)} m²`;
  if (squareMetres < 1000000) return `${(squareMetres / 10000).toFixed(2)} ha`;
  return `${(squareMetres / 1000000).toFixed(squareMetres < 10000000 ? 2 : 1)} km²`;
}

/**
 * Latitude and longitude typed by hand: "-6.7924, 39.2083", "-6.7924 39.2083", or with N / S / E / W
 * ("6.7924 S, 39.2083 E"). Returns [lat, lng] or null.
 */
export function parseCoordinates(text) {
  const parts = String(text).trim().toUpperCase().match(/-?\d+(?:\.\d+)?\s*[NSEW]?/g);
  if (!parts || parts.length !== 2) return null;
  const read = (part) => {
    const number = parseFloat(part);
    return /[SW]/.test(part) ? -Math.abs(number) : number;
  };
  let [lat, lng] = parts.map(read);
  // "39.2 E, 6.7 S": longitude first
  if (/[EW]/.test(parts[0]) && /[NS]/.test(parts[1])) [lat, lng] = [lng, lat];
  return Math.abs(lat) <= 90 && Math.abs(lng) <= 180 ? [lat, lng] : null;
}
