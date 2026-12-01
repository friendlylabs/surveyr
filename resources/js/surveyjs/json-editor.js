/**
 * The Creator's JSON Editor tab, renamed Code, as a small code editor: a file bar with survey.json and theme.json, line numbers, JSON
 * highlighting, the caret's line and column, and a status of the problems found. It takes the place of the Creator's
 * textarea component (svc-tab-json-editor-textarea) and keeps its model, so parsing, errors, autosave and applying the
 * text when leaving the tab stay the Creator's own. theme.json shows the form's theme choices (forms.theme) and hands
 * every valid edit to the page through configureJsonEditor({ theme: { get, set } }).
 *
 * Import, copy and download sit in the editor's bar and act on the open file, so the Creator's own Import / Export /
 * Copy icons are taken off its toolbar (removeCreatorActions).
 *
 * The editor is a transparent textarea over a highlighted copy of its text; both scroll together inside one scroller,
 * with the line numbers stuck to its left edge. No library: the highlighting only has to know JSON.
 */
import * as UI from "survey-js-ui";
import { editorLocalization } from "survey-creator-core";
import { t, escape } from "./translate.js";

const INDENT = "  ";

/** Set by the page: `theme.get()` returns the choices; `theme.set(choices)` applies them and returns the problems ({ text, key }). */
let options = {};
export function configureJsonEditor(value) {
  options = value || {};
}

/** JSON as highlighted HTML: keys, strings, numbers, true / false / null and punctuation each get a class. */
const TOKENS = /("(?:\\.|[^"\\\n])*"?)(\s*:)?|\b(true|false|null)\b|(-?\d+(?:\.\d+)?(?:[eE][+-]?\d+)?)|([{}[\],:])/g;
export function highlight(text) {
  let out = "";
  let last = 0;
  for (const match of text.matchAll(TOKENS)) {
    const [whole, string, colon, keyword, number, punct] = match;
    out += escape(text.slice(last, match.index));
    if (string !== undefined) {
      out += `<span class="${colon ? "tok-key" : "tok-string"}">${escape(string)}</span>`;
      if (colon) out += `<span class="tok-punct">${escape(colon)}</span>`;
    } else if (keyword) out += `<span class="tok-keyword">${keyword}</span>`;
    else if (number) out += `<span class="tok-number">${number}</span>`;
    else out += `<span class="tok-punct">${escape(punct)}</span>`;
    last = match.index + whole.length;
  }
  return out + escape(text.slice(last));
}

/** The 1-based line and column of a position in the text. */
function caret(text, at) {
  const before = text.slice(0, at);
  const line = before.split("\n").length;
  return { line, column: at - before.lastIndexOf("\n") };
}

/** A JSON.parse error as a problem with its line, when the browser says where. */
function parseProblem(text, err) {
  const position = Number(/position (\d+)/.exec(err.message)?.[1]);
  const line = /line (\d+)/.exec(err.message)?.[1];
  return { text: err.message, line: line ? Number(line) : Number.isNaN(position) ? null : caret(text, position).line };
}

/** Starts a download of the text as a .json file. */
function download(name, text) {
  const url = URL.createObjectURL(new Blob([text], { type: "application/json" }));
  const link = Object.assign(document.createElement("a"), { href: url, download: name });
  document.body.append(link);
  link.click();
  link.remove();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

const icon = (name) => `<i class="fa-regular ${name}" aria-hidden="true"></i>`;

/** The Creator's JSON tab icons (import, export, copy), which the editor's bar replaces. */
const CREATOR_ACTIONS = ["svc-json-import", "svc-json-export", "svc-json-copy"];
function removeCreatorActions(creator) {
  const actions = creator?.toolbar?.actions;
  if (!actions) return;
  CREATOR_ACTIONS.forEach((id) => {
    const index = actions.findIndex((action) => action.id === id);
    if (index > -1) actions.splice(index, 1);
  });
}

/** Asks for a .json file and returns its text (null when none is chosen). */
function pickFile() {
  return new Promise((resolve) => {
    const picker = Object.assign(document.createElement("input"), { type: "file", accept: ".json,application/json" });
    picker.addEventListener("change", () => (picker.files[0] ? picker.files[0].text().then(resolve) : resolve(null)));
    picker.addEventListener("cancel", () => resolve(null));
    picker.click();
  });
}

/**
 * Mounts the editor in `el` for the Creator's JSON model; returns the teardown.
 * Two files: "survey" edits the model's text, "theme" the page's theme (when the page configured one).
 */
function mount(el, model) {
  const hasTheme = !!options.theme;
  const files = {
    survey: { name: "survey.json", hint: t("Generated live from the form · type here to edit it") },
    ...(hasTheme ? { theme: { name: "theme.json", hint: t("The form's theme · edits apply as you type") } } : {}),
  };
  let file = "survey";
  let themeText = "";
  let themeProblems = [];
  let showProblems = false;

  el.className = "surveyr-code";
  el.innerHTML = `
    <div class="surveyr-code__bar">
      <div class="surveyr-code__files" role="tablist">${Object.entries(files)
        .map(([key, f]) => `<button type="button" class="surveyr-code__file" role="tab" data-file="${key}">${icon("fa-code")}<span>${f.name}</span></button>`)
        .join("")}</div>
      <span class="surveyr-code__meta" data-meta></span>
      <div class="surveyr-code__actions">
        <button type="button" class="surveyr-code__status" data-status></button>
        <button type="button" class="pc-btn pc-btn-secondary pc-btn-icon pc-btn-sm" data-import aria-label="${t("Import a file")}" data-pc-tooltip="${t("Import a file")}">${icon("fa-file-import")}</button>
        <button type="button" class="pc-btn pc-btn-secondary pc-btn-icon pc-btn-sm" data-copy aria-label="${t("Copy")}" data-pc-tooltip="${t("Copy")}">${icon("fa-copy")}</button>
        <button type="button" class="pc-btn pc-btn-secondary pc-btn-icon pc-btn-sm" data-download aria-label="${t("Download")}" data-pc-tooltip="${t("Download")}">${icon("fa-download")}</button>
      </div>
    </div>
    <div class="surveyr-code__scroller">
      <div class="surveyr-code__gutter" aria-hidden="true"></div>
      <div class="surveyr-code__layers">
        <div class="surveyr-code__line" aria-hidden="true"></div>
        <pre class="surveyr-code__highlight" aria-hidden="true"></pre>
        <textarea class="surveyr-code__input" spellcheck="false" autocomplete="off" autocapitalize="off" wrap="off"></textarea>
      </div>
    </div>
    <ul class="surveyr-code__problems" hidden></ul>
    <div class="surveyr-code__foot"><span data-caret></span><span data-hint></span></div>`;

  const $ = (selector) => el.querySelector(selector);
  const input = $(".surveyr-code__input");
  const pre = $(".surveyr-code__highlight");
  const gutter = $(".surveyr-code__gutter");
  const lineMark = $(".surveyr-code__line");
  const problemsList = $(".surveyr-code__problems");
  const statusButton = $("[data-status]");
  input.setAttribute("aria-label", t("JSON"));
  model.textElement = input; // the Creator's error list jumps through it

  removeCreatorActions(model.creator);

  const lineHeight = () => parseFloat(getComputedStyle(input).lineHeight) || 20;
  const text = () => (file === "survey" ? model.text ?? "" : themeText);

  /** The problems of the shown file: the Creator's for the survey, the parse / value checks for the theme. */
  const problems = () => (file === "survey" ? (model.errors || []).map((e) => ({ text: e.text, line: e.rowAt > -1 ? e.rowAt + 1 : null, at: e.at })) : themeProblems);

  function renderText() {
    const value = text();
    if (input.value !== value) input.value = value;
    pre.innerHTML = highlight(value) + "\n";
    const lines = value.split("\n").length;
    const bad = new Set(problems().map((p) => p.line).filter(Boolean));
    gutter.innerHTML = Array.from({ length: lines }, (_, i) => `<span${bad.has(i + 1) ? ' class="is-error"' : ""}>${i + 1}</span>`).join("");
    const size = new Blob([value]).size / 1024;
    $("[data-meta]").textContent = `${t(":count lines", { count: lines })} · ${size.toFixed(1)} KB · JSON · UTF-8`;
    renderStatus();
    renderCaret();
  }

  function renderStatus() {
    const list = problems();
    statusButton.classList.toggle("is-error", list.length > 0);
    statusButton.disabled = list.length === 0;
    statusButton.innerHTML = `<span class="surveyr-code__dot"></span>${list.length ? t(list.length === 1 ? "1 problem" : ":count problems", { count: list.length }) : file === "survey" ? t("Schema valid") : t("Theme valid")}`;
    if (!list.length) showProblems = false;
    problemsList.hidden = !showProblems;
    problemsList.innerHTML = list
      .map((p, i) => `<li><button type="button" data-problem="${i}">${p.line ? `<span>${t("Line :line", { line: p.line })}</span>` : ""}${escape(p.text)}</button></li>`)
      .join("");
  }

  function renderCaret() {
    const { line, column } = caret(input.value, input.selectionStart ?? 0);
    $("[data-caret]").textContent = t("Ln :line, Col :column", { line, column });
    lineMark.style.transform = `translateY(${(line - 1) * lineHeight()}px)`;
    gutter.querySelectorAll(".is-active").forEach((n) => n.classList.remove("is-active"));
    gutter.children[line - 1]?.classList.add("is-active");
  }

  function show(key) {
    file = key;
    if (key === "theme") {
      themeText = JSON.stringify(options.theme.get(), null, 2);
      themeProblems = [];
    }
    el.querySelectorAll("[data-file]").forEach((b) => b.setAttribute("aria-selected", String(b.dataset.file === key)));
    $("[data-hint]").textContent = files[key].hint;
    input.readOnly = key === "survey" && !!model.readOnly;
    showProblems = false;
    renderText();
    input.setSelectionRange(0, 0);
    $(".surveyr-code__scroller").scrollTo(0, 0);
    renderCaret();
  }

  /**
   * A theme edit: applied at once when it parses (the page debounces the save), so leaving the file or the tab right
   * after typing loses nothing; its problems are listed either way.
   */
  function editTheme(value) {
    themeText = value;
    try {
      const parsed = JSON.parse(themeText);
      const isObject = parsed && typeof parsed === "object" && !Array.isArray(parsed);
      // each problem names its key; it's marked on the line that sets that key
      const lines = themeText.split("\n");
      const lineOf = (key) => lines.findIndex((line) => new RegExp(`^\\s*"${key}"\\s*:`).test(line)) + 1 || null;
      themeProblems = isObject ? (options.theme.set(parsed) || []).map((p) => ({ text: p.text, line: p.line ?? lineOf(p.key) })) : [{ text: t("The theme is an object: { … }"), line: 1 }];
    } catch (err) {
      themeProblems = [parseProblem(themeText, err)];
    }
  }

  function onInput() {
    if (file === "survey") {
      model.text = input.value;
    } else {
      editTheme(input.value);
    }
    renderText();
  }

  /** Tab indents (Shift+Tab outdents), Enter keeps the line's indentation; the rest is the textarea's own. */
  function onKeyDown(event) {
    if (input.readOnly) return;
    const { selectionStart: start, selectionEnd: end, value } = input;
    if (event.key === "Tab") {
      event.preventDefault();
      event.stopPropagation();
      const lineStart = value.lastIndexOf("\n", start - 1) + 1;
      if (event.shiftKey) {
        const removed = value.slice(lineStart).startsWith(INDENT) ? INDENT.length : 0;
        if (removed) input.setRangeText("", lineStart, lineStart + removed, "end");
        input.setSelectionRange(Math.max(lineStart, start - removed), Math.max(lineStart, end - removed));
      } else {
        input.setRangeText(INDENT, start, end, "end");
      }
      onInput();
    } else if (event.key === "Enter" && !event.isComposing) {
      event.preventDefault();
      const lineStart = value.lastIndexOf("\n", start - 1) + 1;
      let indent = /^[ \t]*/.exec(value.slice(lineStart))[0];
      if (/[{[]\s*$/.test(value.slice(lineStart, start))) indent += INDENT;
      input.setRangeText(`\n${indent}`, start, end, "end");
      onInput();
    }
  }

  function goTo(problem) {
    const value = input.value;
    let at = problem.at;
    if (at === undefined && problem.line) {
      at = value.split("\n").slice(0, problem.line - 1).join("\n").length + (problem.line > 1 ? 1 : 0);
    }
    input.focus();
    if (at !== undefined) input.setSelectionRange(at, at);
    const top = (caret(value, at ?? 0).line - 1) * lineHeight();
    const scroller = $(".surveyr-code__scroller");
    if (top < scroller.scrollTop || top > scroller.scrollTop + scroller.clientHeight - 40) scroller.scrollTop = top - 40;
    renderCaret();
  }

  /** Import: a .json file's text replaces the open file's, as if typed (so it's checked and applied the same way). */
  async function importFile() {
    const value = await pickFile();
    if (value === null || input.readOnly) return;
    input.value = value;
    onInput();
    input.setSelectionRange(0, 0);
    renderCaret();
  }

  async function copy() {
    try {
      await navigator.clipboard.writeText(input.value);
      window.toast?.info({ message: t("Copied to clipboard") });
    } catch (err) {
      window.toast?.error({ message: t("Couldn't copy. Allow clipboard access and try again.") });
    }
  }

  const onClick = (event) => {
    const target = event.target.closest("button");
    if (!target) return;
    if (target.dataset.file && target.dataset.file !== file) show(target.dataset.file);
    else if (target.hasAttribute("data-import")) importFile();
    else if (target.hasAttribute("data-copy")) copy();
    else if (target.hasAttribute("data-download")) download(files[file].name, input.value);
    else if (target.hasAttribute("data-status")) {
      showProblems = !showProblems;
      renderStatus();
    } else if (target.dataset.problem !== undefined) goTo(problems()[Number(target.dataset.problem)]);
  };
  const onSelection = () => document.activeElement === input && renderCaret();

  el.addEventListener("click", onClick);
  input.addEventListener("input", onInput);
  input.addEventListener("keydown", onKeyDown);
  input.addEventListener("click", renderCaret);
  input.addEventListener("keyup", renderCaret);
  document.addEventListener("selectionchange", onSelection);

  // the Creator checks the text a moment after it changes; its errors come back through the model
  const onErrors = () => file === "survey" && renderText();
  model.registerPropertyChangedHandlers?.(["_errors", "hasErrors"], onErrors, "surveyr-code");

  show("survey");

  return () => {
    document.removeEventListener("selectionchange", onSelection);
    model.unregisterPropertyChangedHandlers?.(["_errors", "hasErrors"], "surveyr-code");
    if (model.textElement === input) model.textElement = undefined;
  };
}

/** The component the Creator renders for its JSON tab: a host element the editor mounts in, never re-rendered. */
class JsonEditorTab extends UI.Component {
  shouldComponentUpdate() {
    return false;
  }
  componentDidMount() {
    this.teardown = mount(this.host, this.props.data);
  }
  componentWillUnmount() {
    this.teardown?.();
  }
  render() {
    return UI.createElement("div", { className: "svc-creator-tab__content surveyr-code-tab" }, UI.createElement("div", { ref: (el) => (this.host = el) }));
  }
}

UI.ReactElementFactory.Instance.registerElement("svc-tab-json-editor-textarea", (props) => UI.createElement(JsonEditorTab, props));

// the tab is named Code (it also holds theme.json, so it's more than the survey's JSON)
editorLocalization.getLocale("").tabs.json = t("Code");
