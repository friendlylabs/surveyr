/**
 * The Image map's hotspot editor, mounted in a box (the Creator's side panel page, panel.js): the drawing tools above
 * the picture (select, pan, rectangle, circle, polygon), the view tools below it (zoom out, fit, in; replace the picture,
 * uploaded through the builder), and the parts under those, one row each with a preview of its outline, its name and
 * its value. The wheel zooms around the pointer; the hand tool, Space held or the middle button pans (where parts can
 * only be looked at, any drag does). Parts are drawn with a tool, then moved or reshaped with the select tool (drag a
 * part, or its handles); the selected one carries its handles and its name on the picture. A row's name or value is
 * edited in place by double-clicking it (or Enter on the row); Delete, or the row's bin, removes a part. A selected part
 * can be duplicated (Ctrl+D), copied mirrored onto the picture's other side ("left" and "right" swapped in its name),
 * flipped or turned a quarter about its middle; a circle only copies. Every change
 * lands in the question at once (the picture, and the parts as its choices), so the builder's undo takes it back; a
 * part's translated names are kept, only its default name follows the list. With `viewOnly` (a small screen) it only
 * shows: the picture and its parts, a tapped part's name, and zoom.
 *   const editor = mountImageMapEditor(box, question, { upload: async (file) => url, viewOnly });
 *   editor.destroy();
 * Coordinates are kept in the picture's own pixels while editing and stored as fractions of its size (4 decimals).
 */
import { t, escape } from "../translate.js";
import { ICONS } from "./icons.js";

const SVG = "http://www.w3.org/2000/svg";

/** The smallest part that counts as drawn, in picture pixels. */
const MIN_SIZE = 6;

/**
 * The zoom buttons' steps; 1 fits the picture in the canvas, the last is the most it zooms (the wheel zooms freely
 * between).
 */
const ZOOMS = [1, 1.5, 2, 3, 4];
const MAX_ZOOM = ZOOMS[ZOOMS.length - 1];

/** How far a press may move and still be a tap (a part picked) rather than a pan, in screen pixels. */
const TAP_SLOP = 4;

/** A value made from a name: lower case, words joined by underscores. */
function valueFrom(name) {
  return String(name).normalize("NFKD").replace(/[̀-ͯ]/g, "").toLowerCase().replace(/[^a-z0-9]+/g, "_").replace(/^_+|_+$/g, "") || "part";
}

/** A part's default name, whatever language object its text is kept in. */
function defaultText(text) {
  if (text && typeof text === "object") return String(text.default ?? Object.values(text)[0] ?? "");
  return text == null ? "" : String(text);
}

/** A part as SVG, in picture pixels; a polygon being drawn is an open line, running on to the pointer. */
function shapeElement(part) {
  const [a, b] = part.points;
  if (part.shape === "rect") {
    const rect = document.createElementNS(SVG, "rect");
    rect.setAttribute("x", Math.min(a[0], b[0]));
    rect.setAttribute("y", Math.min(a[1], b[1]));
    rect.setAttribute("width", Math.abs(b[0] - a[0]));
    rect.setAttribute("height", Math.abs(b[1] - a[1]));
    return rect;
  }
  if (part.shape === "circle") {
    const circle = document.createElementNS(SVG, "circle");
    circle.setAttribute("cx", a[0]);
    circle.setAttribute("cy", a[1]);
    circle.setAttribute("r", Math.hypot(b[0] - a[0], b[1] - a[1]));
    return circle;
  }
  const points = part.closed === false && part.preview ? [...part.points, part.preview] : part.points;
  const polygon = document.createElementNS(SVG, part.closed === false ? "polyline" : "polygon");
  polygon.setAttribute("points", points.map((point) => point.join(",")).join(" "));
  return polygon;
}

/** A part's bounds in picture pixels: [left, top, right, bottom]. */
function boundsOf(part) {
  if (part.shape === "circle") {
    const [[cx, cy], [ex, ey]] = part.points;
    const r = Math.hypot(ex - cx, ey - cy);
    return [cx - r, cy - r, cx + r, cy + r];
  }
  const xs = part.points.map((point) => point[0]);
  const ys = part.points.map((point) => point[1]);
  return [Math.min(...xs), Math.min(...ys), Math.max(...xs), Math.max(...ys)];
}

/** A small picture of a part's outline, for its row: square, centred on the part, so its proportions show. */
function thumbnail(part) {
  const [x1, y1, x2, y2] = boundsOf(part);
  const size = Math.max(x2 - x1, y2 - y1, 1);
  const pad = size * 0.15;
  const svg = document.createElementNS(SVG, "svg");
  svg.setAttribute("class", "pc-imagemap-thumb");
  svg.setAttribute("aria-hidden", "true");
  const cx = (x1 + x2) / 2;
  const cy = (y1 + y2) / 2;
  svg.setAttribute("viewBox", `${cx - size / 2 - pad} ${cy - size / 2 - pad} ${size + pad * 2} ${size + pad * 2}`);
  const shape = shapeElement(part);
  shape.classList.add("pc-imagemap-part");
  svg.appendChild(shape);
  return svg;
}

/**
 * Mounts the editor on a question in `box`; returns its teardown. It keeps the parts in picture pixels ({value, text
 * (as stored, maybe translated), name (default text), shape, points}) and notes when the question is changed by the
 * editor itself, not by an undo.
 */
export function mountImageMapEditor(box, question, { upload, viewOnly = false }) {
  let body = null;
  let canvas;
  let list;
  let notice;
  let count;
  let image = question.imageLink || "";
  let width = 0;
  let height = 0;
  let parts = [];
  let tool = "select";
  let selected = -1;
  let draft = null;
  let drag = null;
  let pan = null;
  let spaceHeld = false;
  let zoom = 1;
  let committing = false;

  const button = (attributes, name, label) => `<button type="button" class="pc-imagemap-tool" ${attributes} aria-label="${escape(label)}" title="${escape(label)}">${ICONS[name]}</button>`;
  const pictureInput = '<input type="file" accept="image/png,image/jpeg,image/webp,image/gif" class="sr-only" data-picture>';

  /** The question's parts, read into picture pixels once the picture's size is known. */
  function readParts() {
    parts = (question.choices || []).map((item) => {
      const json = item.toJSON ? item.toJSON() : item;
      const coords = Array.isArray(json.coords) ? json.coords.map(Number) : [];
      const shape = ["rect", "circle", "polygon"].includes(json.shape) ? json.shape : "polygon";
      let points;
      if (shape === "circle" && coords.length === 3) points = [[coords[0] * width, coords[1] * height], [(coords[0] + coords[2]) * width, coords[1] * height]];
      else if (shape === "rect" && coords.length === 4) points = [[coords[0] * width, coords[1] * height], [coords[2] * width, coords[3] * height]];
      else points = [];
      if (shape === "polygon") for (let i = 0; i + 1 < coords.length; i += 2) points.push([coords[i] * width, coords[i + 1] * height]);
      return { value: String(json.value ?? ""), text: json.text, name: defaultText(json.text ?? json.value), shape, points };
    }).filter((part) => part.points.length >= (part.shape === "polygon" ? 3 : 2));
  }

  /** Fills the box. */
  function build() {
    body = box;
    body.classList.add("pc-imagemap-editor");
    body.classList.toggle("pc-imagemap-editor--view", viewOnly);
    body.setAttribute("role", "group");
    body.setAttribute("aria-label", t("Image map"));
    body.innerHTML = `
      <div class="pc-imagemap-tools" role="toolbar" aria-label="${escape(t("Drawing tools"))}" data-draw>
        ${button('data-tool="select" aria-pressed="false"', "select", t("Select and move"))}
        ${button('data-tool="pan" aria-pressed="false"', "pan", t("Pan (or hold Space and drag)"))}
        ${button('data-tool="rect" aria-pressed="false"', "rect", t("Rectangle"))}
        ${button('data-tool="circle" aria-pressed="false"', "circle", t("Circle"))}
        ${button('data-tool="polygon" aria-pressed="false"', "polygon", t("Polygon"))}
      </div>
      <div class="pc-imagemap-canvas" data-canvas tabindex="-1"></div>
      <div class="pc-imagemap-tools" role="toolbar" aria-label="${escape(t("View"))}" data-view>
        ${button('data-zoom="out"', "zoomOut", t("Zoom out"))}
        ${button('data-zoom="fit"', "fit", t("Fit the picture"))}
        ${button('data-zoom="in"', "zoomIn", t("Zoom in"))}
        <label class="pc-imagemap-tool" data-replace aria-label="${escape(t("Replace the picture"))}" title="${escape(t("Replace the picture"))}">${ICONS.picture}${pictureInput}</label>
      </div>
      <div class="pc-imagemap-tools" role="toolbar" aria-label="${escape(t("Selected part"))}" data-part-tools hidden>
        ${button('data-act="duplicate"', "duplicate", t("Duplicate (Ctrl+D)"))}
        ${button('data-act="mirror"', "mirror", t("Mirrored copy on the other side"))}
        ${button('data-act="flip-x"', "flipHorizontal", t("Flip horizontally"))}
        ${button('data-act="flip-y"', "flipVertical", t("Flip vertically"))}
        ${button('data-act="rotate-left"', "rotateLeft", t("Rotate left"))}
        ${button('data-act="rotate-right"', "rotateRight", t("Rotate right"))}
        ${button('data-act="remove"', "remove", t("Remove (Delete)"))}
      </div>
      <span class="pc-imagemap-notice" data-notice role="alert"></span>
      <div class="pc-imagemap-side-head"><span>${escape(t("Parts"))}</span><span class="pc-imagemap-count" data-count></span></div>
      <div class="pc-imagemap-list" data-list role="listbox" aria-label="${escape(t("Parts"))}"></div>`;
    canvas = body.querySelector("[data-canvas]");
    list = body.querySelector("[data-list]");
    notice = body.querySelector("[data-notice]");
    count = body.querySelector("[data-count]");
    listen();
    drawCanvas();
    setTool("select");
  }

  /** Says something went wrong, under the picture; cleared by the next tool picked. */
  function warn(message) {
    notice.textContent = message;
  }

  /** The picture, or the prompt to choose one. */
  function drawCanvas() {
    body.querySelectorAll("[data-zoom]").forEach((item) => (item.hidden = !image));
    body.querySelectorAll("[data-tool]").forEach((item) => (item.disabled = !image));
    if (!image && viewOnly) {
      canvas.innerHTML = `<div class="pc-imagemap-empty"><i class="fa-duotone fa-image" aria-hidden="true"></i><strong>${escape(t("No picture yet"))}</strong><span>${escape(t("Add the picture and draw its parts on a larger screen."))}</span></div>`;
      drawList();
      return;
    }
    if (!image) {
      canvas.innerHTML = `<label class="pc-imagemap-empty"><i class="fa-duotone fa-image" aria-hidden="true"></i><strong>${escape(t("Choose a picture"))}</strong><span>${escape(t("A body, a car, a floor plan: any picture whose parts people pick."))}</span><span class="pc-imagemap-choose">${escape(t("Upload"))}</span>${pictureInput}</label>`;
      drawList();
      return;
    }
    canvas.innerHTML = `<div class="pc-imagemap-stage"><img src="${escape(image)}" alt="" draggable="false"><svg xmlns="${SVG}"></svg></div>`;
    const img = canvas.querySelector("img");
    const ready = () => {
      const first = !width;
      width = img.naturalWidth || 1000;
      height = img.naturalHeight || 1000;
      canvas.querySelector("svg").setAttribute("viewBox", `0 0 ${width} ${height}`);
      canvas.style.setProperty("--im-ratio", `${width} / ${height}`);
      setZoom(1);
      if (first) readParts();
      drawShapes();
      drawList();
    };
    if (img.complete && img.naturalWidth) ready();
    else img.addEventListener("load", ready, { once: true });
  }

  /**
   * Zooms the picture, keeping the point under `anchor` (screen coordinates; the canvas's middle by default) where it
   * is; zoomed in, the picture pans inside the canvas. Handles and the name tag keep their size on screen.
   */
  function setZoom(next, anchor) {
    next = Math.min(MAX_ZOOM, Math.max(1, Math.round(next * 100) / 100));
    const stage = canvas.querySelector(".pc-imagemap-stage");
    const view = canvas.getBoundingClientRect();
    const at = anchor || { x: view.left + view.width / 2, y: view.top + view.height / 2 };
    const before = stage?.getBoundingClientRect();
    zoom = next;
    canvas.style.setProperty("--im-zoom", zoom);
    canvas.classList.toggle("pc-imagemap-canvas--zoomed", zoom > 1);
    if (stage && before?.width) {
      const fx = (at.x - before.left) / before.width;
      const fy = (at.y - before.top) / before.height;
      const after = stage.getBoundingClientRect();
      canvas.scrollLeft += after.left + fx * after.width - at.x;
      canvas.scrollTop += after.top + fy * after.height - at.y;
    }
    body.querySelector('[data-zoom="out"]').disabled = zoom <= 1;
    body.querySelector('[data-zoom="fit"]').disabled = zoom === 1;
    body.querySelector('[data-zoom="in"]').disabled = zoom >= MAX_ZOOM;
    drawShapes();
  }

  /** The handles of the selected part: its corners, points, or a circle's centre and edge. */
  function handlesOf(part) {
    if (part.shape === "rect") {
      const [[x1, y1], [x2, y2]] = part.points;
      return [[x1, y1], [x2, y1], [x2, y2], [x1, y2]];
    }
    return part.points;
  }

  /** The selected part's name, in a tag under it (over it at the picture's foot). */
  function nameTag(svg, part, unit) {
    const [x1, y1, x2, y2] = boundsOf(part);
    const tag = document.createElementNS(SVG, "g");
    tag.setAttribute("class", "pc-imagemap-tag");
    const text = document.createElementNS(SVG, "text");
    text.setAttribute("font-size", 11 * unit);
    text.textContent = part.name || part.value;
    const box = document.createElementNS(SVG, "rect");
    box.setAttribute("rx", 4 * unit);
    tag.append(box, text);
    svg.appendChild(tag);
    const textWidth = text.getComputedTextLength();
    const padX = 6 * unit;
    const tagWidth = textWidth + padX * 2;
    const tagHeight = 18 * unit;
    const gap = 6 * unit;
    let x = Math.min(Math.max((x1 + x2) / 2 - tagWidth / 2, 0), width - tagWidth);
    let y = y2 + gap + tagHeight > height ? y1 - gap - tagHeight : y2 + gap;
    y = Math.max(0, y);
    box.setAttribute("x", x);
    box.setAttribute("y", y);
    box.setAttribute("width", tagWidth);
    box.setAttribute("height", tagHeight);
    text.setAttribute("x", x + padX);
    text.setAttribute("y", y + tagHeight / 2);
  }

  /** The selected part's actions: shown while a part is selected; a circle neither flips nor turns. */
  function showPartTools() {
    const strip = body?.querySelector("[data-part-tools]");
    if (!strip) return;
    const part = parts[selected];
    strip.hidden = viewOnly || !part || !width;
    strip.querySelectorAll('[data-act^="flip"], [data-act^="rotate"]').forEach((item) => (item.disabled = part?.shape === "circle"));
  }

  /** Draws the parts; handles and the tag keep their size whatever the zoom (picture pixels per screen pixel). */
  function drawShapes() {
    showPartTools();
    const svg = canvas?.querySelector("svg");
    if (!svg || !width) return;
    svg.replaceChildren();
    const unit = width / (svg.getBoundingClientRect().width || width);
    parts.forEach((part, index) => {
      const shape = shapeElement(part);
      shape.classList.add("pc-imagemap-part");
      shape.classList.toggle("pc-imagemap-part--selected", index === selected);
      shape.dataset.part = index;
      svg.appendChild(shape);
    });
    if (draft) {
      const shape = shapeElement(draft);
      shape.classList.add("pc-imagemap-part", "pc-imagemap-part--draft");
      svg.appendChild(shape);
      if (draft.shape === "polygon") {
        draft.points.forEach(([x, y], index) => {
          const point = document.createElementNS(SVG, "rect");
          const size = (index === 0 ? 8 : 6) * unit;
          point.setAttribute("x", x - size / 2);
          point.setAttribute("y", y - size / 2);
          point.setAttribute("width", size);
          point.setAttribute("height", size);
          point.classList.add("pc-imagemap-handle", "pc-imagemap-handle--still");
          svg.appendChild(point);
        });
      }
    }
    const part = parts[selected];
    if (part && tool === "select" && !viewOnly) {
      handlesOf(part).forEach(([x, y], index) => {
        const handle = document.createElementNS(SVG, "rect");
        const size = 7 * unit;
        handle.setAttribute("x", x - size / 2);
        handle.setAttribute("y", y - size / 2);
        handle.setAttribute("width", size);
        handle.setAttribute("height", size);
        handle.classList.add("pc-imagemap-handle");
        handle.dataset.handle = index;
        svg.appendChild(handle);
      });
    }
    if (part && tool === "select" && !drag) nameTag(svg, part, unit);
  }

  function drawList() {
    count.textContent = parts.length ? String(parts.length) : "";
    list.replaceChildren();
    if (!parts.length) {
      list.innerHTML = `<p class="pc-imagemap-none">${escape(image ? t("No parts yet. Pick a tool and draw one on the picture.") : t("Parts drawn on the picture are listed here."))}</p>`;
      return;
    }
    parts.forEach((part, index) => {
      const row = document.createElement("div");
      row.className = `pc-imagemap-row${index === selected ? " pc-imagemap-row--selected" : ""}`;
      row.dataset.row = index;
      row.tabIndex = 0;
      row.setAttribute("role", "option");
      row.setAttribute("aria-selected", index === selected ? "true" : "false");
      row.title = t("Double-click to rename");
      row.innerHTML = `
        <span class="pc-imagemap-text">
          <span class="pc-imagemap-name" data-edit="name">${escape(part.name || t("Unnamed"))}</span>
          <span class="pc-imagemap-value" data-edit="value">${escape(part.value)}</span>
        </span>
        ${button(`data-remove="${index}"`, "remove", t("Remove this part")).replace("pc-imagemap-tool", "pc-imagemap-tool pc-imagemap-remove")}`;
      row.prepend(thumbnail(part));
      list.appendChild(row);
    });
  }

  /** Selects a part (or none), on the picture and in the list. */
  function select(index) {
    selected = index;
    if (tool !== "select" && index >= 0) setTool("select");
    drawShapes();
    list.querySelectorAll("[data-row]").forEach((row) => {
      const on = Number(row.dataset.row) === selected;
      row.classList.toggle("pc-imagemap-row--selected", on);
      row.setAttribute("aria-selected", on ? "true" : "false");
    });
  }

  /**
   * Edits a part's name or value in its row: Enter or leaving keeps it, Esc puts it back. A value still made from the
   * name follows it; an emptied value keeps the one it had.
   */
  function editField(index, field) {
    const row = list.querySelector(`[data-row="${index}"]`);
    const place = row?.querySelector(`[data-edit="${field}"]`);
    if (!place) return;
    const part = parts[index];
    const input = document.createElement("input");
    input.className = `pc-imagemap-input${field === "value" ? " pc-imagemap-input--value" : ""}`;
    input.value = field === "name" ? part.name : part.value;
    input.setAttribute("aria-label", field === "name" ? t("Name") : t("Value"));
    place.replaceWith(input);
    input.focus();
    input.select();
    let done = false;
    const finish = (keep) => {
      if (done) return;
      done = true;
      if (keep && field === "name") {
        const followed = part.value === valueFrom(part.name) || /^part_\d+$/.test(part.value);
        part.name = input.value.trim();
        if (followed && part.name) part.value = valueFrom(part.name);
      } else if (keep) {
        part.value = input.value.trim() || part.value;
      }
      drawList();
      drawShapes();
      if (keep) commit();
      list.querySelector(`[data-row="${index}"]`)?.focus();
    };
    input.addEventListener("keydown", (e) => {
      if (e.key === "Enter") {
        e.preventDefault();
        finish(true);
      } else if (e.key === "Escape") {
        e.preventDefault();
        e.stopPropagation();
        finish(false);
      }
      e.stopPropagation();
    });
    input.addEventListener("blur", () => finish(true));
  }

  function setTool(next) {
    tool = next;
    draft = null;
    if (tool !== "select" && tool !== "pan") selected = -1;
    body.querySelectorAll("[data-tool]").forEach((item) => item.setAttribute("aria-pressed", item.dataset.tool === tool ? "true" : "false"));
    canvas.classList.toggle("pc-imagemap-canvas--drawing", tool !== "select" && tool !== "pan");
    canvas.classList.toggle("pc-imagemap-canvas--pan", tool === "pan" || viewOnly);
    warn("");
    drawShapes();
    drawList();
  }

  /** A pointer's place on the picture, in its pixels. */
  function pointOf(e) {
    const svg = canvas.querySelector("svg");
    const matrix = svg.getScreenCTM().inverse();
    const point = new DOMPoint(e.clientX, e.clientY).matrixTransform(matrix);
    return [Math.min(width, Math.max(0, point.x)), Math.min(height, Math.max(0, point.y))];
  }

  /** Adds a drawn part, named "Part n" until renamed, selects it and starts naming it. */
  function addPart(shape, points) {
    const taken = new Set(parts.map((part) => part.value));
    let number = parts.length + 1;
    while (taken.has(`part_${number}`)) number++;
    parts.push({ value: `part_${number}`, text: undefined, name: t("Part :number", { number }), shape, points });
    selected = parts.length - 1;
    draft = null;
    setTool("select");
    commit();
    editField(selected, "name");
  }

  /** A value no other part has, made from `base` (base, base_2, base_3…). */
  function uniqueValue(base) {
    const taken = new Set(parts.map((part) => part.value));
    let value = base;
    for (let copy = 2; taken.has(value); copy++) value = `${base}_${copy}`;
    return value;
  }

  /** "left" and "right" swapped, each keeping its case: a mirrored left ear is the right one. */
  function swapSides(text) {
    return text.replace(/\b(left|right)\b/gi, (word) => {
      const other = /^l/i.test(word) ? "right" : "left";
      if (word === word.toUpperCase()) return other.toUpperCase();
      return word[0] === word[0].toUpperCase() ? other[0].toUpperCase() + other.slice(1) : other;
    });
  }

  /** The part's points moved, as a whole, back inside the picture. */
  function keepInside(points, shape) {
    const [x1, y1, x2, y2] = boundsOf({ shape, points });
    const dx = x1 < 0 ? -x1 : x2 > width ? width - x2 : 0;
    const dy = y1 < 0 ? -y1 : y2 > height ? height - y2 : 0;
    return points.map(([x, y]) => [x + dx, y + dy]);
  }

  /** A copy of a part after it: offset a little, or mirrored across the picture's middle (left and right swapped). */
  function copyPart(index, mirrored) {
    const part = parts[index];
    if (!part) return;
    const offset = Math.max(width, height) * 0.03;
    const points = mirrored
      ? part.points.map(([x, y]) => [width - x, y])
      : part.points.map(([x, y]) => [x + offset, y + offset]);
    const swapped = mirrored ? swapSides(part.name) : part.name;
    const name = swapped !== part.name ? swapped : t(":name copy", { name: part.name });
    parts.splice(index + 1, 0, { value: uniqueValue(valueFrom(name)), text: undefined, name, shape: part.shape, points: keepInside(points, part.shape) });
    selected = index + 1;
    drawShapes();
    drawList();
    commit();
  }

  /** A part turned or flipped about its own middle: `map` takes a point relative to the middle. */
  function reshape(index, map) {
    const part = parts[index];
    if (!part || part.shape === "circle") return;
    const [x1, y1, x2, y2] = boundsOf(part);
    const cx = (x1 + x2) / 2;
    const cy = (y1 + y2) / 2;
    part.points = keepInside(part.points.map(([x, y]) => {
      const [dx, dy] = map(x - cx, y - cy);
      return [cx + dx, cy + dy];
    }), part.shape);
    drawShapes();
    drawList();
    commit();
  }

  /**
   * Runs one of the selected part's actions. The picture's y runs down, so a quarter turn to the right takes (x, y) to
   * (-y, x).
   */
  function act(action) {
    if (selected < 0) return;
    const actions = {
      duplicate: () => copyPart(selected, false),
      mirror: () => copyPart(selected, true),
      "flip-x": () => reshape(selected, (x, y) => [-x, y]),
      "flip-y": () => reshape(selected, (x, y) => [x, -y]),
      "rotate-left": () => reshape(selected, (x, y) => [y, -x]),
      "rotate-right": () => reshape(selected, (x, y) => [-y, x]),
      remove: () => removePart(selected),
    };
    actions[action]?.();
  }

  /** Removes a part. */
  function removePart(index) {
    parts.splice(index, 1);
    selected = -1;
    drawShapes();
    drawList();
    commit();
  }

  /** The canvas, the list and the tools, wired once the dialog's box is in the page. */
  function listen() {
    /** The wheel (or a trackpad's pinch) zooms around the pointer instead of scrolling. */
    canvas.addEventListener("wheel", (e) => {
      if (!width) return;
      e.preventDefault();
      const delta = e.deltaMode === 1 ? e.deltaY * 16 : e.deltaY;
      setZoom(zoom * Math.exp(-delta * 0.0015), { x: e.clientX, y: e.clientY });
    }, { passive: false });

    /**
     * A press gives the picture focus, so keys (Delete, Space, Enter) reach the editor. It pans with the hand tool,
     * Space held, the middle button, or any drag where parts can only be looked at.
     */
    canvas.addEventListener("pointerdown", (e) => {
      if (!width || !canvas.querySelector("svg")) return;
      canvas.focus({ preventScroll: true });
      if (e.button === 1 || (e.button === 0 && (tool === "pan" || spaceHeld || viewOnly))) {
        e.preventDefault();
        pan = { x: e.clientX, y: e.clientY, left: canvas.scrollLeft, top: canvas.scrollTop, moved: false, part: e.target.closest?.("[data-part]")?.dataset.part };
        canvas.classList.add("pc-imagemap-canvas--panning");
        canvas.setPointerCapture(e.pointerId);
        return;
      }
      if (e.button !== 0) return;
      const at = pointOf(e);
      if (tool === "rect" || tool === "circle") {
        draft = { shape: tool, points: [at, at] };
        drag = { kind: "draw" };
      } else if (tool === "polygon") {
        if (!draft) draft = { shape: "polygon", closed: false, points: [] };
        const first = draft.points[0];
        const unit = width / (canvas.querySelector("svg").getBoundingClientRect().width || width);
        const near = first && Math.hypot(first[0] - at[0], first[1] - at[1]) < 8 * unit;
        if (near && draft.points.length >= 3) return addPart("polygon", draft.points);
        draft.points.push(at);
      } else {
        const handle = e.target.dataset?.handle;
        const partIndex = e.target.closest?.("[data-part]")?.dataset.part;
        if (handle !== undefined && selected >= 0) {
          drag = { kind: "handle", index: Number(handle), from: at };
        } else if (partIndex !== undefined) {
          drag = { kind: "move", from: at, points: parts[Number(partIndex)].points.map((point) => [...point]) };
          select(Number(partIndex));
        } else {
          select(-1);
        }
      }
      canvas.setPointerCapture(e.pointerId);
      drawShapes();
    });

    /** A drag pans, draws, moves or reshapes; a rectangle's dragged corner moves and the opposite one stays. */
    canvas.addEventListener("pointermove", (e) => {
      if (pan) {
        const dx = e.clientX - pan.x;
        const dy = e.clientY - pan.y;
        if (Math.hypot(dx, dy) > TAP_SLOP) pan.moved = true;
        canvas.scrollLeft = pan.left - dx;
        canvas.scrollTop = pan.top - dy;
        return;
      }
      if (!width || !canvas.querySelector("svg")) return;
      const at = pointOf(e);
      if (drag?.kind === "draw" && draft) {
        draft.points[1] = at;
      } else if (drag?.kind === "move" && selected >= 0) {
        const dx = at[0] - drag.from[0];
        const dy = at[1] - drag.from[1];
        parts[selected].points = drag.points.map(([x, y]) => [Math.min(width, Math.max(0, x + dx)), Math.min(height, Math.max(0, y + dy))]);
      } else if (drag?.kind === "handle" && selected >= 0) {
        const part = parts[selected];
        if (part.shape === "rect") {
          const opposite = handlesOf(part)[(drag.index + 2) % 4];
          part.points = [opposite, at];
        } else {
          part.points[drag.index] = at;
        }
      } else if (tool === "polygon" && draft?.points.length) {
        draft.preview = at;
      } else {
        return;
      }
      drawShapes();
    });

    /**
     * A tap where parts can only be looked at picks one (or none); the row's outline follows a moved or reshaped part.
     */
    canvas.addEventListener("pointerup", () => {
      if (pan) {
        if (!pan.moved && viewOnly) select(pan.part === undefined ? -1 : Number(pan.part));
        pan = null;
        canvas.classList.remove("pc-imagemap-canvas--panning");
        return;
      }
      const moved = drag?.kind === "move" || drag?.kind === "handle";
      if (drag?.kind === "draw" && draft) {
        const [a, b] = draft.points;
        drag = null;
        if (Math.hypot(b[0] - a[0], b[1] - a[1]) >= MIN_SIZE) return addPart(draft.shape, draft.points);
        draft = null;
      }
      drag = null;
      drawShapes();
      if (moved) {
        drawList();
        commit();
      }
    });

    /** A row: click selects it, double-click (or Enter) edits its name or value, the bin removes it. */
    list.addEventListener("click", (e) => {
      const remove = e.target.closest("[data-remove]");
      if (remove) return removePart(Number(remove.dataset.remove));
      const row = e.target.closest("[data-row]");
      if (row && !e.target.closest("input")) select(Number(row.dataset.row));
    });
    list.addEventListener("dblclick", (e) => {
      const row = e.target.closest("[data-row]");
      if (!row || e.target.closest("input")) return;
      editField(Number(row.dataset.row), e.target.closest("[data-edit]")?.dataset.edit || "name");
    });
    list.addEventListener("keydown", (e) => {
      const row = e.target.closest?.("[data-row]");
      if (!row || e.target !== row) return;
      const index = Number(row.dataset.row);
      if (e.key === "Enter" || e.key === "F2") {
        e.preventDefault();
        select(index);
        editField(index, "name");
      } else if (e.key === "ArrowDown" || e.key === "ArrowUp") {
        e.preventDefault();
        const next = list.querySelector(`[data-row="${index + (e.key === "ArrowDown" ? 1 : -1)}"]`);
        if (next) {
          next.focus();
          select(Number(next.dataset.row));
        }
      }
    });
    list.addEventListener("focusin", (e) => {
      const row = e.target.closest("[data-row]");
      if (row && e.target === row && Number(row.dataset.row) !== selected) select(Number(row.dataset.row));
    });

    body.addEventListener("click", (e) => {
      const action = e.target.closest("[data-act]");
      if (action && !action.disabled) act(action.dataset.act);
      const toolButton = e.target.closest("[data-tool]");
      if (toolButton && !toolButton.disabled) setTool(toolButton.dataset.tool);
      const zoomButton = e.target.closest("[data-zoom]");
      if (zoomButton && !zoomButton.disabled) {
        const step = {
          out: [...ZOOMS].reverse().find((level) => level < zoom - 0.01) ?? 1,
          fit: 1,
          in: ZOOMS.find((level) => level > zoom + 0.01) ?? MAX_ZOOM,
        };
        setZoom(step[zoomButton.dataset.zoom]);
      }
    });

    /**
     * A new picture: uploaded through the builder, the parts kept where they were drawn (in fractions of the picture).
     */
    body.addEventListener("change", async (e) => {
      const input = e.target.closest("[data-picture]");
      const file = input?.files?.[0];
      if (!file) return;
      const fractions = width ? parts.map((part) => part.points.map(([x, y]) => [x / width, y / height])) : null;
      try {
        image = await upload(file);
      } catch (err) {
        warn(err.message);
        return;
      } finally {
        input.value = "";
      }
      const previous = parts;
      width = 0;
      drawCanvas();
      setTool(tool);
      canvas.querySelector("img")?.addEventListener("load", () => {
        if (fractions) parts = previous.map((part, index) => ({ ...part, points: fractions[index].map(([x, y]) => [x * width, y * height]) }));
        drawShapes();
        drawList();
        commit();
      }, { once: true });
    });
  }

  /**
   * The editor's keys, only while it has focus: the builder's own keys (Delete removes a question) stay its own
   * elsewhere. Space held drags to pan, whatever the tool; Ctrl+D copies the selected part (not the browser's
   * bookmark); Escape drops the line being drawn.
   */
  const onKey = (e) => {
    if (!body?.contains(document.activeElement)) return;
    if (e.target.matches?.("input") || viewOnly) return;
    if (e.key === " " && !e.target.matches?.("button")) {
      e.preventDefault();
      spaceHeld = e.type === "keydown";
      canvas?.classList.toggle("pc-imagemap-canvas--pan", spaceHeld || tool === "pan");
      return;
    }
    if (e.type !== "keydown") return;
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === "d" && selected >= 0) {
      e.preventDefault();
      e.stopPropagation();
      copyPart(selected, false);
      return;
    }
    if (e.key === "Escape" && draft) {
      e.stopPropagation();
      e.preventDefault();
      draft = null;
      drawShapes();
    } else if (e.key === "Enter" && draft?.shape === "polygon" && draft.points.length >= 3) {
      e.preventDefault();
      addPart("polygon", draft.points);
    } else if ((e.key === "Delete" || e.key === "Backspace") && selected >= 0 && tool === "select") {
      e.preventDefault();
      e.stopPropagation();
      removePart(selected);
    }
  };
  document.addEventListener("keydown", onKey, true);
  document.addEventListener("keyup", onKey, true);
  const stopKeys = () => {
    document.removeEventListener("keydown", onKey, true);
    document.removeEventListener("keyup", onKey, true);
  };

  /**
   * Writes the picture and the parts into the question as its choices (the builder's undo takes it back). Translated
   * names are kept; the default one follows the list.
   */
  function commit() {
    if (!image || !width) return;
    const round = (value) => Math.round(value * 10000) / 10000;
    const used = new Set();
    const choices = parts.map((part) => {
      let value = part.value || valueFrom(part.name);
      for (let copy = 2; used.has(value); copy++) value = `${part.value || valueFrom(part.name)}_${copy}`;
      used.add(value);
      const [a, b] = part.points;
      const coords = part.shape === "rect"
        ? [round(Math.min(a[0], b[0]) / width), round(Math.min(a[1], b[1]) / height), round(Math.max(a[0], b[0]) / width), round(Math.max(a[1], b[1]) / height)]
        : part.shape === "circle"
          ? [round(a[0] / width), round(a[1] / height), round(Math.hypot(b[0] - a[0], b[1] - a[1]) / width)]
          : part.points.flatMap(([x, y]) => [round(x / width), round(y / height)]);
      const name = part.name || value;
      const text = part.text && typeof part.text === "object" ? { ...part.text, default: name } : name;
      return { value, text, shape: part.shape, coords };
    });
    committing = true;
    try {
      if (question.imageLink !== image) question.imageLink = image;
      question.choices = choices;
    } finally {
      committing = false;
    }
  }

  /** The question changed elsewhere (the builder's undo or redo, the property grid): the editor follows it. */
  const follow = (_, options) => {
    if (committing || !["choices", "imageLink"].includes(options.name)) return;
    if (options.name === "imageLink") {
      image = question.imageLink || "";
      width = 0;
      drawCanvas();
      setTool(tool);
      return;
    }
    if (width) {
      readParts();
      selected = Math.min(selected, parts.length - 1);
      drawShapes();
      drawList();
    }
  };
  question.onPropertyChanged.add(follow);

  build();

  return {
    destroy() {
      stopKeys();
      question.onPropertyChanged.remove(follow);
      box.replaceChildren();
    },
  };
}
