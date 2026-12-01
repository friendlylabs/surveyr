/**
 * Date and time answers in the app's own picker (public/assets/js/pc-date.js) instead of the browser's: a Single-Line
 * Input question whose input type is date, time or datetime-local is drawn as a .pc-date field. Imported by the form
 * and creator entries, so the public form, the previews and the builder all show the same picker. The page must load
 * pc-date.js (the app layout does; the public runner pushes it); without it the question keeps SurveyJS's own input.
 * Values keep SurveyJS's shapes (YYYY-MM-DD, HH:mm, YYYY-MM-DDTHH:mm), so answers, validation and min / max stay as
 * they were; the picker's own "Y-m-d H:i" is converted on the way in and out.
 */
import { CustomWidgetCollection } from "survey-core";

/** SurveyJS input type → the picker's mode. */
const MODES = { date: "date", time: "time", "datetime-local": "datetime" };

/** A SurveyJS value in the picker's shape (only datetime differs: a space instead of the T). */
const toPicker = (mode, value) => (value ? (mode === "datetime" ? String(value).replace("T", " ").slice(0, 16) : String(value)) : "");

/** A picker value in SurveyJS's shape. */
const fromPicker = (mode, value) => (value ? (mode === "datetime" ? value.replace(" ", "T") : value) : undefined);

/** Mounts the picker for one question; returns its teardown. */
function mount(question, root) {
  const mode = MODES[question.inputType];
  const input = root.querySelector("input");
  root.dataset.pcDate = mode;
  input.id = question.inputId;
  if (question.placeholder) root.dataset.placeholder = question.placeholder;

  /** Min, max, required and read-only follow the question as they change (expressions included). */
  const sync = () => {
    const min = toPicker(mode, question.renderedMin);
    const max = toPicker(mode, question.renderedMax);
    min ? (root.dataset.min = min) : delete root.dataset.min;
    max ? (root.dataset.max = max) : delete root.dataset.max;
    input.required = question.isRequired;
    input.disabled = question.isReadOnly;
    input.setAttribute("aria-invalid", question.errors.length ? "true" : "false");
  };

  /** The question's value into the picker (it ignores values it can't read). */
  const show = () => {
    const value = toPicker(mode, question.value);
    window.pcDate.set(root, value);
  };

  input.value = toPicker(mode, question.value);
  sync();
  window.pcDate.enhance(root);

  const onChange = () => {
    question.value = fromPicker(mode, input.value);
  };
  input.addEventListener("change", onChange);

  question.valueChangedCallback = show;
  question.readOnlyChangedCallback = sync;
  question.registerPropertyChangedHandlers(["renderedMin", "renderedMax", "isRequired", "errors"], sync, "pc-date");

  return () => {
    input.removeEventListener("change", onChange);
    question.valueChangedCallback = undefined;
    question.readOnlyChangedCallback = undefined;
    question.unregisterPropertyChangedHandlers(["renderedMin", "renderedMax", "isRequired", "errors"], "pc-date");
  };
}

const teardowns = new WeakMap();

const widget = {
  name: "pc-date",
  title: "Date and time picker",
  widgetIsLoaded: () => !!window.pcDate,
  isFit: (question) => question.getType() === "text" && Object.hasOwn(MODES, question.inputType),
  htmlTemplate: '<div class="pc-date surveyr-date"><input autocomplete="off"></div>',
  afterRender(question, el) {
    teardowns.get(question)?.();
    const root = el.classList?.contains("surveyr-date") ? el : el.querySelector(".surveyr-date");
    if (root) teardowns.set(question, mount(question, root));
  },
  willUnmount(question) {
    teardowns.get(question)?.();
    teardowns.delete(question);
  },
};

CustomWidgetCollection.Instance.addCustomWidget(widget, "property");
