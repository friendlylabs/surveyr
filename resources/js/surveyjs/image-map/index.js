/**
 * The Image map question: a picture with parts drawn on it (hotspots), each one a choice, picked by clicking it. Imported
 * by the form and creator entries; the builder draws the parts in its hotspot editor (editor.js). Its type is "hotspot":
 * survey-core keeps "imagemap" for an unfinished question of its own, which would take that name's place.
 *   { "type": "hotspot", "name": "pain", "imageLink": "/form/…/assets/…", "multiSelect": true,
 *     "choices": [{ "value": "shoulder_left", "text": "Left shoulder", "shape": "polygon", "coords": [0.61, 0.2, …] }] }
 * It's an image picker underneath (one choice, or several with multiSelect), so answers, logic, charts, filters, exports
 * and translations treat it as a choice question. A part's coords are fractions of the picture's width and height, so
 * they fit it at any size: a rectangle [x1, y1, x2, y2], a circle [cx, cy, r] (r of the width), a polygon
 * [x, y, x, y, …].
 * The picture is an ordinary image (PNG, JPG, WebP), never SVG markup: the parts are drawn by this code from numbers.
 * Picked parts take the form theme's colour; parts are reachable with the keyboard and named for screen readers.
 */
import { CustomWidgetCollection, ElementFactory, ItemValue, QuestionImagePickerModel, Serializer, SvgRegistry } from "survey-core";
import { t } from "../translate.js";
import "./image-map.css";

const TYPE = "hotspot";
const SVG = "http://www.w3.org/2000/svg";

/**
 * The toolbox icon: a picture's frame with a part drawn in it (tinted, outlined, a handle at each corner), as the
 * hotspot editor draws one. Filled shapes with no colour of their own, so it takes the toolbox's.
 */
export const imageMapIcon = '<svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">'
  + '<path fill-rule="evenodd" d="M4.5 3.25A2.25 2.25 0 0 0 2.25 5.5v13a2.25 2.25 0 0 0 2.25 2.25h15a2.25 2.25 0 0 0 2.25-2.25v-13a2.25 2.25 0 0 0-2.25-2.25h-15ZM3.75 5.5c0-.41.34-.75.75-.75h15c.41 0 .75.34.75.75v13c0 .41-.34.75-.75.75h-15a.75.75 0 0 1-.75-.75v-13Z"/>'
  + '<path fill-opacity=".3" d="M7.5 8.5 15.5 7 17 15 9 16.5Z"/>'
  + '<path fill-rule="evenodd" d="M6.62 7.9 16.1 6.12l1.78 9.48-9.48 1.78ZM8.38 9.1l6.52-1.22 1.22 6.52-6.52 1.22Z"/>'
  + '<path d="M6.4 7.4h2.2v2.2h-2.2ZM14.4 5.9h2.2v2.2h-2.2ZM15.9 13.9h2.2v2.2h-2.2ZM7.9 15.4h2.2v2.2h-2.2Z"/>'
  + "</svg>";

/** The image picker's settings that don't apply to a picture with parts. */
const HIDDEN = [
  "choices", "choicesByUrl", "choicesFromQuestion", "choicesFromQuestionMode", "choicesOrder", "choicesVisibleIf", "choicesEnableIf",
  "showOtherItem", "otherText", "showNoneItem", "noneText", "showRefuseItem", "showDontKnowItem", "otherPlaceholder", "otherErrorText",
  "storeOthersAsComment", "contentMode", "imageFit", "imageHeight", "imageWidth", "minImageWidth", "minImageHeight", "maxImageWidth",
  "maxImageHeight", "colCount", "showLabel", "hideIfChoicesEmpty", "separateSpecialChoices", "showCommentArea",
];

/** A part: a choice with its shape and coords. */
class HotspotPart extends ItemValue {
  getType() {
    return "hotspotpart";
  }

  get shape() {
    return this.getPropertyValue("shape", "polygon");
  }

  set shape(value) {
    this.setPropertyValue("shape", value);
  }

  get coords() {
    return this.getPropertyValue("coords");
  }

  set coords(value) {
    this.setPropertyValue("coords", value);
  }
}

/** The question: an image picker whose choices are parts. */
class QuestionHotspotModel extends QuestionImagePickerModel {
  getType() {
    return TYPE;
  }

  getItemValueType() {
    return "hotspotpart";
  }

  get imageLink() {
    return this.getPropertyValue("imageLink", "");
  }

  set imageLink(value) {
    this.setPropertyValue("imageLink", value);
  }
}

/** Registers the part and the question; done once, before any survey or the builder exists. */
function register() {
  if (Serializer.findClass(TYPE)) return;
  Serializer.addClass("hotspotpart", [
    { name: "shape", default: "polygon", choices: ["polygon", "rect", "circle"], visible: false },
    { name: "coords", visible: false },
  ], (value) => new HotspotPart(value), "itemvalue");
  Serializer.addClass(TYPE, [
    { name: "imageLink", category: "general", visible: false },
    { name: "choices:hotspotpart[]", visible: false },
    ...HIDDEN.filter((name) => name !== "choices").map((name) => ({ name, visible: false })),
  ], () => new QuestionHotspotModel(""), "imagepicker");
  ElementFactory.Instance.registerElement(TYPE, (name) => new QuestionHotspotModel(name));
}

/** A part's shape as SVG, in the picture's own pixels (w × h), or null when its coords don't fit its shape. */
function shapeOf(item, w, h) {
  const coords = Array.isArray(item.coords) ? item.coords.map(Number) : [];
  if (coords.some((value) => !Number.isFinite(value))) return null;
  if (item.shape === "rect" && coords.length === 4) {
    const [x1, y1, x2, y2] = coords;
    const rect = document.createElementNS(SVG, "rect");
    rect.setAttribute("x", Math.min(x1, x2) * w);
    rect.setAttribute("y", Math.min(y1, y2) * h);
    rect.setAttribute("width", Math.abs(x2 - x1) * w);
    rect.setAttribute("height", Math.abs(y2 - y1) * h);
    return rect;
  }
  if (item.shape === "circle" && coords.length === 3) {
    const circle = document.createElementNS(SVG, "circle");
    circle.setAttribute("cx", coords[0] * w);
    circle.setAttribute("cy", coords[1] * h);
    circle.setAttribute("r", coords[2] * w);
    return circle;
  }
  if (coords.length >= 6 && coords.length % 2 === 0) {
    const polygon = document.createElementNS(SVG, "polygon");
    const points = [];
    for (let i = 0; i < coords.length; i += 2) points.push(`${coords[i] * w},${coords[i + 1] * h}`);
    polygon.setAttribute("points", points.join(" "));
    return polygon;
  }
  return null;
}

/** Whether a choice is picked. */
function isPicked(question, value) {
  const answer = question.value;
  return question.multiSelect ? Array.isArray(answer) && answer.some((item) => item == value) : answer == value;
}

/** Picks a part, or unpicks it (several at once with multiSelect; with one, picking another replaces it). */
function toggle(question, value) {
  if (question.multiSelect) {
    const answer = Array.isArray(question.value) ? [...question.value] : [];
    const index = answer.findIndex((item) => item == value);
    if (index >= 0) answer.splice(index, 1);
    else answer.push(value);
    question.value = answer.length ? answer : undefined;
  } else {
    question.value = isPicked(question, value) ? undefined : value;
  }
}

/** Draws one question's picture and parts in `root`; returns its teardown. */
function mount(question, root) {
  const design = !!question.isDesignMode;
  const interactive = () => !question.isReadOnly && !design;
  root.innerHTML = "";

  if (!question.imageLink) {
    root.innerHTML = `<div class="surveyr-imagemap__empty">${design ? t("Add a picture and draw its parts with Edit image map.") : t("No picture yet.")}</div>`;
    return () => {};
  }

  const frame = document.createElement("div");
  frame.className = "surveyr-imagemap__frame";
  const image = document.createElement("img");
  image.className = "surveyr-imagemap__image";
  image.alt = "";
  image.src = question.imageLink;
  const svg = document.createElementNS(SVG, "svg");
  svg.setAttribute("class", "surveyr-imagemap__parts");
  svg.setAttribute("role", question.multiSelect ? "group" : "radiogroup");
  svg.setAttribute("aria-label", question.processedTitle || question.title || question.name);
  frame.append(image, svg);
  const summary = document.createElement("p");
  summary.className = "surveyr-imagemap__summary";
  summary.setAttribute("aria-live", "polite");
  root.append(frame, summary);

  const parts = new Map();

  /** The parts, drawn over the picture once its size is known. */
  function drawParts() {
    const w = image.naturalWidth || 1000;
    const h = image.naturalHeight || 1000;
    svg.setAttribute("viewBox", `0 0 ${w} ${h}`);
    svg.replaceChildren();
    parts.clear();
    question.visibleChoices.forEach((item) => {
      const shape = shapeOf(item, w, h);
      if (!shape) return;
      shape.classList.add("surveyr-imagemap__part");
      shape.setAttribute("role", question.multiSelect ? "checkbox" : "radio");
      shape.setAttribute("aria-label", item.text);
      shape.dataset.value = item.value;
      if (interactive()) shape.setAttribute("tabindex", "0");
      const title = document.createElementNS(SVG, "title");
      title.textContent = item.text;
      shape.appendChild(title);
      svg.appendChild(shape);
      parts.set(String(item.value), shape);
    });
    showValue();
  }

  /** Marks the picked parts and names them under the picture. */
  function showValue() {
    const picked = [];
    question.visibleChoices.forEach((item) => {
      const on = isPicked(question, item.value);
      const shape = parts.get(String(item.value));
      if (shape) {
        shape.classList.toggle("surveyr-imagemap__part--picked", on);
        shape.setAttribute("aria-checked", on ? "true" : "false");
      }
      if (on) picked.push(item.text);
    });
    summary.textContent = picked.length
      ? picked.join(", ")
      : question.isReadOnly && !design ? t("Nothing picked") : t("Tap a part of the picture.");
    summary.classList.toggle("surveyr-imagemap__summary--hint", !picked.length);
  }

  const pick = (target) => {
    const shape = target.closest?.(".surveyr-imagemap__part");
    if (!shape || !interactive()) return;
    const item = question.visibleChoices.find((choice) => String(choice.value) === shape.dataset.value);
    if (item) toggle(question, item.value);
  };
  svg.addEventListener("click", (e) => pick(e.target));
  svg.addEventListener("keydown", (e) => {
    if (e.key !== "Enter" && e.key !== " ") return;
    e.preventDefault();
    pick(e.target);
  });

  if (image.complete && image.naturalWidth) drawParts();
  else image.addEventListener("load", drawParts, { once: true });
  image.addEventListener("error", () => {
    summary.textContent = t("The picture couldn't be loaded.");
  }, { once: true });

  question.valueChangedCallback = showValue;
  question.readOnlyChangedCallback = drawParts;
  const redraw = (_, options) => {
    if (["choices", "imageLink", "multiSelect"].includes(options.name)) {
      if (options.name === "imageLink") image.src = question.imageLink;
      else drawParts();
    }
  };
  question.onPropertyChanged.add(redraw);

  return () => {
    question.valueChangedCallback = undefined;
    question.readOnlyChangedCallback = undefined;
    question.onPropertyChanged.remove(redraw);
  };
}

const teardowns = new WeakMap();

const widget = {
  name: TYPE,
  title: "Image map",
  iconName: "icon-hotspot",
  widgetIsLoaded: () => true,
  isFit: (question) => question.getType() === TYPE,
  htmlTemplate: '<div class="surveyr-imagemap"></div>',
  activatedByChanged: register,
  afterRender(question, el) {
    teardowns.get(question)?.();
    const root = el.classList?.contains("surveyr-imagemap") ? el : el.querySelector(".surveyr-imagemap") || el;
    teardowns.set(question, mount(question, root));
  },
  willUnmount(question) {
    teardowns.get(question)?.();
    teardowns.delete(question);
  },
  pdfQuestionType: "checkbox",
};

SvgRegistry.registerIconFromSvg?.("hotspot", imageMapIcon);
CustomWidgetCollection.Instance.addCustomWidget(widget, "customtype");
