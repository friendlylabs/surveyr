/**
 * The sheet engine: one zone sheet's typed columns and rows, the changes made to them (each with its inverse, for undo
 * and for the server), this viewer's sorting and filtering, and the selection. It draws nothing and knows no DOM; the
 * grid renders it and the page saves its changes.
 *
 * Changes ("ops") name rows by hash and columns by key, so they stay valid whatever the view shows:
 *   { op: "set", row, col, value, previous }
 *   { op: "insertRows", rows: [{ hash, position, cells }] }        { op: "deleteRows", rows: [...] }
 *   { op: "moveRows", moves: [{ hash, from, to }] }                 (positions)
 *   { op: "addColumn", column, index, cells? }                      { op: "deleteColumn", column, index, cells }
 *   { op: "updateColumn", key, changes, previous }                  { op: "moveColumn", key, from, to }
 * Every command is one undo step and one "change" event ({ ops, source: "local" | "undo" | "redo" | "remote" }).
 * Rows and columns in the commands' arguments are view positions (the row's index after sorting and filtering, the
 * column's index), except where a hash or key is asked for.
 */
import { newColumnKey, newRowHash } from "./keys.js";
import { compareValues, editText, formatValue, MESSAGES, parseValue, TYPES } from "./types.js";
import { htmlTable, parseDelimited, serializeDelimited } from "./delimited.js";

/** Engine messages, in English unless the page passes its own (types.js MESSAGES too). */
export const ENGINE_MESSAGES = {
  nameRequired: "Give the column a name.",
  nameTaken: "Another column is already called \":name\".",
  nameLong: "A column's name is at most :max characters.",
  tooManyColumns: "A sheet has at most :max columns.",
  tooManyRows: "A sheet has at most :max rows.",
  badType: "Pick a column type.",
  newColumn: "Column :number",
};

/** Longest column name (the server's limit too). */
export const NAME_MAX = 100;

/** Undo steps kept. */
const UNDO_LIMIT = 200;

/** Replaces :name placeholders. */
function fill(text, values) {
  return Object.entries(values).reduce((out, [key, value]) => out.replaceAll(`:${key}`, value), text);
}

/** A deep copy of plain data. */
function copy(value) {
  return value === undefined ? undefined : JSON.parse(JSON.stringify(value));
}

/** Empty, as a stored cell sees it. */
function isEmpty(value) {
  return value === null || value === undefined || value === "";
}

/**
 * A sheet engine.
 *
 * @param {{
 *   columns?: Array<{key: string, name: string, type: string, options?: string[], width?: number, public?: boolean}>,
 *   rows?: Array<{hash: string, position: number, cells: object}>,
 *   locale?: string, messages?: object, maxColumns?: number, maxRows?: number, minRows?: number, minColumns?: number,
 *   headerRow?: boolean
 * }} options  headerRow (the default): view row 0 is row 1 of the sheet, the column names
 */
export function createSheetEngine({ columns = [], rows = [], locale, messages = {}, maxColumns = 100, maxRows = 200000, minRows = 50000, minColumns = 26, headerRow = true } = {}) {
  // row 1 holds the column names (edited like any cell; forms read the rows below by them)
  const HEAD = headerRow ? 1 : 0;
  const text = { ...MESSAGES, ...ENGINE_MESSAGES, ...messages };
  const context = { locale, messages: text };
  const cols = copy(columns);
  const byHash = new Map();
  let order = [];
  let sort = null;
  const filters = new Map();
  let view = null;
  let viewIndex = null;
  let selection = null;
  let undoStack = [];
  let redoStack = [];
  let pending = null;
  const listeners = { change: new Set(), view: new Set(), selection: new Set() };

  rows.forEach((row) => byHash.set(row.hash, { hash: row.hash, position: Number(row.position), cells: { ...(row.cells || {}) } }));
  reorder();

  // ---- storage ------------------------------------------------------------------------------------------------

  /** Puts the stored rows back in position order (ties by hash). */
  function reorder() {
    order = [...byHash.values()]
      .sort((a, b) => a.position - b.position || (a.hash < b.hash ? -1 : a.hash > b.hash ? 1 : 0))
      .map((row) => row.hash);
    view = null;
  }

  /** The column with the key, or undefined. */
  function columnByKey(key) {
    return cols.find((column) => column.key === key);
  }

  /** Applies one op to the stored data; false when what it names is gone (a remote change got there first). */
  function apply(op) {
    switch (op.op) {
      case "set": {
        const row = byHash.get(op.row);
        if (!row || !columnByKey(op.col)) return false;
        if (isEmpty(op.value)) delete row.cells[op.col];
        else row.cells[op.col] = op.value;
        view = null;
        return true;
      }
      case "insertRows": {
        let applied = false;
        op.rows.forEach((row) => {
          if (byHash.has(row.hash)) return;
          byHash.set(row.hash, { hash: row.hash, position: row.position, cells: { ...(row.cells || {}) } });
          applied = true;
        });
        if (applied) reorder();
        return applied;
      }
      case "deleteRows": {
        let applied = false;
        op.rows.forEach((row) => {
          applied = byHash.delete(row.hash) || applied;
        });
        if (applied) reorder();
        return applied;
      }
      case "moveRows": {
        let applied = false;
        op.moves.forEach((move) => {
          const row = byHash.get(move.hash);
          if (!row) return;
          row.position = move.to;
          applied = true;
        });
        if (applied) reorder();
        return applied;
      }
      case "addColumn": {
        if (columnByKey(op.column.key)) return false;
        cols.splice(Math.min(op.index, cols.length), 0, copy(op.column));
        Object.entries(op.cells || {}).forEach(([hash, value]) => {
          const row = byHash.get(hash);
          if (row && !isEmpty(value)) row.cells[op.column.key] = value;
        });
        view = null;
        return true;
      }
      case "deleteColumn": {
        const index = cols.findIndex((column) => column.key === op.column.key);
        if (index < 0) return false;
        cols.splice(index, 1);
        byHash.forEach((row) => delete row.cells[op.column.key]);
        if (sort?.key === op.column.key) sort = null;
        filters.delete(op.column.key);
        view = null;
        return true;
      }
      case "updateColumn": {
        const column = columnByKey(op.key);
        if (!column) return false;
        Object.assign(column, copy(op.changes));
        view = null;
        return true;
      }
      case "moveColumn": {
        const index = cols.findIndex((column) => column.key === op.key);
        if (index < 0) return false;
        const [column] = cols.splice(index, 1);
        cols.splice(Math.min(op.to, cols.length), 0, column);
        return true;
      }
      default:
        return false;
    }
  }

  /** The op that undoes the op. */
  function inverse(op) {
    switch (op.op) {
      case "set":
        return { op: "set", row: op.row, col: op.col, value: op.previous ?? null, previous: op.value ?? null };
      case "insertRows":
        return { op: "deleteRows", rows: copy(op.rows) };
      case "deleteRows":
        return { op: "insertRows", rows: copy(op.rows) };
      case "moveRows":
        return { op: "moveRows", moves: op.moves.map((move) => ({ hash: move.hash, from: move.to, to: move.from })) };
      case "addColumn":
        return { op: "deleteColumn", column: copy(op.column), index: op.index, cells: copy(op.cells || {}) };
      case "deleteColumn":
        return { op: "addColumn", column: copy(op.column), index: op.index, cells: copy(op.cells || {}) };
      case "updateColumn":
        return { op: "updateColumn", key: op.key, changes: copy(op.previous), previous: copy(op.changes) };
      case "moveColumn":
        return { op: "moveColumn", key: op.key, from: op.to, to: op.from };
      default:
        throw new Error(`Unknown op "${op.op}"`);
    }
  }

  function emit(event, payload) {
    listeners[event].forEach((listener) => listener(payload));
  }

  /** Applies the op as part of the running command. */
  function record(op) {
    if (!pending) throw new Error("Changes are made inside a command");
    if (apply(op)) pending.push(op);
  }

  /** Runs a command: its ops become one undo step and one change event. Returns what the command returns. */
  function command(label, run) {
    if (pending) return run();
    pending = [];
    let result;
    try {
      result = run();
    } finally {
      const ops = pending;
      pending = null;
      if (ops.length) {
        undoStack.push({ label, ops });
        if (undoStack.length > UNDO_LIMIT) undoStack.shift();
        redoStack = [];
        clampSelection();
        emit("change", { ops, source: "local", label });
      }
    }
    return result;
  }

  // ---- the view -----------------------------------------------------------------------------------------------

  /** True when the row passes every filter. */
  function passes(row) {
    for (const [key, filter] of filters) {
      const column = columnByKey(key);
      if (!column) continue;
      const value = row.cells[key];
      if (filter.values) {
        if (!filter.values.includes(editText(column, value, context))) return false;
      } else if (filter.text) {
        const needle = filter.text.toLocaleLowerCase();
        const shown = formatValue(column, value, context).toLocaleLowerCase();
        if (!shown.includes(needle) && !editText(column, value, context).toLocaleLowerCase().includes(needle)) return false;
      }
    }
    return true;
  }

  /** The rows this viewer sees, in order (built when something changed). */
  function rowsInView() {
    if (view) return view;
    let hashes = filters.size ? order.filter((hash) => passes(byHash.get(hash))) : order.slice();
    const column = sort && columnByKey(sort.key);
    if (column) {
      const rank = new Map(order.map((hash, index) => [hash, index]));
      const direction = sort.direction === "desc" ? -1 : 1;
      hashes.sort((a, b) => {
        const valueA = byHash.get(a).cells[column.key];
        const valueB = byHash.get(b).cells[column.key];
        const emptyA = isEmpty(valueA);
        const emptyB = isEmpty(valueB);
        // empty cells last, whichever way
        const result = emptyA || emptyB ? (emptyA === emptyB ? 0 : emptyA ? 1 : -1) : direction * compareValues(column, valueA, valueB, context);
        return result || rank.get(a) - rank.get(b);
      });
    }
    view = hashes;
    viewIndex = null;
    return view;
  }

  /** The row's index in the view (after row 1, the names, when there is one), or -1. */
  function indexOfHash(hash) {
    const hashes = rowsInView();
    if (!viewIndex) viewIndex = new Map(hashes.map((key, index) => [key, index]));
    const index = viewIndex.get(hash);
    return index === undefined ? -1 : index + HEAD;
  }

  /** The data row at a view index, or undefined (row 1 when it holds the names, or past the last row). */
  function rowAt(index) {
    if (index < HEAD) return undefined;
    const hash = rowsInView()[index - HEAD];
    return hash ? byHash.get(hash) : undefined;
  }

  /** True for the view row holding the column names. */
  function isNames(row) {
    return HEAD === 1 && row === 0;
  }

  /** Rows in the view: the names row, then the data rows that pass the filters. */
  function viewRowCount() {
    return rowsInView().length + HEAD;
  }

  // ---- selection ----------------------------------------------------------------------------------------------

  /** How far the sheet reaches, empty rows and columns past the data included (as a spreadsheet's do). */
  function extent() {
    return { rows: Math.min(maxRows + HEAD, Math.max(viewRowCount(), minRows)), cols: Math.min(maxColumns, Math.max(cols.length, minColumns)) };
  }

  /** A cell position kept inside the sheet (its empty reaches included). */
  function clampCell(cell) {
    const { rows: lastRows, cols: lastCols } = extent();
    return { row: Math.min(Math.max(0, cell.row), lastRows - 1), col: Math.min(Math.max(0, cell.col), lastCols - 1) };
  }

  /** Keeps the selection inside the sheet after rows or columns went. */
  function clampSelection() {
    if (!selection) return;
    selection = { anchor: clampCell(selection.anchor), focus: clampCell(selection.focus) };
  }

  /** The selection's range, top-left to bottom-right, or null. */
  function selectedRange() {
    if (!selection) return null;
    const { anchor, focus } = selection;
    return {
      top: Math.min(anchor.row, focus.row),
      bottom: Math.max(anchor.row, focus.row),
      left: Math.min(anchor.col, focus.col),
      right: Math.max(anchor.col, focus.col),
    };
  }

  /** Sets the selection and tells listeners. */
  function setSelection(anchor, focus = anchor) {
    selection = { anchor: clampCell(anchor), focus: clampCell(focus) };
    emit("selection", { ...selection, range: selectedRange() });
  }

  // ---- positions ----------------------------------------------------------------------------------------------

  /** Renumbers every row 1, 2, 3, ... (when the gaps between positions run out). */
  function rebalance() {
    const moves = order.map((hash, index) => ({ hash, from: byHash.get(hash).position, to: index + 1 }))
      .filter((move) => move.from !== move.to);
    if (moves.length) record({ op: "moveRows", moves });
  }

  /** Positions for `count` rows placed before the stored row at `storedIndex` (at the end when past the last). */
  function positionsAt(storedIndex, count) {
    const position = (index) => byHash.get(order[index])?.position;
    let before = position(storedIndex - 1);
    let after = position(storedIndex);
    if (before !== undefined && after !== undefined && (after - before) / (count + 1) < 1e-6) {
      rebalance();
      before = position(storedIndex - 1);
      after = position(storedIndex);
    }
    if (before === undefined && after === undefined) return Array.from({ length: count }, (_, index) => index + 1);
    if (after === undefined) return Array.from({ length: count }, (_, index) => before + index + 1);
    if (before === undefined) return Array.from({ length: count }, (_, index) => after - count + index);
    const step = (after - before) / (count + 1);
    return Array.from({ length: count }, (_, index) => before + step * (index + 1));
  }

  /** The stored index a view index inserts before (the first row for the names row; the end past the last row). */
  function storedIndexFor(viewIndexValue) {
    if (viewIndexValue < HEAD) return 0;
    const hash = rowsInView()[viewIndexValue - HEAD];
    return hash === undefined ? order.length : order.indexOf(hash);
  }

  /** A column added past the last: unnamed when row 1 holds the names (it's typed there), else "Column N". */
  function newColumn() {
    return { key: newColumnKey(cols.map((column) => column.key)), name: HEAD ? "" : freeName(), type: "text", public: true };
  }

  /**
   * Names a column from row 1, as typed (any text, even empty or repeated, as in a spreadsheet); a column past the
   * last is added, with unnamed ones before it.
   */
  function nameColumn(col, input) {
    const name = String(input ?? "");
    while (cols.length <= col) record({ op: "addColumn", column: newColumn(), index: cols.length });
    const column = cols[col];
    if (column.name !== name) record({ op: "updateColumn", key: column.key, changes: { name }, previous: { name: column.name } });
  }

  // ---- column checks --------------------------------------------------------------------------------------------

  /** What's wrong with a column name, or null. */
  function nameError(name, exceptKey) {
    const value = String(name ?? "");
    if (value.trim() === "") return text.nameRequired;
    if (value.length > NAME_MAX) return fill(text.nameLong, { max: NAME_MAX });
    if (cols.some((column) => column.key !== exceptKey && column.name === value)) return fill(text.nameTaken, { name: value });
    return null;
  }

  /** A column name not yet used: "Column 4", "Column 5", ... */
  function freeName() {
    let number = cols.length + 1;
    while (cols.some((column) => column.name === fill(text.newColumn, { number }))) number += 1;
    return fill(text.newColumn, { number });
  }

  /** Converts every value of a column to its new type or options: set ops for those that convert, cleared otherwise. */
  function convertColumn(before, after) {
    let cleared = 0;
    order.forEach((hash) => {
      const row = byHash.get(hash);
      const value = row.cells[before.key];
      if (isEmpty(value)) return;
      const parsed = parseValue(after, editText(before, value, context), context);
      const next = parsed.ok ? parsed.value : null;
      if (!parsed.ok) cleared += 1;
      if (next !== value) record({ op: "set", row: hash, col: before.key, value: next, previous: value });
    });
    return cleared;
  }

  // ---- the engine ------------------------------------------------------------------------------------------------

  return {
    /** The columns, in order (read only). */
    columns: () => cols,

    /** The column with the key. */
    column: columnByKey,

    /** The column's index, or -1. */
    columnIndex: (key) => cols.findIndex((column) => column.key === key),

    /** Rows in the view: row 1 (the names, when there is one) and the data rows that pass the filters. */
    rowCount: viewRowCount,

    /** True for the view row that holds the column names (row 1). */
    isNamesRow: isNames,

    /** How far the grid reaches ({rows, cols}): the data, and empty rows and columns past it up to minRows / minColumns. */
    extent,

    /** Rows in the sheet, whatever the filters hide. */
    totalRows: () => order.length,

    /** The row at a view index ({hash, position, cells}; read only). */
    rowAt,

    /** The row's index in the view, or -1 (hidden by a filter, or gone). */
    rowIndex: indexOfHash,

    /** Every row, in the sheet's own order (read only). */
    rows: () => order.map((hash) => byHash.get(hash)),

    /** A cell's stored value (in row 1, its column's name). */
    value(row, col) {
      const column = cols[col];
      if (isNames(row)) return column && column.name !== "" ? column.name : null;
      return column ? (rowAt(row)?.cells[column.key] ?? null) : null;
    },

    /** A cell as it shows. */
    text(row, col) {
      const column = cols[col];
      if (isNames(row)) return column?.name ?? "";
      return column ? formatValue(column, rowAt(row)?.cells[column.key], context) : "";
    },

    /** A cell as its editor starts with it. */
    editText(row, col) {
      const column = cols[col];
      if (isNames(row)) return column?.name ?? "";
      return column ? editText(column, rowAt(row)?.cells[column.key], context) : "";
    },

    /** What's wrong with a column name, or null (exceptKey: the column being renamed). */
    nameError,

    // ---- cells --------------------------------------------------------------------------------------------------

    /**
     * Sets a cell from typed input.
     *
     * @returns {{ok: true} | {ok: false, error: string}}
     */
    setCell(row, col, input) {
      const reach = extent();
      if (row < 0 || col < 0 || row >= reach.rows || col >= reach.cols) return { ok: false, error: "" };
      // row 1 names the column
      if (isNames(row)) {
        const name = String(input ?? "");
        if (name.length > NAME_MAX) return { ok: false, error: fill(text.nameLong, { max: NAME_MAX }) };
        if ((cols[col]?.name ?? "") === name) return { ok: true };
        command("Edit", () => nameColumn(col, name));
        return { ok: true };
      }
      const column = cols[col] ?? { type: "text" };
      const parsed = parseValue(column, input, context);
      if (!parsed.ok) return parsed;
      const target = rowAt(row);
      const previous = target && cols[col] ? (target.cells[column.key] ?? null) : null;
      if (parsed.value === previous) return { ok: true };
      // a value typed past the data first adds the rows and columns it needs, in the same undo step
      command("Edit", () => {
        while (cols.length <= col) record({ op: "addColumn", column: newColumn(), index: cols.length });
        const key = cols[col].key;
        if (target) {
          record({ op: "set", row: target.hash, col: key, value: parsed.value, previous });
          return;
        }
        const missing = row - viewRowCount() + 1;
        const positions = positionsAt(order.length, missing);
        const added = positions.map((position) => ({ hash: newRowHash(), position, cells: {} }));
        added[added.length - 1].cells[key] = parsed.value;
        record({ op: "insertRows", rows: added });
      });
      return { ok: true };
    },

    /** Empties the cells of a range (the selection by default). */
    clear(range = selectedRange()) {
      if (!range) return;
      command("Clear", () => {
        for (let row = range.top; row <= range.bottom; row += 1) {
          if (isNames(row)) {
            for (let col = range.left; col <= Math.min(range.right, cols.length - 1); col += 1) nameColumn(col, "");
            continue;
          }
          const target = rowAt(row);
          if (!target) continue;
          for (let col = range.left; col <= range.right; col += 1) {
            const column = cols[col];
            const previous = column ? target.cells[column.key] : undefined;
            if (column && !isEmpty(previous)) record({ op: "set", row: target.hash, col: column.key, value: null, previous });
          }
        }
      });
    },

    /**
     * A range (the selection by default) for the clipboard: tab-separated text and an HTML table.
     *
     * @returns {{text: string, html: string, rows: string[][]} | null}
     */
    copy(range = selectedRange()) {
      if (!range) return null;
      const grid = [];
      for (let row = range.top; row <= range.bottom; row += 1) {
        if (isNames(row)) {
          grid.push(Array.from({ length: Math.min(range.right, cols.length - 1) - range.left + 1 }, (_, offset) => cols[range.left + offset].name));
          continue;
        }
        const target = rowAt(row);
        if (!target) continue;
        const line = [];
        for (let col = range.left; col <= range.right; col += 1) {
          const column = cols[col];
          if (column) line.push(editText(column, target.cells[column.key], context));
        }
        grid.push(line);
      }
      return { text: serializeDelimited(grid, "\t"), html: htmlTable(grid), rows: grid };
    },

    /**
     * Cuts a range as a spreadsheet does: only copies it; nothing empties until the cells are pasted somewhere
     * (moveCells), and a cut that's never pasted changes nothing.
     */
    cut(range = selectedRange()) {
      return this.copy(range);
    },

    /**
     * Moves a range's cells to a new top-left, as pasting cut cells does: the destination takes them and the cells
     * they came from are emptied (those under the destination keep what's pasted), in one undo step.
     *
     * @returns {ReturnType<this["paste"]>}
     */
    moveCells(from, to) {
      const copied = this.copy(from);
      if (!copied) return { ok: false, errors: [] };
      if (from.top === to.row && from.left === to.col) return { ok: true, errors: [], addedRows: 0 };
      return command("Move", () => {
        this.clear(from);
        return this.paste(copied.text, { at: to, addColumns: true });
      });
    },

    /**
     * Pastes tab-separated text (from Excel, Google Sheets or this sheet) at the selection's top-left; one value over a
     * bigger selection fills it. Rows are added as needed. When it's wider than the sheet, nothing changes and
     * `needsColumns` says how many more are needed, unless addColumns is set (then text columns are added). Values a
     * column can't take are skipped and listed in `errors`; the pasted range is selected.
     *
     * @param {string} clipboard
     * @param {{at?: {row: number, col: number}, addColumns?: boolean}} [options]
     * @returns {{ok: boolean, errors: Array<{row: number, col: number, input: string, error: string}>, needsColumns?: number, addedRows?: number, error?: string}}
     */
    paste(clipboard, { at, addColumns = false } = {}) {
      let grid = parseDelimited(clipboard, "\t");
      if (!grid.length) return { ok: true, errors: [] };
      const range = selectedRange() || { top: 0, left: 0, bottom: 0, right: 0 };
      const start = at || { row: range.top, col: range.left };
      const single = grid.length === 1 && grid[0].length === 1;
      if (single && !at && (range.bottom > range.top || range.right > range.left)) {
        grid = Array.from({ length: range.bottom - range.top + 1 }, () => Array(range.right - range.left + 1).fill(grid[0][0]));
      }
      const width = Math.max(...grid.map((line) => line.length));
      const needsColumns = start.col + width - cols.length;
      if (needsColumns > 0 && !addColumns) return { ok: false, errors: [], needsColumns };
      if (needsColumns > 0 && cols.length + needsColumns > maxColumns) return { ok: false, errors: [], error: fill(text.tooManyColumns, { max: maxColumns }) };
      const newRows = start.row + grid.length - viewRowCount();
      if (newRows > 0 && order.length + newRows > maxRows) return { ok: false, errors: [], error: fill(text.tooManyRows, { max: maxRows }) };

      const errors = [];
      let addedRows = 0;
      const height = grid.length;
      command("Paste", () => {
        while (cols.length < start.col + width) record({ op: "addColumn", column: newColumn(), index: cols.length });
        // a line pasted into row 1 names its columns; the rest are data rows
        const dataStart = isNames(start.row) ? start.row + 1 : start.row;
        if (isNames(start.row)) grid.shift().forEach((input, offset) => nameColumn(start.col + offset, input.slice(0, NAME_MAX)));
        // the rows pasted over, then the ones added after the last
        const targets = grid.map((_, index) => rowAt(dataStart + index)?.hash ?? null);
        const missing = targets.filter((hash) => hash === null).length;
        // pasted below the last row: the empty rows between come first, so the paste lands where it was dropped
        const gap = missing ? Math.max(0, dataStart - viewRowCount()) : 0;
        const added = [];
        if (missing) {
          const positions = positionsAt(order.length, gap + missing);
          for (let index = 0; index < gap; index += 1) added.push({ hash: newRowHash(), position: positions[index], cells: {} });
          for (let index = 0; index < targets.length; index += 1) {
            if (targets[index] !== null) continue;
            const row = { hash: newRowHash(), position: positions[added.length], cells: {} };
            added.push(row);
            targets[index] = row.hash;
          }
        }
        const addedByHash = new Map(added.map((row) => [row.hash, row]));
        grid.forEach((line, rowOffset) => {
          const addedRow = addedByHash.get(targets[rowOffset]);
          line.forEach((input, colOffset) => {
            const column = cols[start.col + colOffset];
            if (!column) return;
            const parsed = parseValue(column, input, context);
            if (!parsed.ok) {
              errors.push({ row: dataStart + rowOffset, col: start.col + colOffset, input, error: parsed.error });
              return;
            }
            if (addedRow) {
              if (!isEmpty(parsed.value)) addedRow.cells[column.key] = parsed.value;
              return;
            }
            const previous = byHash.get(targets[rowOffset]).cells[column.key] ?? null;
            if (parsed.value !== previous) record({ op: "set", row: targets[rowOffset], col: column.key, value: parsed.value, previous });
          });
        });
        if (added.length) record({ op: "insertRows", rows: added });
        addedRows = added.length;
      });
      setSelection(start, { row: start.row + height - 1, col: start.col + width - 1 });
      return { ok: true, errors, addedRows };
    },

    // ---- rows ---------------------------------------------------------------------------------------------------

    /**
     * Adds empty rows before the row at a view index (after the last for an index past it); returns their hashes.
     *
     * @returns {{ok: true, hashes: string[]} | {ok: false, error: string}}
     */
    insertRows(index, count = 1) {
      if (order.length + count > maxRows) return { ok: false, error: fill(text.tooManyRows, { max: maxRows }) };
      return command("Insert rows", () => {
        const positions = positionsAt(storedIndexFor(index), count);
        const added = positions.map((position) => ({ hash: newRowHash(), position, cells: {} }));
        record({ op: "insertRows", rows: added });
        return { ok: true, hashes: added.map((row) => row.hash) };
      });
    },

    /** Deletes rows, by hash. */
    deleteRows(hashes) {
      const doomed = hashes.map((hash) => byHash.get(hash)).filter(Boolean);
      if (!doomed.length) return;
      command("Delete rows", () => record({ op: "deleteRows", rows: copy(doomed) }));
    },

    /** Deletes the rows of the selection. */
    deleteSelectedRows() {
      const range = selectedRange();
      if (!range) return;
      const hashes = [];
      for (let row = range.top; row <= range.bottom; row += 1) {
        const target = rowAt(row);
        if (target) hashes.push(target.hash);
      }
      this.deleteRows(hashes);
    },

    /** Moves rows (by hash, kept in their order) before another row, or to the end when beforeHash is null. */
    moveRows(hashes, beforeHash = null) {
      const moving = order.filter((hash) => hashes.includes(hash));
      if (!moving.length || moving.includes(beforeHash)) return;
      command("Move rows", () => {
        const rest = order.filter((hash) => !moving.includes(hash));
        const storedIndex = beforeHash === null ? rest.length : rest.indexOf(beforeHash);
        // positions are taken among the rows that stay put
        const saved = order;
        order = rest;
        const positions = positionsAt(storedIndex, moving.length);
        order = saved;
        record({ op: "moveRows", moves: moving.map((hash, index) => ({ hash, from: byHash.get(hash).position, to: positions[index] })) });
      });
    },

    /** Puts the sheet's own row order (what forms list) in a column's order, empty cells last. */
    sortSheet(key, direction = "asc") {
      const column = columnByKey(key);
      if (!column) return;
      const sign = direction === "desc" ? -1 : 1;
      const rank = new Map(order.map((hash, index) => [hash, index]));
      const sorted = order.slice().sort((a, b) => {
        const valueA = byHash.get(a).cells[key];
        const valueB = byHash.get(b).cells[key];
        const emptyA = isEmpty(valueA);
        const emptyB = isEmpty(valueB);
        const result = emptyA || emptyB ? (emptyA === emptyB ? 0 : emptyA ? 1 : -1) : sign * compareValues(column, valueA, valueB, context);
        return result || rank.get(a) - rank.get(b);
      });
      const moves = sorted.map((hash, index) => ({ hash, from: byHash.get(hash).position, to: index + 1 }))
        .filter((move) => move.from !== move.to);
      if (moves.length) command("Sort sheet", () => record({ op: "moveRows", moves }));
    },

    // ---- columns ------------------------------------------------------------------------------------------------

    /**
     * Adds a column at an index (the end by default).
     *
     * @returns {{ok: true, key: string} | {ok: false, error: string}}
     */
    addColumn({ name, type = "text", options, width } = {}, index = cols.length) {
      if (cols.length >= maxColumns) return { ok: false, error: fill(text.tooManyColumns, { max: maxColumns }) };
      const columnName = name ?? freeName();
      const error = nameError(columnName);
      if (error) return { ok: false, error };
      if (!TYPES.includes(type)) return { ok: false, error: text.badType };
      const column = { key: newColumnKey(cols.map((item) => item.key)), name: columnName, type, public: true };
      if (type === "choice") column.options = [...(options || [])];
      if (width) column.width = width;
      command("Add column", () => record({ op: "addColumn", column, index: Math.max(0, Math.min(index, cols.length)) }));
      return { ok: true, key: column.key };
    },

    /**
     * Changes a column's name, type, options, width or whether the public link shows it. A new type or new options
     * convert its values; those that can't be are emptied (`cleared` counts them; typeChangeReport lists them first).
     *
     * @returns {{ok: true, cleared: number} | {ok: false, error: string}}
     */
    updateColumn(key, changes) {
      const column = columnByKey(key);
      if (!column) return { ok: false, error: "" };
      const allowed = Object.fromEntries(Object.entries(changes).filter(([field]) => ["name", "type", "options", "width", "public"].includes(field)));
      if ("name" in allowed) {
        // with row 1 holding the names, a name is any text typed there (as in a spreadsheet); otherwise it's checked
        const error = HEAD
          ? (String(allowed.name ?? "").length > NAME_MAX ? fill(text.nameLong, { max: NAME_MAX }) : null)
          : nameError(allowed.name, key);
        if (error) return { ok: false, error };
      }
      if ("type" in allowed && !TYPES.includes(allowed.type)) return { ok: false, error: text.badType };
      const after = { ...column, ...copy(allowed) };
      if (after.type !== "choice") delete after.options;
      else after.options = [...(after.options || [])];
      const fields = new Set([...Object.keys(allowed), "options"]);
      const next = {};
      const previous = {};
      fields.forEach((field) => {
        if (JSON.stringify(after[field]) === JSON.stringify(column[field])) return;
        next[field] = after[field] ?? null;
        previous[field] = column[field] ?? null;
      });
      if (!Object.keys(next).length) return { ok: true, cleared: 0 };
      const converts = after.type !== column.type || JSON.stringify(after.options) !== JSON.stringify(column.options);
      let cleared = 0;
      command("Change column", () => {
        if (converts) cleared = convertColumn(column, after);
        record({ op: "updateColumn", key, changes: next, previous });
      });
      return { ok: true, cleared };
    },

    /**
     * What changing a column's type (and options) would do: how many values convert, and which don't.
     *
     * @returns {{converted: number, invalid: Array<{hash: string, value: *}>}}
     */
    typeChangeReport(key, type, options) {
      const column = columnByKey(key);
      if (!column) return { converted: 0, invalid: [] };
      const after = { ...column, type, options: type === "choice" ? options || column.options || [] : undefined };
      const report = { converted: 0, invalid: [] };
      order.forEach((hash) => {
        const value = byHash.get(hash).cells[key];
        if (isEmpty(value)) return;
        const parsed = parseValue(after, editText(column, value, context), context);
        if (parsed.ok) report.converted += 1;
        else report.invalid.push({ hash, value });
      });
      return report;
    },

    /** Deletes a column and its values. */
    deleteColumn(key) {
      const index = cols.findIndex((column) => column.key === key);
      if (index < 0) return;
      const cells = {};
      byHash.forEach((row) => {
        if (!isEmpty(row.cells[key])) cells[row.hash] = row.cells[key];
      });
      command("Delete column", () => record({ op: "deleteColumn", column: copy(cols[index]), index, cells }));
    },

    /** Moves a column to an index. */
    moveColumn(key, to) {
      const from = cols.findIndex((column) => column.key === key);
      const target = Math.max(0, Math.min(to, cols.length - 1));
      if (from < 0 || from === target) return;
      command("Move column", () => record({ op: "moveColumn", key, from, to: target }));
    },

    // ---- undo, redo, others' changes ----------------------------------------------------------------------------

    /** True when there's a step to undo. */
    canUndo: () => undoStack.length > 0,

    /** True when there's a step to redo. */
    canRedo: () => redoStack.length > 0,

    /** Undoes the last step; its inverse ops are a change like any other (source "undo"). */
    undo() {
      const step = undoStack.pop();
      if (!step) return false;
      const ops = step.ops.slice().reverse().map(inverse).filter(apply);
      redoStack.push(step);
      clampSelection();
      if (ops.length) emit("change", { ops, source: "undo", label: step.label });
      return true;
    },

    /** Redoes the last undone step. */
    redo() {
      const step = redoStack.pop();
      if (!step) return false;
      const ops = step.ops.map(copy).filter(apply);
      undoStack.push(step);
      clampSelection();
      if (ops.length) emit("change", { ops, source: "redo", label: step.label });
      return true;
    },

    /** Applies other editors' changes (or the server's corrections); they don't join this viewer's undo steps. */
    applyRemote(ops) {
      const applied = ops.map(copy).filter(apply);
      clampSelection();
      if (applied.length) emit("change", { ops: applied, source: "remote" });
      return applied;
    },

    /** The inverse of an op (for a page that has to take one back). */
    inverse,

    // ---- this viewer's sorting and filtering ----------------------------------------------------------------------

    /** The view's sort ({key, direction}) or null. */
    sort: () => sort,

    /** Sorts the view by a column ("asc" / "desc"), or back to the sheet's order with null; nothing is saved. */
    setSort(key, direction = "asc") {
      sort = key && columnByKey(key) ? { key, direction: direction === "desc" ? "desc" : "asc" } : null;
      view = null;
      clampSelection();
      emit("view", { sort, filters: this.filters() });
    },

    /** The view's filters, by column key. */
    filters: () => Object.fromEntries([...filters].map(([key, filter]) => [key, copy(filter)])),

    /**
     * Filters the view by a column: {text} (cells containing it) or {values} (cells whose edit text is one of them,
     * "" for empty); null takes the filter off. Nothing is saved.
     */
    setFilter(key, filter) {
      if (!filter || (!filter.text && !filter.values)) filters.delete(key);
      else if (columnByKey(key)) filters.set(key, copy(filter));
      view = null;
      clampSelection();
      emit("view", { sort, filters: this.filters() });
    },

    /** Takes every filter off. */
    clearFilters() {
      filters.clear();
      view = null;
      emit("view", { sort, filters: this.filters() });
    },

    /** A column's distinct edit texts (for a filter's list), in sort order, "" for empty cells. */
    distinct(key) {
      const column = columnByKey(key);
      if (!column) return [];
      const values = new Map();
      order.forEach((hash) => {
        const value = byHash.get(hash).cells[key];
        const shown = editText(column, value, context);
        if (!values.has(shown)) values.set(shown, value);
      });
      return [...values.entries()].sort((a, b) => compareValues(column, a[1], b[1], context)).map(([shown]) => shown);
    },

    // ---- selection ----------------------------------------------------------------------------------------------

    /** The selection ({anchor, focus, range}) or null; the anchor is the active cell. */
    selection: () => (selection ? { ...selection, range: selectedRange() } : null),

    /** Selects a cell, or with extend stretches the selection to it. */
    select(row, col, { extend = false } = {}) {
      if (extend && selection) setSelection(selection.anchor, { row, col });
      else setSelection({ row, col });
    },

    /** Selects a range. */
    selectRange(anchor, focus) {
      setSelection(anchor, focus);
    },

    /** Selects every cell. */
    selectAll() {
      setSelection({ row: 0, col: 0 }, { row: viewRowCount() - 1, col: cols.length - 1 });
    },

    /** Selects whole rows (from the anchor's row to this one with extend). */
    selectRow(row, { extend = false } = {}) {
      const from = extend && selection ? selection.anchor.row : row;
      setSelection({ row: from, col: 0 }, { row, col: cols.length - 1 });
    },

    /** Selects whole columns (from the anchor's column to this one with extend). */
    selectColumn(col, { extend = false } = {}) {
      const from = extend && selection ? selection.anchor.col : col;
      setSelection({ row: 0, col: from }, { row: viewRowCount() - 1, col });
    },

    /**
     * Moves the active cell by rows and columns (extend stretches the selection instead; edge goes as far as the
     * sheet goes that way). Returns the cell now in view.
     */
    move(rowStep, colStep, { extend = false, edge = false } = {}) {
      const base = selection ? (extend ? selection.focus : selection.anchor) : { row: 0, col: 0 };
      const lastRow = viewRowCount() - 1;
      const lastCol = cols.length - 1;
      const target = {
        row: edge && rowStep ? (rowStep > 0 ? lastRow : 0) : base.row + rowStep,
        col: edge && colStep ? (colStep > 0 ? lastCol : 0) : base.col + colStep,
      };
      if (extend && selection) setSelection(selection.anchor, target);
      else setSelection(target);
      return extend ? selection.focus : selection.anchor;
    },

    /** Clears the selection. */
    deselect() {
      selection = null;
      emit("selection", null);
    },

    // ---- events -------------------------------------------------------------------------------------------------

    /** Listens for "change" (data), "view" (sort and filters) or "selection"; returns a function that stops it. */
    on(event, listener) {
      if (!listeners[event]) return () => {};
      listeners[event].add(listener);
      return () => listeners[event].delete(listener);
    },
  };
}
