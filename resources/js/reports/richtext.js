/**
 * The report studio's rich text (app/reports/partials/studio/section, rich-bar): each section's text edited as it reads
 * ([data-rich-editor], contenteditable, filled by App\Support\Reports\RichText) and written back, after every change,
 * as the Markdown subset RichText reads into the hidden body field beside it ([data-rich-source]), whose input the
 * studio saves as before. Selecting text floats the bar over it (marks, link, lists, clearing); the marks' shortcuts
 * and Ctrl/⌘+K for a link work without it, "- " or "1. " at the start of a line starts a list, a typed `query:{…}`
 * becomes a chip the studio answers, and pasting brings plain text only. Everything is delegated, so editors the
 * studio swaps in or draws for a new section work as they arrive.
 */

/** Characters RichText reads as markup, kept literal with a backslash. */
const ESCAPE = /[\\*_~[\]]|\+\+/g;

/** Link addresses kept (as RichText::URL). */
const URL_OK = /^(https?:\/\/|mailto:)[^\s<>"]+$/i;

/** Block elements: each starts a paragraph of its own. */
const BLOCKS = new Set(["P", "DIV", "H1", "H2", "H3", "H4", "H5", "H6", "BLOCKQUOTE", "PRE", "SECTION", "ARTICLE"]);

/** The commands whose state the bar shows pressed. */
const STATEFUL = ["bold", "italic", "underline", "strikeThrough", "insertUnorderedList", "insertOrderedList"];

// --- writing Markdown ------------------------------------------------------------------------------------------------

/** Text kept literal: markup characters escaped, non-breaking spaces as spaces. */
const literal = (text) => text.replace(/ /g, " ").replace(ESCAPE, (match) => (match === "++" ? "\\+\\+" : `\\${match}`));

/** Wraps text in a mark, the spaces at its edges left outside (RichText's marks hug what they wrap). */
function marked(inner, mark) {
  const [, before, core, after] = inner.match(/^(\s*)([\s\S]*?)(\s*)$/);
  return core ? `${before}${mark}${core}${mark}${after}` : inner;
}

/** The marks an element carries, by its tag or its inline style (as browsers write them while editing). */
function marksOf(element) {
  const tag = element.tagName;
  const style = element.style;
  const marks = [];
  if (tag === "B" || tag === "STRONG" || Number(style.fontWeight) >= 600 || style.fontWeight === "bold") marks.push("**");
  if (tag === "I" || tag === "EM" || style.fontStyle === "italic") marks.push("_");
  if (tag === "U" || style.textDecorationLine?.includes("underline") || style.textDecoration?.includes("underline")) marks.push("++");
  if (tag === "S" || tag === "STRIKE" || tag === "DEL" || style.textDecorationLine?.includes("line-through") || style.textDecoration?.includes("line-through")) marks.push("~~");
  return marks;
}

/** A node's inline Markdown: its text, marks, links, chips and line breaks. */
function inline(node) {
  if (node.nodeType === Node.TEXT_NODE) return literal(node.textContent);
  if (node.nodeType !== Node.ELEMENT_NODE) return "";
  if (node.hasAttribute("data-report-query")) return `query:{${node.dataset.reportQuery}}`;
  if (node.tagName === "BR") return "\n";
  // a list inside a list item is left to the list's own items (lists()), not run into the item's text
  if (node.tagName === "UL" || node.tagName === "OL") return "";
  let inner = [...node.childNodes].map(inline).join("");
  if (BLOCKS.has(node.tagName) && inner && node.nextSibling) inner += "\n";
  if (node.tagName === "A") {
    const href = node.getAttribute("href") || "";
    inner = URL_OK.test(href) && inner.trim() ? `[${inner}](${href})` : inner;
  }
  return marksOf(node).reduce(marked, inner);
}

/** A list's items as lines, its own nested lists' items after their parents'. */
function lists(list, ordered) {
  const lines = [];
  [...list.children].filter((item) => item.tagName === "LI").forEach((item) => {
    const text = inline(item).replace(/\n+/g, " ").trim();
    if (text) lines.push(text);
    item.querySelectorAll(":scope > ul, :scope > ol").forEach((nested) => lines.push(...lists(nested, nested.tagName === "OL").map((line) => line.replace(/^(- |\d+\. )/, ""))));
  });
  return lines.map((line, index) => (ordered ? `${index + 1}. ${line}` : `- ${line}`));
}

/** A paragraph's lines, none of them read as a list (a leading "- " or "1. " kept literal). */
const paragraph = (text) =>
  text.split("\n").map((line) => line.trim()).filter((line, index, all) => line || (index > 0 && index < all.length - 1))
    .map((line) => line.replace(/^([-*]) /, "\\$1 ").replace(/^(\d+)\. /, "$1\\. ")).join("\n").trim();

/** The editor's content as the Markdown subset RichText reads. */
export function toMarkdown(editor) {
  const blocks = [];
  let run = "";
  const close = () => {
    const text = paragraph(run);
    if (text) blocks.push(text);
    run = "";
  };
  const walk = (parent) => {
    parent.childNodes.forEach((node) => {
      if (node.nodeType === Node.ELEMENT_NODE && (node.tagName === "UL" || node.tagName === "OL")) {
        close();
        const lines = lists(node, node.tagName === "OL");
        if (lines.length) blocks.push(lines.join("\n"));
      } else if (node.nodeType === Node.ELEMENT_NODE && BLOCKS.has(node.tagName) && !node.hasAttribute("data-report-query")) {
        close();
        // a block holding blocks (a browser's nested divs) is walked, one holding inline content is a paragraph
        if ([...node.children].some((child) => BLOCKS.has(child.tagName) || child.tagName === "UL" || child.tagName === "OL")) walk(node);
        else {
          run = [...node.childNodes].map(inline).join("");
          close();
        }
      } else {
        run += inline(node);
      }
    });
  };
  walk(editor);
  close();
  return blocks.join("\n\n");
}

// --- the editor ------------------------------------------------------------------------------------------------------

/** A closed `query:{…}` token in text: braces nest, quoted strings skipped (studio.js scan). */
function findToken(text) {
  const start = text.indexOf("query:{");
  if (start === -1) return null;
  let depth = 0;
  let quote = null;
  for (let i = start + 6; i < text.length; i++) {
    const char = text[i];
    if (quote) {
      if (char === "\\") i++;
      else if (char === quote) quote = null;
    } else if (char === '"' || char === "'") quote = char;
    else if (char === "{") depth++;
    else if (char === "}" && --depth === 0) return { start, end: i + 1, query: text.slice(start + 7, i).trim() };
  }
  return null;
}

/** A chip for a live number: a whole, uneditable [data-report-query] span the studio answers. */
function chip(query) {
  const span = document.createElement("span");
  span.className = "pc-report-query";
  span.contentEditable = "false";
  span.dataset.reportQuery = query;
  span.textContent = "…";
  return span;
}

/** Turns any typed `query:{…}` in the editor into a chip, the caret after it; whether one was. */
function chipTokens(editor) {
  const walker = document.createTreeWalker(editor, NodeFilter.SHOW_TEXT);
  let changed = false;
  for (let node = walker.nextNode(); node; node = walker.nextNode()) {
    if (node.parentElement.closest("[data-report-query]")) continue;
    const token = findToken(node.textContent);
    if (!token || !token.query) continue;
    const after = node.splitText(token.start);
    after.textContent = after.textContent.slice(token.end - token.start);
    const span = chip(token.query);
    after.before(span);
    const space = document.createTextNode(" ");
    span.after(space);
    const range = document.createRange();
    range.setStart(space, 1);
    range.collapse(true);
    getSelection().removeAllRanges();
    getSelection().addRange(range);
    changed = true;
  }
  return changed;
}

/** The editor's hidden field. */
const sourceOf = (editor) => editor.parentElement.querySelector("[data-rich-source]");

/** Marks an editor empty (its placeholder shows) or not. */
const markEmpty = (editor) => editor.classList.toggle("is-empty", !editor.textContent.trim() && !editor.querySelector("[data-report-query]"));

/** Writes the editor into its field and tells the studio, which saves it and lists its live numbers. */
function sync(editor) {
  markEmpty(editor);
  const source = sourceOf(editor);
  if (!source) return;
  const markdown = toMarkdown(editor);
  if (markdown === source.value) return;
  source.value = markdown;
  source.dispatchEvent(new Event("input", { bubbles: true }));
}

/** Sets the editor up on its first use: paragraphs as <p>, marks as tags (what toMarkdown reads best). */
let configured = false;
function configure() {
  if (configured) return;
  configured = true;
  try {
    document.execCommand("defaultParagraphSeparator", false, "p");
    document.execCommand("styleWithCSS", false, false);
  } catch {}
}

// --- the floating bar ------------------------------------------------------------------------------------------------

/**
 * Sets up the rich text editors of the page (once; the editors themselves are found as they're used).
 */
export function richText() {
  const bar = document.querySelector("[data-rich-bar]");
  if (!bar || bar.dataset.richReady) return;
  bar.dataset.richReady = "1";
  const tools = bar.querySelector("[data-rich-tools]");
  const linkForm = bar.querySelector("[data-rich-link]");
  const urlInput = bar.querySelector("[data-rich-url]");
  let active = null;
  let savedRange = null;

  const editorOf = (node) => (node?.nodeType === Node.ELEMENT_NODE ? node : node?.parentElement)?.closest("[data-rich-editor]") || null;

  /** Puts the bar just above the selection (below it when there's no room above). */
  function place(range) {
    const rect = range.getBoundingClientRect();
    if (!rect.width && !rect.height) return;
    const width = bar.offsetWidth;
    const left = Math.max(8, Math.min(window.innerWidth - width - 8, rect.left + rect.width / 2 - width / 2));
    const above = rect.top - bar.offsetHeight - 8;
    bar.style.left = `${left}px`;
    bar.style.top = `${above > 8 ? above : rect.bottom + 8}px`;
  }

  function showTools() {
    linkForm.hidden = true;
    tools.hidden = false;
  }

  function hide() {
    bar.hidden = true;
    showTools();
    savedRange = null;
  }

  /** The pressed state of each mark and list where the selection is. */
  function refresh() {
    STATEFUL.forEach((command) => {
      const button = tools.querySelector(`[data-rich-command="${command}"]`);
      let on = false;
      try {
        on = document.queryCommandState(command);
      } catch {}
      button?.setAttribute("aria-pressed", on ? "true" : "false");
    });
  }

  document.addEventListener("selectionchange", () => {
    if (!linkForm.hidden) return;
    const selection = getSelection();
    const editor = selection.rangeCount ? editorOf(selection.anchorNode) : null;
    if (!editor || selection.isCollapsed) {
      if (!bar.contains(document.activeElement)) bar.hidden = true;
      return;
    }
    active = editor;
    bar.hidden = false;
    place(selection.getRangeAt(0));
    refresh();
  });

  // the canvas scrolls under the bar: it follows its selection
  document.addEventListener("scroll", () => {
    if (bar.hidden) return;
    const range = savedRange || (getSelection().rangeCount ? getSelection().getRangeAt(0) : null);
    if (range) place(range);
  }, true);

  /** Opens the link box over the selection, holding its range while the address is typed. */
  function openLink() {
    const selection = getSelection();
    if (!selection.rangeCount || selection.isCollapsed || !active) return;
    savedRange = selection.getRangeAt(0).cloneRange();
    const current = editorOf(selection.anchorNode) && (selection.anchorNode.parentElement?.closest("a"));
    urlInput.value = current?.getAttribute("href") || "";
    bar.querySelector("[data-rich-unlink]").hidden = !current;
    tools.hidden = true;
    linkForm.hidden = false;
    bar.hidden = false;
    place(savedRange);
    urlInput.focus();
    urlInput.select();
  }

  /** Puts the held selection back in its editor. */
  function restore() {
    if (!savedRange || !active) return;
    active.focus();
    getSelection().removeAllRanges();
    getSelection().addRange(savedRange);
  }

  function run(command) {
    if (!active) return;
    configure();
    if (command === "link") return openLink();
    active.focus();
    document.execCommand(command, false, null);
    refresh();
    sync(active);
  }

  // the bar's buttons act on the selection without taking it away
  bar.addEventListener("mousedown", (event) => {
    if (!event.target.closest("input")) event.preventDefault();
  });
  tools.addEventListener("click", (event) => {
    const button = event.target.closest("[data-rich-command]");
    if (button) run(button.dataset.richCommand);
  });
  linkForm.addEventListener("submit", (event) => {
    event.preventDefault();
    let url = urlInput.value.trim();
    if (url && !/^(https?:|mailto:)/i.test(url)) url = url.includes("@") && !url.includes("/") ? `mailto:${url}` : `https://${url}`;
    restore();
    configure();
    if (url && URL_OK.test(url)) document.execCommand("createLink", false, url);
    hide();
    sync(active);
  });
  bar.querySelector("[data-rich-unlink]").addEventListener("click", () => {
    restore();
    document.execCommand("unlink", false, null);
    hide();
    sync(active);
  });
  urlInput.addEventListener("keydown", (event) => {
    if (event.key !== "Escape") return;
    event.preventDefault();
    restore();
    hide();
  });

  // --- typing --------------------------------------------------------------------------------------------------------

  document.addEventListener("focusin", (event) => {
    const editor = editorOf(event.target);
    if (!editor) return;
    configure();
    active = editor;
  });

  document.addEventListener("input", (event) => {
    const editor = editorOf(event.target);
    if (!editor) return;
    chipTokens(editor);
    sync(editor);
  });

  // leaving an editor: the studio saves what's still waiting, as it does when a field loses focus
  document.addEventListener("focusout", (event) => {
    const editor = editorOf(event.target);
    if (!editor || editor.contains(event.relatedTarget) || bar.contains(event.relatedTarget)) return;
    sync(editor);
    sourceOf(editor)?.dispatchEvent(new FocusEvent("focusout", { bubbles: true }));
  });

  document.addEventListener("keydown", (event) => {
    const editor = editorOf(event.target);
    if (!editor) return;
    const mod = event.metaKey || event.ctrlKey;
    const key = event.key.toLowerCase();
    if (mod && !event.altKey) {
      const command = event.shiftKey ? { x: "strikeThrough" }[key] : { b: "bold", i: "italic", u: "underline", k: "link" }[key];
      if (command) {
        event.preventDefault();
        active = editor;
        run(command);
      }
      return;
    }
    // "- " or "1. " opening a line starts a list
    if (event.key === " " && !mod) {
      const selection = getSelection();
      if (!selection.isCollapsed || !selection.rangeCount) return;
      const range = selection.getRangeAt(0);
      const block = (range.startContainer.nodeType === Node.ELEMENT_NODE ? range.startContainer : range.startContainer.parentElement).closest("p, div, li");
      if (!block || block.closest("li") || !editor.contains(block)) return;
      const before = document.createRange();
      before.selectNodeContents(block);
      before.setEnd(range.startContainer, range.startOffset);
      const typed = before.toString();
      const list = typed === "-" || typed === "*" ? "insertUnorderedList" : /^1[.)]$/.test(typed) ? "insertOrderedList" : null;
      if (!list) return;
      event.preventDefault();
      configure();
      selection.removeAllRanges();
      selection.addRange(before);
      document.execCommand("delete", false, null);
      document.execCommand(list, false, null);
      sync(editor);
    }
  });

  // pasted text comes in plain: no styles or markup from elsewhere
  document.addEventListener("paste", (event) => {
    const editor = editorOf(event.target);
    if (!editor) return;
    event.preventDefault();
    const text = event.clipboardData?.getData("text/plain") || "";
    document.execCommand("insertText", false, text);
  });

  // a link in the editor is edited, not followed
  document.addEventListener("click", (event) => {
    if (editorOf(event.target) && event.target.closest("a")) event.preventDefault();
  });

  document.querySelectorAll("[data-rich-editor]").forEach(markEmpty);
}

/** Marks the editors inside `scope` empty or not (after the studio swaps its panes in). */
export function richTextMounted(scope) {
  scope.querySelectorAll("[data-rich-editor]").forEach(markEmpty);
}
