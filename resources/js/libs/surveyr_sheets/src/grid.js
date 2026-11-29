/**
 * The sheet grid: draws an engine (engine.js) and turns pointer, keyboard and clipboard input into its commands.
 *
 * Only the rows on screen (plus a few either side) are in the DOM, each absolutely placed in a body as tall as every
 * row together; the header row sticks to the top, the row numbers (and the first column, when frozen) stick to the
 * reading start, so the same CSS works left to right and right to left. Focus stays on the grid (role="grid") and
 * aria-activedescendant names the active cell, since rows come and go as it scrolls. Cells are edited in one input
 * laid over the active cell (choices list their options through a datalist). Copy, cut and paste go through the
 * browser's clipboard events, so they need no permission and work with Excel and Google Sheets.
 *
 *   const grid = createSheetGrid(element, engine, { readOnly, strings, frozenColumns: 1, notify, onStatus });
 *   grid.focus();
 */
import { formatValue } from "./types.js";
import { serializeDelimited } from "./delimited.js";

/** Texts the grid shows or announces, in English unless the page passes its own. */
export const GRID_STRINGS = {
  label: "Sheet",
  row: "Row",
  selectAll: "Select all",
  columnMenu: "Options for :name",
  announce: ":column, row :row: :value",
  empty: "empty",
  skipped: ":count values didn't fit their columns and were left out.",
  readOnly: "This sheet is read only.",
  value: "Cell value",
  editing: "Editing",
  count: "Count: :count",
  sum: "Sum: :sum",
  average: "Average: :average",
  sortAsc: "Sort A to Z",
  sortDesc: "Sort Z to A",
  clearSort: "Clear sort",
  filter: "Filter: cells containing…",
  clearFilter: "Clear filter",
  freeze: "Freeze first column",
  unfreeze: "Unfreeze first column",
  insertLeft: "Insert column left",
  insertRight: "Insert column right",
  deleteColumn: "Delete column",
  copy: "Copy",
  cut: "Cut",
  pasteHint: "Paste (Ctrl+V)",
  insertAbove: "Insert row above",
  insertBelow: "Insert row below",
  deleteRows: "Delete rows",
  clearCells: "Clear cells",
  types: { text: "Text", number: "Number", choice: "Choice", date: "Date" },
};


/** Rows drawn above and below those on screen. */
const OVERSCAN = 8;

/** Narrowest a column can be dragged to. */
const MIN_WIDTH = 60;

/** Longest gap between the two presses of a double-click, in milliseconds. */
const DOUBLE_CLICK_MS = 500;

let gridCount = 0;

/** Replaces :name placeholders. */
function fill(text, values) {
  return Object.entries(values).reduce((out, [key, value]) => out.replaceAll(`:${key}`, value), text);
}

/** Text made safe for HTML. */
function escape(value) {
  return String(value ?? "").replace(/[&<>"']/g, (char) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[char]);
}

/**
 * A grid for an engine, drawn into an element.
 *
 * @param {HTMLElement} element
 * @param {ReturnType<import("./engine.js").createSheetEngine>} engine
 * @param {{
 *   readOnly?: boolean, strings?: object, rowHeight?: number, headerHeight?: number, columnWidth?: number,
 *   frozenColumns?: number, locale?: string,
 *   notify?: (message: string) => void,
 *   onStatus?: (line: string) => void,
 *   columnActions?: Array<{label: string, icon?: string, run: (column: object) => void}>,
 *   onFreeze?: (frozenColumns: number) => void
 * }} options
 */
export function createSheetGrid(element, engine, options = {}) {
  const text = { ...GRID_STRINGS, ...(options.strings || {}), types: { ...GRID_STRINGS.types, ...(options.strings?.types || {}) } };
  const rowHeight = options.rowHeight ?? 24;
  const letterHeight = 22;
  const headerHeight = letterHeight;
  const columnWidth = options.columnWidth ?? 110;
  const locale = options.locale ?? document.documentElement.lang;
  const readOnly = Boolean(options.readOnly);
  const notify = options.notify ?? (() => {});
  const id = `pc-spreadsheet-${(gridCount += 1)}`;
  let frozenColumns = options.frozenColumns ?? 0;
  let editing = null;
  let frame = null;
  let dragging = null;
  let resizing = null;
  const invalid = new Map();
  const cleanups = [];

  element.classList.add("pc-spreadsheet");
  element.innerHTML = `
    <div class="pc-spreadsheet-formula">
      <span class="pc-spreadsheet-ref" aria-live="off"></span>
      <i class="fa-regular fa-function pc-spreadsheet-fx" aria-hidden="true"></i>
      <input type="text" class="pc-spreadsheet-value" autocomplete="off" aria-label="${escape(text.value)}"${readOnly ? " readonly" : ""}>
    </div>
    <div class="pc-spreadsheet-scroller" role="grid" tabindex="0" aria-multiselectable="true" aria-label="${escape(text.label)}"${readOnly ? ' aria-readonly="true"' : ""}>
      <div class="pc-spreadsheet-head" role="rowgroup">
        <div class="pc-spreadsheet-row pc-spreadsheet-letters" aria-hidden="true"></div>
      </div>
      <div class="pc-spreadsheet-body" role="rowgroup"></div>
    </div>
    <div class="pc-spreadsheet-live sr-only" aria-live="polite"></div>`;
  const scroller = element.querySelector(".pc-spreadsheet-scroller");
  const letterRow = element.querySelector(".pc-spreadsheet-letters");
  const body = element.querySelector(".pc-spreadsheet-body");
  const live = element.querySelector(".pc-spreadsheet-live");
  const refBox = element.querySelector(".pc-spreadsheet-ref");
  const valueBox = element.querySelector(".pc-spreadsheet-value");
  const rangeBox = document.createElement("div");
  rangeBox.className = "pc-spreadsheet-range";
  rangeBox.hidden = true;
  const menu = document.createElement("div");
  menu.className = "pc-spreadsheet-menu";
  menu.setAttribute("role", "menu");
  menu.hidden = true;
  element.append(menu);
  const onStatus = options.onStatus ?? (() => {});
  scroller.style.setProperty("--pc-spreadsheet-row-height", `${rowHeight}px`);
  scroller.style.setProperty("--pc-spreadsheet-letter-height", `${letterHeight}px`);
  scroller.style.setProperty("--pc-spreadsheet-head-height", `${headerHeight}px`);

  const editor = document.createElement("input");
  editor.type = "text";
  editor.className = "pc-spreadsheet-editor";
  editor.hidden = true;
  editor.setAttribute("autocomplete", "off");
  editor.setAttribute("aria-describedby", `${id}-error`);
  const options_ = document.createElement("datalist");
  options_.id = `${id}-options`;
  const error = document.createElement("div");
  error.id = `${id}-error`;
  error.className = "pc-spreadsheet-error";
  error.setAttribute("role", "alert");
  error.hidden = true;
  const handle = document.createElement("span");
  handle.className = "pc-spreadsheet-handle";
  handle.setAttribute("aria-hidden", "true");
  handle.hidden = true;
  let filling = null;
  let lastPress = null;
  // cut cells waiting to be pasted ({range, text}), and their moving dashed border
  let cutMark = null;
  const cutBox = document.createElement("div");
  cutBox.className = "pc-spreadsheet-cut";
  cutBox.hidden = true;
  body.append(rangeBox, cutBox, handle, editor, options_, error);

  // ---- geometry -----------------------------------------------------------------------------------------------

  /** A column's width. */
  function widthOf(column) {
    return column?.width || columnWidth;
  }

  /** The sheet's columns as the grid draws them: its own, then empty ones up to the engine's reach. */
  function drawnColumns() {
    const columns = engine.columns();
    const reach = engine.extent().cols;
    return Array.from({ length: Math.max(reach, columns.length) }, (_, col) => columns[col] ?? null);
  }

  /** Each drawn column's offset from the reading start of the cells (after the row numbers). */
  function offsets() {
    let x = 0;
    return drawnColumns().map((column) => {
      const start = x;
      x += widthOf(column);
      return start;
    });
  }

  /** The rows on screen, with the overscan, within the sheet's reach (its data and the empty rows after). */
  function visibleRows() {
    const count = engine.extent().rows;
    const top = Math.max(0, scroller.scrollTop - headerHeight);
    const first = Math.max(0, Math.floor(top / rowHeight) - OVERSCAN);
    const last = Math.min(count - 1, Math.ceil((top + scroller.clientHeight) / rowHeight) + OVERSCAN);
    return { first, last, count };
  }

  /** The id of a cell's element. */
  function cellId(row, col) {
    return `${id}-r${row}-c${col}`;
  }

  /** A column's letter, as spreadsheets name them: A ... Z, AA, AB, ... */
  function letter(index) {
    let name = "";
    for (let n = index + 1; n > 0; n = Math.floor((n - 1) / 26)) name = String.fromCharCode(65 + ((n - 1) % 26)) + name;
    return name;
  }

  /** Blank columns past the sheet's reach on a screen wider than it, so the lines still run to the edge. */
  function fillerColumns() {
    const used = drawnColumns().reduce((sum, column) => sum + widthOf(column), 0);
    const rowhead = parseFloat(getComputedStyle(element).getPropertyValue("--pc-spreadsheet-rowhead")) * 16 || 48;
    return Math.max(0, Math.ceil((scroller.clientWidth - rowhead - used) / columnWidth));
  }

  /** The blank cells closing a row. */
  function fillerCells(className = "") {
    return Array.from({ length: fillerColumns() }, () => `<div class="pc-spreadsheet-cell is-filler ${className}" aria-hidden="true" style="width:${columnWidth}px"></div>`).join("");
  }

  // ---- drawing ------------------------------------------------------------------------------------------------

  /**
   * Draws the header: the row of column letters (A, B, C ...; those of the selection lit), each with its resize
   * handle; blank columns close it on a screen wider than the sheet.
   */
  function drawHead() {
    const drawn = drawnColumns();
    const range = engine.selection()?.range;
    const lit = (col) => (range && col >= range.left && col <= range.right ? " is-lit" : "");
    const fillers = fillerColumns();

    letterRow.innerHTML = `<div class="pc-spreadsheet-cell pc-spreadsheet-corner"><button type="button" class="pc-spreadsheet-all" tabindex="-1" title="${escape(text.selectAll)}"></button></div>${drawn.map((column, col) =>
      `<div class="pc-spreadsheet-cell pc-spreadsheet-letter${col < frozenColumns ? " is-frozen" : ""}${lit(col)}" data-col="${col}" style="width:${widthOf(column)}px">${letter(col)}${readOnly || !column ? "" : `<span class="pc-spreadsheet-resize" data-resize="${col}" aria-hidden="true"></span>`}</div>`
    ).join("")}${Array.from({ length: fillers }, (_, index) => `<div class="pc-spreadsheet-cell pc-spreadsheet-letter is-filler" style="width:${columnWidth}px">${letter(drawn.length + index)}</div>`).join("")}`;

    const width = drawn.reduce((sum, column) => sum + widthOf(column), 0) + fillers * columnWidth;
    scroller.style.setProperty("--pc-spreadsheet-width", `${width}px`);
    scroller.setAttribute("aria-colcount", String(drawn.length + 1));
    freeze();
  }

  /** Sets the frozen first column's sticky offset (after the row numbers). */
  function freeze() {
    scroller.style.setProperty("--pc-spreadsheet-frozen", frozenColumns ? "sticky" : "static");
  }

  /** Draws the rows on screen. */
  function drawBody() {
    const drawn = drawnColumns();
    const { first, last, count } = visibleRows();
    const selection = engine.selection();
    const range = selection?.range;
    const active = selection?.anchor;
    const closing = fillerCells();
    body.style.height = `${count * rowHeight}px`;
    scroller.setAttribute("aria-rowcount", String(count));

    const rows = [];
    const sort = engine.sort();
    const filters = engine.filters();
    // rows past the data (and columns past its own) are drawn empty, and editable like any other cell
    for (let row = first; row <= last; row += 1) {
      const names = engine.isNamesRow(row);
      const data = engine.rowAt(row);
      const rowSelected = range && row >= range.top && row <= range.bottom;
      const cells = drawn.map((column, col) => {
        const selected = rowSelected && col >= range.left && col <= range.right;
        const isActive = active && active.row === row && active.col === col;
        // row 1: the column names, bold, with the column's sort and filter marks and its menu
        if (names) {
          const sorted = column && sort?.key === column.key ? (sort.direction === "desc" ? "descending" : "ascending") : "none";
          const classes = ["pc-spreadsheet-cell", "pc-spreadsheet-colhead"];
          if (col < frozenColumns) classes.push("is-frozen");
          if (selected) classes.push("is-selected");
          if (isActive) classes.push("is-active");
          const marks = column ? `${filters[column.key] ? '<i class="fa-regular fa-filter pc-spreadsheet-mark" aria-hidden="true"></i>' : ""}${sorted !== "none" ? `<i class="fa-regular fa-arrow-${sorted === "ascending" ? "up" : "down"}-short-wide pc-spreadsheet-mark" aria-hidden="true"></i>` : ""}<button type="button" class="pc-spreadsheet-colmenu" tabindex="-1" data-menu="${col}" aria-haspopup="menu" aria-label="${escape(fill(text.columnMenu, { name: column.name || letter(col) }))}"><i class="fa-regular fa-chevron-down" aria-hidden="true"></i></button>` : "";
          return `<div id="${cellId(row, col)}" class="${classes.join(" ")}" role="columnheader" aria-colindex="${col + 2}" aria-sort="${sorted}" data-col="${col}"${selected ? ' aria-selected="true"' : ""} style="width:${widthOf(column)}px"><span class="pc-spreadsheet-colname">${escape(column?.name ?? "")}</span>${marks}</div>`;
        }
        const value = data && column ? data.cells[column.key] : null;
        const classes = ["pc-spreadsheet-cell"];
        if (column?.type === "number") classes.push("is-number");
        if (col < frozenColumns) classes.push("is-frozen");
        if (selected) classes.push("is-selected");
        if (isActive) classes.push("is-active");
        const problem = data && column ? invalid.get(`${data.hash}:${column.key}`) : null;
        if (problem) classes.push("is-invalid");
        return `<div id="${cellId(row, col)}" class="${classes.join(" ")}" role="gridcell" aria-colindex="${col + 2}" data-col="${col}"${rowSelected && col >= range.left && col <= range.right ? ' aria-selected="true"' : ""}${problem ? ` title="${escape(problem)}" aria-invalid="true"` : ""} style="width:${widthOf(column)}px">${escape(formatValue(column, value, { locale }))}</div>`;
      });
      rows.push(`<div class="pc-spreadsheet-row${rowSelected ? " is-selected" : ""}" role="row" aria-rowindex="${row + 1}" data-row="${row}" style="transform:translateY(${row * rowHeight}px)"><div class="pc-spreadsheet-cell pc-spreadsheet-rowhead" role="rowheader" aria-colindex="1">${row + 1}</div>${cells.join("")}${closing}</div>`);
    }
    // the editor, its options and its error stay; the rows are drawn again
    body.querySelectorAll(".pc-spreadsheet-row").forEach((node) => node.remove());
    body.insertAdjacentHTML("afterbegin", rows.join(""));

    if (active && document.getElementById(cellId(active.row, active.col))) {
      scroller.setAttribute("aria-activedescendant", cellId(active.row, active.col));
    } else {
      scroller.removeAttribute("aria-activedescendant");
    }
    if (editing) placeEditor();
    drawRange();
  }

  /** Frames the selected range (more than one cell) with one border round it all. */
  function drawRange() {
    drawCut();
    const selected = engine.selection()?.range;
    // while the fill handle is dragged, the frame stretches over the rows it will fill (dashed)
    const range = filling ? { ...selected, bottom: Math.max(selected.bottom, filling.bottom) } : selected;
    if (!range) {
      rangeBox.hidden = true;
      handle.hidden = true;
      return;
    }
    const drawn = drawnColumns();
    const starts = offsets();
    const right = Math.min(range.right, drawn.length - 1);
    const start = `calc(var(--pc-spreadsheet-rowhead) + ${starts[range.left] ?? 0}px)`;
    const width = starts[right] + widthOf(drawn[right]) - (starts[range.left] ?? 0);
    const single = range.top === range.bottom && range.left === range.right;
    rangeBox.hidden = single && !filling;
    // a range of cells reads as one block: no cell in it is framed on its own
    scroller.classList.toggle("has-range", !single);
    rangeBox.classList.toggle("is-filling", Boolean(filling));
    rangeBox.style.top = `${range.top * rowHeight}px`;
    rangeBox.style.height = `${(range.bottom - range.top + 1) * rowHeight}px`;
    rangeBox.style.insetInlineStart = start;
    rangeBox.style.width = `${width}px`;
    // the fill handle sits on the selection's bottom corner, at the reading end
    handle.hidden = readOnly || Boolean(editing);
    handle.style.top = `${(selected.bottom + 1) * rowHeight - 4}px`;
    handle.style.insetInlineStart = `calc(var(--pc-spreadsheet-rowhead) + ${starts[selected.right] + widthOf(drawn[selected.right]) - 4}px)`;
  }

  /** Draws the moving dashed border round cut cells that wait to be pasted. */
  function drawCut() {
    if (!cutMark) {
      cutBox.hidden = true;
      return;
    }
    const { range } = cutMark;
    const drawn = drawnColumns();
    const starts = offsets();
    const right = Math.min(range.right, drawn.length - 1);
    cutBox.hidden = false;
    cutBox.style.top = `${range.top * rowHeight}px`;
    cutBox.style.height = `${(range.bottom - range.top + 1) * rowHeight}px`;
    cutBox.style.insetInlineStart = `calc(var(--pc-spreadsheet-rowhead) + ${starts[range.left] ?? 0}px)`;
    cutBox.style.width = `${starts[right] + widthOf(drawn[right]) - (starts[range.left] ?? 0)}px`;
  }

  /** Repeats the selection's rows down to a row (the fill handle's drop), as one undoable paste. */
  function fillDown(bottom) {
    const range = engine.selection()?.range;
    if (!range || bottom <= range.bottom) return;
    const source = engine.copy(range)?.rows;
    if (!source?.length) return;
    const lines = Array.from({ length: bottom - range.bottom }, (_, index) => source[index % source.length]);
    const result = engine.paste(serializeDelimited(lines, "\t"), { at: { row: range.bottom + 1, col: range.left }, addColumns: true });
    if (result.error) notify(result.error);
    else engine.selectRange({ row: range.top, col: range.left }, { row: bottom, col: range.right });
  }

  /** A cell's spreadsheet address, e.g. B3. */
  function address(row, col) {
    return `${letter(col)}${row + 1}`;
  }

  /** Shows the active cell's address (or the range's) and its value in the formula bar. */
  function updateFormula() {
    const selection = engine.selection();
    if (!selection) {
      refBox.textContent = "";
      valueBox.value = "";
      return;
    }
    const { anchor, range } = selection;
    refBox.textContent = range.top === range.bottom && range.left === range.right
      ? address(anchor.row, anchor.col)
      : `${address(range.top, range.left)}:${address(range.bottom, range.right)}`;
    if (document.activeElement !== valueBox) {
      valueBox.value = engine.editText(anchor.row, anchor.col);
      valueBox.removeAttribute("aria-invalid");
    }
  }

  /** Tells the page the count, sum and average of a selected range's values, or "" for a single cell. */
  function reportStatus() {
    const range = engine.selection()?.range;
    if (!range || (range.top === range.bottom && range.left === range.right)) return onStatus("");
    let count = 0;
    let numbers = 0;
    let sum = 0;
    for (let row = range.top; row <= range.bottom; row += 1) {
      for (let col = range.left; col <= range.right; col += 1) {
        const value = engine.value(row, col);
        if (value === null || value === undefined || value === "") continue;
        count += 1;
        if (typeof value === "number") {
          numbers += 1;
          sum += value;
        }
      }
    }
    const format = (value) => new Intl.NumberFormat(locale || undefined, { maximumFractionDigits: 2 }).format(value);
    const parts = [fill(text.count, { count: format(count) })];
    if (numbers) parts.push(fill(text.sum, { sum: format(sum) }), fill(text.average, { average: format(sum / numbers) }));
    onStatus(parts.join(" · "));
  }

  // ---- menus --------------------------------------------------------------------------------------------------

  /**
   * Opens a menu of actions at a point (a right-click) or under an element (a header's button).
   *
   * @param {Array<{label: string, icon?: string, run: () => void, danger?: boolean} | "-">} items
   */
  function openMenu(items, { x, y, anchor } = {}) {
    const shown = items.filter((item, index) => item !== "-" || (index > 0 && items[index - 1] !== "-"));
    menu.innerHTML = shown.map((item, index) => (item === "-"
      ? '<div class="pc-spreadsheet-menu-line" role="separator"></div>'
      : `<button type="button" class="pc-spreadsheet-menu-item${item.danger ? " is-danger" : ""}" role="menuitem" tabindex="-1" data-item="${index}"><i class="fa-regular ${item.icon || "fa-circle-small"}" aria-hidden="true"></i>${escape(item.label)}</button>`)).join("");
    menu.hidden = false;
    const box = element.getBoundingClientRect();
    const target = anchor ? anchor.getBoundingClientRect() : { left: x, right: x, bottom: y, top: y };
    const rtl = getComputedStyle(element).direction === "rtl";
    let left = (rtl ? target.right - menu.offsetWidth : target.left) - box.left;
    let top = target.bottom - box.top + 2;
    left = Math.max(4, Math.min(left, box.width - menu.offsetWidth - 4));
    if (top + menu.offsetHeight > box.height) top = Math.max(4, target.top - box.top - menu.offsetHeight - 2);
    menu.style.left = `${left}px`;
    menu.style.top = `${top}px`;
    menu.items = shown;
    menu.querySelector("[role=menuitem]")?.focus();
  }

  /** Closes the menu; focus goes back to the grid. */
  function closeMenu(refocus = true) {
    if (menu.hidden) return;
    menu.hidden = true;
    if (refocus) scroller.focus({ preventScroll: true });
  }

  /** The actions on a column: this viewer's sort and filter, freezing, and (when editable) inserting and deleting. */
  function columnMenu(col, anchor) {
    const column = engine.columns()[col];
    if (!column) return;
    const sort = engine.sort();
    const filtered = Boolean(engine.filters()[column.key]);
    // the page's own actions on the column (its settings panel, ...) come first, when the sheet is editable
    const pageActions = readOnly ? [] : (options.columnActions || []).map((action) => ({ ...action, run: () => action.run(column) }));
    openMenu([
      ...(pageActions.length ? [...pageActions, "-"] : []),
      { label: text.sortAsc, icon: "fa-arrow-down-a-z", run: () => engine.setSort(column.key, "asc") },
      { label: text.sortDesc, icon: "fa-arrow-down-z-a", run: () => engine.setSort(column.key, "desc") },
      ...(sort?.key === column.key ? [{ label: text.clearSort, icon: "fa-xmark", run: () => engine.setSort(null) }] : []),
      "-",
      { label: text.filter, icon: "fa-filter", keepOpen: true, run: () => askFilter(column) },
      ...(filtered ? [{ label: text.clearFilter, icon: "fa-filter-slash", run: () => engine.setFilter(column.key, null) }] : []),
      "-",
      { label: frozenColumns ? text.unfreeze : text.freeze, icon: "fa-table-columns", run: () => setFrozen(frozenColumns ? 0 : 1) },
      ...(readOnly ? [] : [
        "-",
        { label: text.insertLeft, icon: "fa-arrow-left-to-line", run: () => engine.addColumn({}, col) },
        { label: text.insertRight, icon: "fa-arrow-right-to-line", run: () => engine.addColumn({}, col + 1) },
        { label: text.deleteColumn, icon: "fa-trash-can", danger: true, run: () => engine.deleteColumn(column.key) },
      ]),
    ], { anchor });
  }

  /** Turns the open menu into a field for the text a column's cells must contain (Enter filters, empty clears). */
  function askFilter(column) {
    menu.hidden = false;
    menu.innerHTML = `<form class="pc-spreadsheet-menu-form"><label class="pc-spreadsheet-menu-label" for="${id}-filter">${escape(text.filter)}</label><input id="${id}-filter" class="pc-input pc-input-sm" autocomplete="off" value="${escape(engine.filters()[column.key]?.text ?? "")}"></form>`;
    const input = menu.querySelector("input");
    menu.querySelector("form").addEventListener("submit", (event) => {
      event.preventDefault();
      engine.setFilter(column.key, input.value.trim() ? { text: input.value.trim() } : null);
      closeMenu();
    });
    input.focus();
    input.select();
  }

  /** The actions on the selected cells and their rows. */
  function cellMenu(event) {
    const range = engine.selection()?.range;
    if (!range) return;
    const copyCells = (type) => {
      scroller.focus({ preventScroll: true });
      document.execCommand(type);
    };
    openMenu([
      { label: text.copy, icon: "fa-copy", run: () => copyCells("copy") },
      ...(readOnly ? [] : [
        { label: text.cut, icon: "fa-scissors", run: () => copyCells("cut") },
        { label: text.pasteHint, icon: "fa-paste", run: () => notify(text.pasteHint) },
        "-",
        { label: text.insertAbove, icon: "fa-arrow-up-to-line", run: () => engine.insertRows(range.top, range.bottom - range.top + 1) },
        { label: text.insertBelow, icon: "fa-arrow-down-to-line", run: () => engine.insertRows(range.bottom + 1, range.bottom - range.top + 1) },
        "-",
        { label: text.clearCells, icon: "fa-eraser", run: () => engine.clear() },
        { label: text.deleteRows, icon: "fa-trash-can", danger: true, run: () => engine.deleteSelectedRows() },
      ]),
    ], { x: event.clientX, y: event.clientY });
  }

  /** Freezes the first column (1) or not (0). */
  function setFrozen(count) {
    const next = count ? 1 : 0;
    if (next === frozenColumns) return;
    frozenColumns = next;
    draw();
    options.onFreeze?.(frozenColumns);
  }

  /** Draws everything again, once per frame however often it's asked. */
  function schedule({ head = false } = {}) {
    if (head) schedule.head = true;
    if (frame) return;
    frame = requestAnimationFrame(() => {
      frame = null;
      if (schedule.head) drawHead();
      schedule.head = false;
      drawBody();
    });
  }

  /** Draws everything now. */
  function draw() {
    if (frame) cancelAnimationFrame(frame);
    frame = null;
    schedule.head = false;
    drawHead();
    drawBody();
  }

  // ---- scrolling and announcing -----------------------------------------------------------------------------------

  /** Scrolls the cell into view (below the header, past the frozen columns) and draws it. */
  function reveal(row, col) {
    const top = headerHeight + row * rowHeight;
    if (top - headerHeight < scroller.scrollTop) scroller.scrollTop = top - headerHeight;
    else if (top + rowHeight > scroller.scrollTop + scroller.clientHeight) scroller.scrollTop = top + rowHeight - scroller.clientHeight;
    draw();
    const cell = document.getElementById(cellId(row, col));
    if (cell && col >= frozenColumns) cell.scrollIntoView({ block: "nearest", inline: "nearest" });
  }

  /** Tells screen readers which cell is active and what it holds. */
  function announce() {
    const active = engine.selection()?.anchor;
    const column = active && engine.columns()[active.col];
    if (!column) return;
    const value = engine.text(active.row, active.col);
    live.textContent = fill(text.announce, { column: column.name, row: active.row + 1, value: value === "" ? text.empty : value });
  }

  // ---- editing ------------------------------------------------------------------------------------------------

  /** Lays the editor over the active cell. */
  function placeEditor() {
    const { row, col } = editing;
    const column = engine.columns()[col];
    editor.style.top = `${row * rowHeight}px`;
    editor.style.insetInlineStart = `calc(var(--pc-spreadsheet-rowhead) + ${offsets()[col]}px)`;
    editing.width = widthOf(column);
    fitEditor();
    error.style.top = `${(row + 1) * rowHeight}px`;
    error.style.insetInlineStart = editor.style.insetInlineStart;
  }

  /**
   * Sizes the editor to its cell, as Excel does; text longer than the cell widens it towards the reading end (up to
   * four cells' width), numbers stay in the cell and scroll.
   */
  function fitEditor() {
    if (!editing) return;
    editor.style.width = `${editing.width}px`;
    if (editor.classList.contains("is-number") || editor.scrollWidth <= editor.clientWidth) return;
    editor.style.width = `${Math.min(editor.scrollWidth + 6, editing.width * 4)}px`;
  }

  /** Opens the editor on the active cell, with its value or (when typing started it) the typed text. */
  function startEditing(initial) {
    if (readOnly) {
      notify(text.readOnly);
      return;
    }
    const active = engine.selection()?.anchor;
    if (!active) return;
    // a cell past the data (no row or column yet) edits as text; saving it adds what it needs
    const column = engine.columns()[active.col] ?? { type: "text", name: letter(active.col) };
    reveal(active.row, active.col);
    editing = { row: active.row, col: active.col, hash: engine.rowAt(active.row)?.hash ?? null };
    options_.innerHTML = (column.options || []).map((option) => `<option value="${escape(option)}"></option>`).join("");
    if (column.type === "choice") editor.setAttribute("list", options_.id);
    else editor.removeAttribute("list");
    editor.inputMode = column.type === "number" ? "decimal" : "text";
    editor.setAttribute("aria-label", column.name);
    editor.value = initial ?? engine.editText(active.row, active.col);
    editor.classList.toggle("is-number", column.type === "number");
    editor.removeAttribute("aria-invalid");
    error.hidden = true;
    editor.hidden = false;
    placeEditor();
    editor.focus();
    // the caret goes after the text, as Excel's F2 puts it; what's typed is kept step by step for Ctrl+Z / Ctrl+Y
    editor.setSelectionRange(editor.value.length, editor.value.length);
    // started by typing: the cell's value before it is the first step back
    editing.history = initial === undefined ? [editor.value] : [engine.editText(active.row, active.col), editor.value];
    editing.step = editing.history.length - 1;
    element.classList.add("is-editing");
    refBox.dataset.editing = text.editing;
  }

  /** Closes the editor, saving its value unless cancelled; false when the value was refused (the editor stays). */
  function stopEditing(save = true) {
    if (!editing) return true;
    if (save) {
      // a row may have moved (others' changes, a sort) while it was edited; a new one is where it was opened
      const row = editing.hash ? engine.rowIndex(editing.hash) : editing.row;
      const result = row < 0 ? { ok: true } : engine.setCell(row, editing.col, editor.value);
      if (!result.ok) {
        editor.setAttribute("aria-invalid", "true");
        error.textContent = result.error;
        error.hidden = false;
        editor.focus();
        return false;
      }
      invalid.delete(`${editing.hash}:${engine.columns()[editing.col]?.key}`);
    }
    editing = null;
    element.classList.remove("is-editing");
    delete refBox.dataset.editing;
    editor.hidden = true;
    error.hidden = true;
    scroller.focus({ preventScroll: true });
    schedule();
    return true;
  }

  // ---- selection ------------------------------------------------------------------------------------------------

  /** Moves the active cell and keeps it in view; false when it couldn't move (so the key can scroll the page). */
  function move(rowStep, colStep, how = {}) {
    const before = engine.selection();
    const cell = engine.move(rowStep, colStep, how);
    const after = engine.selection();
    if (before && JSON.stringify(before.anchor) === JSON.stringify(after.anchor) && JSON.stringify(before.focus) === JSON.stringify(after.focus)) return false;
    reveal(cell.row, cell.col);
    return true;
  }

  /** The cell under a pointer, or null. */
  function cellAt(event) {
    const target = event.target.closest?.(".pc-spreadsheet-cell[data-col]");
    const row = target?.closest(".pc-spreadsheet-row[data-row]");
    if (!target || !row) return null;
    return { row: Number(row.dataset.row), col: Number(target.dataset.col) };
  }

  /** The cell under a point while dragging (the pointer may be over another element by then). */
  function cellAtPoint(x, y) {
    const node = document.elementFromPoint(x, y);
    return node && scroller.contains(node) ? cellAt({ target: node }) : null;
  }

  // ---- clipboard ------------------------------------------------------------------------------------------------

  /** True when the grid has focus and isn't editing (so clipboard keys act on its cells). */
  function owns() {
    return !editing && document.activeElement === scroller;
  }

  /** Puts the selection on the clipboard. */
  function onCopy(event) {
    if (!owns()) return;
    const copied = engine.copy();
    if (!copied) return;
    event.preventDefault();
    event.clipboardData.setData("text/plain", copied.text);
    event.clipboardData.setData("text/html", copied.html);
    // a cut keeps its cells until they're pasted, marked by a moving dashed border; a copy drops an earlier cut
    cutMark = event.type === "cut" && !readOnly ? { range: { ...engine.selection().range }, text: copied.text } : null;
    drawRange();
  }

  /** Pastes the clipboard's text into the sheet. */
  function onPaste(event) {
    if (!owns() || readOnly) return;
    const pasted = event.clipboardData.getData("text/plain");
    if (!pasted) return;
    event.preventDefault();
    // pasting what was cut here moves it (the cut cells empty); anything else pastes as a copy. Either way, as in a
    // spreadsheet, a paste wider than the columns so far fills the empty ones past them
    const cut = cutMark && cutMark.text === pasted ? cutMark : null;
    cutMark = null;
    const target = engine.selection()?.range;
    const result = cut && target
      ? engine.moveCells(cut.range, { row: target.top, col: target.left })
      : engine.paste(pasted, { addColumns: true });
    drawRange();
    if (result.error) return notify(result.error);
    result.errors.forEach((problem) => {
      const row = engine.rowAt(problem.row);
      const column = engine.columns()[problem.col];
      if (row && column) invalid.set(`${row.hash}:${column.key}`, `${problem.error} (${problem.input})`);
    });
    if (result.errors.length) notify(fill(text.skipped, { count: result.errors.length }));
    schedule();
  }

  // ---- events -------------------------------------------------------------------------------------------------------

  /** Listens, and remembers how to stop. */
  function listen(target, type, handler, listenerOptions) {
    target.addEventListener(type, handler, listenerOptions);
    cleanups.push(() => target.removeEventListener(type, handler, listenerOptions));
  }

  listen(scroller, "scroll", () => schedule(), { passive: true });

  listen(scroller, "keydown", (event) => {
    if (event.target !== scroller || event.defaultPrevented) return;
    const ctrl = event.ctrlKey || event.metaKey;
    const shift = event.shiftKey;
    const rtl = getComputedStyle(scroller).direction === "rtl";
    const page = Math.max(1, Math.floor((scroller.clientHeight - headerHeight) / rowHeight) - 1);
    let handled = true;

    switch (event.key) {
      case "ArrowDown":
        handled = move(1, 0, { extend: shift, edge: ctrl });
        break;
      case "ArrowUp":
        handled = move(-1, 0, { extend: shift, edge: ctrl });
        break;
      case "ArrowRight":
        handled = move(0, rtl ? -1 : 1, { extend: shift, edge: ctrl });
        break;
      case "ArrowLeft":
        handled = move(0, rtl ? 1 : -1, { extend: shift, edge: ctrl });
        break;
      case "PageDown":
        handled = move(page, 0, { extend: shift });
        break;
      case "PageUp":
        handled = move(-page, 0, { extend: shift });
        break;
      case "Home":
        handled = move(ctrl ? -engine.rowCount() : 0, -engine.columns().length, { extend: shift });
        break;
      case "End":
        handled = move(ctrl ? engine.rowCount() : 0, engine.columns().length, { extend: shift });
        break;
      case "Tab": {
        const active = engine.selection()?.anchor ?? { row: 0, col: 0 };
        const last = engine.columns().length - 1;
        if (!shift && active.col < last) handled = move(0, 1);
        else if (!shift && active.row < engine.rowCount() - 1) handled = move(1, -last);
        else if (shift && active.col > 0) handled = move(0, -1);
        else if (shift && active.row > 0) handled = move(-1, last);
        // at either end Tab leaves the grid
        else handled = false;
        break;
      }
      case "Enter":
        if (shift) handled = move(-1, 0);
        else startEditing();
        break;
      case "F2":
        startEditing();
        break;
      case "Escape":
        // first it drops a waiting cut (as a spreadsheet does), then a range back to its active cell
        if (cutMark) {
          cutMark = null;
          drawRange();
        } else if (engine.selection()) engine.select(engine.selection().anchor.row, engine.selection().anchor.col);
        else handled = false;
        break;
      case "Delete":
      case "Backspace":
        if (readOnly) handled = false;
        else engine.clear();
        break;
      default:
        if (ctrl && event.key.toLowerCase() === "a") engine.selectAll();
        else if (ctrl && !shift && event.key.toLowerCase() === "z" && !readOnly) engine.undo();
        else if (ctrl && ((shift && event.key.toLowerCase() === "z") || event.key.toLowerCase() === "y") && !readOnly) engine.redo();
        else if (!ctrl && !event.altKey && event.key.length === 1 && !readOnly) startEditing(event.key);
        // an input method (Chinese, Japanese, ...) is starting: open the editor and let it type there
        else if ((event.isComposing || event.keyCode === 229) && !readOnly) {
          startEditing("");
          return;
        } else handled = false;
    }
    if (handled) event.preventDefault();
  });

  listen(editor, "keydown", (event) => {
    if (event.isComposing) return;
    const ctrl = event.ctrlKey || event.metaKey;
    const key = event.key.toLowerCase();
    const undoKey = ctrl && !event.shiftKey && key === "z";
    const redoKey = ctrl && ((event.shiftKey && key === "z") || key === "y");
    if (undoKey || redoKey) {
      event.preventDefault();
      // first through what's been typed in the cell; past its start, out of the cell and through the sheet's changes
      const step = editing.step + (undoKey ? -1 : 1);
      if (step >= 0 && step < editing.history.length) {
        editing.step = step;
        editor.value = editing.history[step];
        fitEditor();
      } else if (undoKey && editing.step === 0) {
        stopEditing(false);
        engine.undo();
      } else if (redoKey && editing.step === editing.history.length - 1 && editing.history.length === 1) {
        stopEditing(false);
        engine.redo();
      }
      return;
    }
    if (event.key === "Escape") {
      event.preventDefault();
      stopEditing(false);
    } else if (event.key === "Enter" || event.key === "Tab") {
      event.preventDefault();
      if (!stopEditing(true)) return;
      if (event.key === "Enter") move(event.shiftKey ? -1 : 1, 0);
      else move(0, event.shiftKey ? -1 : 1);
    }
  });

  // leaving the editor (a click elsewhere) saves it; a refused value is put back as it was
  listen(editor, "input", () => {
    // each edit is a step back for Ctrl+Z; typing after stepping back drops the steps ahead
    editing.history = editing.history.slice(0, editing.step + 1);
    editing.history.push(editor.value);
    editing.step = editing.history.length - 1;
    fitEditor();
  });

  listen(editor, "blur", () => {
    if (editing && !stopEditing(true)) stopEditing(false);
  });

  listen(scroller, "pointerdown", (event) => {
    if (event.button !== 0 || editor.contains(event.target)) return;
    if (event.target.closest(".pc-spreadsheet-colmenu")) return;

    if (event.target === handle) {
      filling = { pointerId: event.pointerId, bottom: engine.selection().range.bottom };
      handle.setPointerCapture(event.pointerId);
      event.preventDefault();
      return;
    }

    const resize = event.target.closest("[data-resize]");
    if (resize) {
      const column = engine.columns()[Number(resize.dataset.resize)];
      resizing = { column, startX: event.clientX, startWidth: widthOf(column), rtl: getComputedStyle(scroller).direction === "rtl" };
      resize.setPointerCapture(event.pointerId);
      event.preventDefault();
      return;
    }
    if (event.target.closest(".pc-spreadsheet-all")) {
      engine.selectAll();
      scroller.focus({ preventScroll: true });
      return;
    }
    const colHead = event.target.closest(".pc-spreadsheet-letter[data-col]");
    if (colHead) {
      engine.selectColumn(Number(colHead.dataset.col), { extend: event.shiftKey });
      scroller.focus({ preventScroll: true });
      return;
    }
    const rowHead = event.target.closest(".pc-spreadsheet-rowhead");
    if (rowHead) {
      const rowElement = rowHead.closest(".pc-spreadsheet-row[data-row]");
      // the names row's number (1) selects nothing
      if (rowElement) engine.selectRow(Number(rowElement.dataset.row), { extend: event.shiftKey });
      scroller.focus({ preventScroll: true });
      return;
    }
    const cell = cellAt(event);
    if (!cell) return;
    if (editing) stopEditing(true);
    const active = engine.selection()?.anchor;
    const wasActive = active && active.row === cell.row && active.col === cell.col;
    // a double-click is two presses on one cell in quick succession; the browser's own dblclick can't be relied on,
    // since the first press redraws the rows and the element it landed on is gone by the second
    const now = performance.now();
    const double = event.pointerType === "mouse" && !event.shiftKey && lastPress
      && now - lastPress.time < DOUBLE_CLICK_MS && lastPress.row === cell.row && lastPress.col === cell.col;
    lastPress = double ? null : { time: now, row: cell.row, col: cell.col };
    engine.select(cell.row, cell.col, { extend: event.shiftKey });
    scroller.focus({ preventScroll: true });
    if (double) {
      event.preventDefault();
      startEditing();
      return;
    }
    // a touch scrolls; a mouse drags out a selection; a second tap on the active cell edits it
    if (event.pointerType === "mouse") {
      dragging = { pointerId: event.pointerId };
      scroller.setPointerCapture(event.pointerId);
    } else if (wasActive) {
      startEditing();
    }
  });

  listen(scroller, "pointermove", (event) => {
    if (filling) {
      const cell = cellAtPoint(event.clientX, event.clientY);
      if (cell && cell.row !== filling.bottom) {
        filling.bottom = Math.max(cell.row, engine.selection().range.bottom);
        drawRange();
      }
      return;
    }
    if (resizing) {
      const delta = (event.clientX - resizing.startX) * (resizing.rtl ? -1 : 1);
      resizing.column.width = Math.max(MIN_WIDTH, Math.round(resizing.startWidth + delta));
      schedule({ head: true });
      return;
    }
    if (!dragging || dragging.pointerId !== event.pointerId) return;
    const cell = cellAtPoint(event.clientX, event.clientY);
    const focus = engine.selection()?.focus;
    if (cell && (!focus || focus.row !== cell.row || focus.col !== cell.col)) engine.select(cell.row, cell.col, { extend: true });
  });

  /** Ends a drag or a resize; a resize becomes one change (so it's saved and undoable). */
  function release() {
    if (filling) {
      const { bottom } = filling;
      filling = null;
      fillDown(bottom);
      drawRange();
    }
    if (resizing) {
      const { column, startWidth } = resizing;
      const width = column.width;
      resizing = null;
      column.width = startWidth;
      if (width !== startWidth) engine.updateColumn(column.key, { width });
      schedule({ head: true });
    }
    dragging = null;
  }
  listen(scroller, "pointerup", release);
  listen(scroller, "pointercancel", release);

  listen(scroller, "click", (event) => {
    const button = event.target.closest("[data-menu]");
    if (button) columnMenu(Number(button.dataset.menu), button);
  });

  // a right-click on a cell or row number: it joins the selection (unless it's in it already), then its menu opens
  listen(scroller, "contextmenu", (event) => {
    const rowElement = event.target.closest(".pc-spreadsheet-row[data-row]");
    const onRowHead = Boolean(event.target.closest(".pc-spreadsheet-rowhead"));
    const cell = cellAt(event);
    if (!cell && !(onRowHead && rowElement)) return;
    event.preventDefault();
    if (editing) stopEditing(true);
    const range = engine.selection()?.range;
    const row = cell ? cell.row : Number(rowElement.dataset.row);
    const inside = range && row >= range.top && row <= range.bottom && (!cell || (cell.col >= range.left && cell.col <= range.right));
    if (!inside) {
      if (cell) engine.select(cell.row, cell.col);
      else engine.selectRow(row);
    }
    scroller.focus({ preventScroll: true });
    cellMenu(event);
  });

  // a menu item runs its action; the filter item turns the menu into its field instead of closing it
  listen(menu, "click", (event) => {
    const button = event.target.closest("[data-item]");
    if (!button) return;
    const item = menu.items[Number(button.dataset.item)];
    if (item.keepOpen) {
      item.run();
      return;
    }
    closeMenu();
    item.run();
  });

  listen(menu, "keydown", (event) => {
    const items = [...menu.querySelectorAll("[role=menuitem]")];
    const index = items.indexOf(document.activeElement);
    if (event.key === "Escape") {
      event.preventDefault();
      closeMenu();
    } else if (event.key === "Tab") {
      closeMenu(false);
    } else if (items.length && (event.key === "ArrowDown" || event.key === "ArrowUp")) {
      event.preventDefault();
      items[(index + (event.key === "ArrowDown" ? 1 : -1) + items.length) % items.length].focus();
    } else if (items.length && (event.key === "Home" || event.key === "End")) {
      event.preventDefault();
      items[event.key === "Home" ? 0 : items.length - 1].focus();
    }
  });

  listen(document, "pointerdown", (event) => {
    if (!menu.hidden && !menu.contains(event.target) && !event.target.closest?.("[data-menu]")) closeMenu(false);
  });

  // the formula bar: Enter puts its text in the active cell, Escape puts the cell's value back
  listen(valueBox, "keydown", (event) => {
    const active = engine.selection()?.anchor;
    if (!active || readOnly) return;
    if (event.key === "Enter") {
      event.preventDefault();
      const result = engine.setCell(active.row, active.col, valueBox.value);
      if (!result.ok) {
        valueBox.setAttribute("aria-invalid", "true");
        notify(result.error);
        return;
      }
      valueBox.removeAttribute("aria-invalid");
      scroller.focus({ preventScroll: true });
      move(1, 0);
    } else if (event.key === "Escape") {
      event.preventDefault();
      scroller.focus({ preventScroll: true });
      updateFormula();
    }
  });
  listen(valueBox, "blur", () => updateFormula());

  // the formula bar shows only while the sheet has focus (its cells, editor, menu or the bar itself) and slides away
  // when focus leaves. Scrolled down, it opens at once and the rows scroll by its height, so the cell under the pointer
  // stays put. At the top that scroll would tuck row 1 under the letters, so there it opens once a double-click can no
  // longer be under way and pushes the rows down instead.
  const formulaBar = element.querySelector(".pc-spreadsheet-formula");
  let formulaHeight = 0;
  let formulaCarry = 0;
  let formulaFollow = false;
  let formulaTimer = null;
  const formulaObserver = new ResizeObserver(([entry]) => {
    // the bar grows by fractions of a pixel a frame and scrolling rounds them away, so whole pixels are carried
    const height = entry.borderBoxSize?.[0]?.blockSize ?? formulaBar.getBoundingClientRect().height;
    formulaCarry += height - formulaHeight;
    formulaHeight = height;
    const whole = Math.round(formulaCarry);
    if (whole && formulaFollow) {
      // instant: a smooth scroll would let the rows drift while the bar moves
      scroller.scrollTo({ top: scroller.scrollTop + whole, behavior: "instant" });
    }
    formulaCarry -= whole;
  });
  formulaObserver.observe(formulaBar);
  cleanups.push(() => {
    formulaObserver.disconnect();
    clearTimeout(formulaTimer);
  });
  /** Opens or closes the formula bar; the rows follow its height only when it opened that way. */
  function showFormula(open) {
    clearTimeout(formulaTimer);
    if (!open) {
      element.classList.remove("pc-spreadsheet--focused");
      return;
    }
    if (element.classList.contains("pc-spreadsheet--focused")) return;
    formulaFollow = scroller.scrollTop >= 48;
    if (formulaFollow) element.classList.add("pc-spreadsheet--focused");
    else formulaTimer = setTimeout(() => element.classList.add("pc-spreadsheet--focused"), DOUBLE_CLICK_MS);
  }
  listen(element, "focusin", () => showFormula(true));
  listen(element, "focusout", (event) => {
    if (!element.contains(event.relatedTarget)) showFormula(false);
  });

  listen(scroller, "focus", () => {
    if (!engine.selection() && engine.rowCount()) engine.select(0, 0);
  });

  listen(document, "copy", onCopy);
  listen(document, "cut", onCopy);
  listen(document, "paste", onPaste);

  const offEngine = [
    engine.on("change", ({ ops, source }) => {
      // edited cells lose their paste warnings; an edit of the sheet here drops a waiting cut, as in a spreadsheet
      ops.forEach((op) => op.op === "set" && invalid.delete(`${op.row}:${op.col}`));
      if (source !== "remote") cutMark = null;
      schedule({ head: ops.some((op) => op.op.endsWith("Column")) });
      updateFormula();
      reportStatus();
    }),
    engine.on("view", () => {
      schedule({ head: true });
      updateFormula();
      reportStatus();
    }),
    engine.on("selection", () => {
      schedule({ head: true });
      announce();
      updateFormula();
      reportStatus();
    }),
  ];

  const resizeObserver = new ResizeObserver(() => schedule({ head: true }));
  resizeObserver.observe(scroller);

  draw();

  return {
    /** The engine it draws. */
    engine,

    /** Focuses the grid. */
    focus: () => scroller.focus(),

    /** Draws everything again now. */
    draw,

    /** Opens the editor on the active cell. */
    edit: startEditing,

    /** Freezes the first column (1) or not (0). */
    setFrozenColumns: setFrozen,

    /** Marks a cell as refused (e.g. by the server), by row hash and column key; null clears it. */
    markInvalid(hash, key, message) {
      if (message) invalid.set(`${hash}:${key}`, message);
      else invalid.delete(`${hash}:${key}`);
      schedule();
    },

    /** Removes the grid and its listeners. */
    destroy() {
      cleanups.forEach((cleanup) => cleanup());
      offEngine.forEach((off) => off());
      resizeObserver.disconnect();
      if (frame) cancelAnimationFrame(frame);
      element.innerHTML = "";
      element.classList.remove("pc-spreadsheet");
    },
  };
}
