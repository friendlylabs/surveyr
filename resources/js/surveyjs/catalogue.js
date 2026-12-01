/**
 * The element types as this builder has them, read from SurveyJS's live Serializer, for the Creator assistant
 * (app/Support/Copilot/Catalogue.php): the server looks a type up only when the model asks (describe_type) and checks
 * every edit against it, so the model's view of the custom questions, input masks and every standard type matches the
 * code. Built once per page; posted with each request (bytes to our server, never the model's tokens).
 *   surveyjs.buildCatalogue()   { types: { "<type>": { kind, names, props, hints } } }
 * A property: { name, type?, choices?, default?, when?, hint?, nested? }. "when" is worked out by trying each value of
 * the one property it depends on; maskSettings is expanded per maskType. The theme's survey properties (the Theme
 * category) and hidden ones are left out.
 */
import { ElementFactory, Serializer } from "survey-core";
import { normalise } from "./theme.js";

/** Hand-written notes the metadata can't give, by "type" or "type.property" (or "class.property" for nested ones). */
const HINTS = {
  "text.inputType": "date, time and datetime-local use this builder's own picker",
  "patternmask.pattern": "9 a digit, a a letter, # a digit or letter, \\ escapes the next character",
  "datetimemask.pattern": "e.g. mm/dd/yyyy or HH:MM; m month, d day, y year, H hour, M minute",
  geolocation: "mode picks what is captured: location (a point), path (a line), shape (one area), multigeometry (several shapes). The answer is GeoJSON-like, set by the map.",
  microphone: "answer: [{name, type, content, duration}], uploaded like a file question's; maxDuration 0 means no limit",
};

/** Properties never offered: kept by the builder itself. */
const NEVER = new Set(["storeDataAsText"]);

/** Choices listed at most per property. */
const MAX_CHOICES = 30;

let built = null;

/** The catalogue (built on first use). */
export function buildCatalogue() {
  if (built) return built;

  const themeKeys = new Set(Object.keys(normalise({})));
  const questionNames = new Set(Serializer.getProperties("question").map((prop) => prop.name));
  const types = {};

  const add = (type, kind, own) => {
    if (!Serializer.findClass(type)) return;
    const all = Serializer.getProperties(type).filter((prop) => keep(type, prop, themeKeys));
    types[type] = {
      kind,
      names: all.map((prop) => prop.name),
      props: all.filter((prop) => own(prop)).map((prop) => describe(type, prop)),
      hints: HINTS[type] ? [HINTS[type]] : [],
    };
  };

  add("question", "question", () => true);
  ElementFactory.Instance.getAllTypes().forEach((type) => add(type, "question", (prop) => !questionNames.has(prop.name)));
  add("panel", "panel", () => true);
  add("page", "page", () => true);
  add("survey", "survey", () => true);

  built = { types };
  return built;
}

/** Whether a property is offered: serialised, visible, not the theme's, not one the builder keeps to itself. */
function keep(type, prop, themeKeys) {
  if (prop.isSerializable === false || prop.visible === false || NEVER.has(prop.name)) return false;
  return !(type === "survey" && themeKeys.has(prop.name));
}

/** One property's entry. */
function describe(type, prop) {
  const entry = { name: prop.name };
  if (prop.type && prop.type !== "string") entry.type = prop.type;
  const choices = choicesOf(type, prop);
  if (choices) entry.choices = choices;
  const fallback = prop.defaultValue;
  if (fallback !== undefined && fallback !== null && fallback !== "" && typeof fallback !== "object") entry.default = fallback;
  const when = whenOf(type, prop);
  if (when) entry.when = when;
  const hint = HINTS[`${type}.${prop.name}`];
  if (hint) entry.hint = hint;
  if (prop.name === "maskSettings") entry.nested = masks(type);
  return entry;
}

/** A property's allowed values, when it has a plain list. */
function choicesOf(type, prop) {
  let list;
  try {
    list = prop.getChoices?.(sample(type)) ?? prop.choices;
  } catch {
    list = prop.choices;
  }
  if (!Array.isArray(list) || !list.length || list.length > MAX_CHOICES) return null;
  const values = list.map((item) => (item && typeof item === "object" ? item.value : item));
  return values.every((value) => ["string", "number", "boolean"].includes(typeof value)) ? values : null;
}

/**
 * When a property applies, as "other=value|value": tried for each value of the one property it depends on (a list of
 * choices, or true / false), when it shows for some of them and not all.
 */
function whenOf(type, prop) {
  const depends = [].concat(prop.dependsOn || []);
  if (typeof prop.visibleIf !== "function" || depends.length !== 1) return null;
  const other = Serializer.findProperty(type, depends[0]);
  if (!other) return null;
  const values = other.type === "boolean" ? [true, false] : choicesOf(type, other);
  if (!values) return null;
  const shown = values.filter((value) => {
    try {
      const obj = Serializer.createClass(type);
      obj[other.name] = value;
      return !!prop.visibleIf(obj);
    } catch {
      return true;
    }
  });
  return shown.length && shown.length < values.length ? `${other.name}=${shown.join("|")}` : null;
}

/** Input mask settings, per maskType: each mask class's properties. */
function masks(type) {
  const maskType = Serializer.findProperty(type, "maskType");
  const kinds = (choicesOf(type, maskType) || []).filter((kind) => kind !== "none" && Serializer.findClass(`${kind}mask`));
  const classes = {};
  kinds.forEach((kind) => {
    const name = `${kind}mask`;
    classes[kind] = Serializer.getProperties(name)
      .filter((prop) => prop.isSerializable !== false && prop.visible !== false)
      .map((prop) => describe(name, prop));
  });
  return { by: "maskType", classes };
}

/** One instance of each type, to read choices that depend on it. */
const samples = new Map();
function sample(type) {
  if (!samples.has(type)) {
    try {
      samples.set(type, Serializer.createClass(type));
    } catch {
      samples.set(type, null);
    }
  }
  return samples.get(type);
}
