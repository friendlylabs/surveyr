/**
 * The workbook: a zone's sheets, each its own engine (engine.js), held together in the browser as a spreadsheet file
 * is. Everything happens here: switching sheets, adding, renaming and deleting them, freezing a first column, putting
 * a file's sheets in (import.js); the page only saves the changes and takes in others'.
 *
 * Its changes are the engines' ops, each tagged with the sheet's hash ({..., sheet}), and its own sheet ops:
 *   { op: "addSheet", sheet, name, position, columns, frozenColumns }
 *   { op: "renameSheet", sheet, name, previous }
 *   { op: "deleteSheet", sheet }
 *   { op: "freezeSheet", sheet, value, previous }
 *   { op: "resetSheet", sheet, columns }        (all rows go, the columns become these: an import over a sheet)
 * Sheet ops aren't undone (as in a spreadsheet, a deleted sheet doesn't come back with Ctrl+Z); cell edits undo per
 * sheet. Events: "change" ({ops, source}), "sheets" (the list changed), "active" (another sheet is open).
 *
 *   const book = createWorkbook({ sheets, active, locale });
 *   book.on("change", ({ ops }) => queueForSaving(ops));
 *   book.addSheet();
 */
import { createSheetEngine } from "./engine.js";
import { newRowHash } from "./keys.js";

/** Most sheets a workbook has (the server's limit too). */
export const MAX_SHEETS = 20;

/** Longest sheet name. */
export const SHEET_NAME_MAX = 100;

/** Rows per insertRows op when a file comes in, so no single change is huge. */
const IMPORT_CHUNK = 2000;

/** Messages, in English unless the page passes its own. */
export const WORKBOOK_MESSAGES = {
  sheetName: "Sheet:number",
  sheetNameRequired: "Give the sheet a name.",
  sheetNameTaken: "Another sheet is already called \":name\".",
  sheetNameLong: "A sheet's name is at most :max characters.",
  tooManySheets: "A zone has at most :max sheets.",
  lastSheet: "A zone keeps at least one sheet.",
};

/** Replaces :name placeholders. */
function fill(text, values) {
  return Object.entries(values).reduce((out, [key, value]) => out.replaceAll(`:${key}`, value), text);
}

/**
 * A workbook.
 *
 * @param {{
 *   sheets: Array<{hash: string, name: string, position?: number, columns: object[], rows: object[], frozenColumns?: number}>,
 *   active?: string, messages?: object, locale?: string
 * }} options  the rest goes to every sheet's engine
 */
export function createWorkbook({ sheets = [], active, messages = {}, ...engineOptions } = {}) {
  const text = { ...WORKBOOK_MESSAGES, ...messages };
  const list = [];
  let current = null;
  const listeners = { change: new Set(), sheets: new Set(), active: new Set() };

  function emit(event, payload) {
    listeners[event].forEach((listener) => listener(payload));
  }

  /** A sheet entry with its engine, whose changes come out tagged with the sheet. */
  function make({ hash, name, position = 0, columns = [], rows = [], frozenColumns = 0 }) {
    const engine = createSheetEngine({ ...engineOptions, messages, columns, rows });
    const entry = { hash, name, position, frozenColumns, engine };
    engine.on("change", ({ ops, source, label }) => {
      if (source === "remote") return;
      emit("change", { ops: ops.map((op) => ({ ...op, sheet: entry.hash })), source, label });
    });
    return entry;
  }

  sheets.slice().sort((a, b) => (a.position ?? 0) - (b.position ?? 0)).forEach((sheet) => list.push(make(sheet)));
  current = list.find((sheet) => sheet.hash === active) ?? list[0] ?? null;

  /** The entry with the hash. */
  function find(hash) {
    return list.find((sheet) => sheet.hash === hash);
  }

  /** What's wrong with a sheet name, or null (except: the sheet being renamed). */
  function nameError(name, except) {
    const value = String(name ?? "").trim();
    if (!value) return text.sheetNameRequired;
    if (value.length > SHEET_NAME_MAX) return fill(text.sheetNameLong, { max: SHEET_NAME_MAX });
    if (list.some((sheet) => sheet.hash !== except && sheet.name === value)) return fill(text.sheetNameTaken, { name: value });
    return null;
  }

  /** A name not yet taken: "Sheet2", "Sheet3", ... or "Schools (2)" for a taken one. */
  function freeName(wanted) {
    if (wanted && !list.some((sheet) => sheet.name === wanted)) return wanted;
    if (wanted) {
      for (let number = 2; ; number += 1) {
        const candidate = `${wanted.slice(0, SHEET_NAME_MAX - 6)} (${number})`;
        if (!list.some((sheet) => sheet.name === candidate)) return candidate;
      }
    }
    for (let number = list.length + 1; ; number += 1) {
      const candidate = fill(text.sheetName, { number });
      if (!list.some((sheet) => sheet.name === candidate)) return candidate;
    }
  }

  /** Applies a sheet op to the list; false when what it names is gone. */
  function applySheetOp(op) {
    switch (op.op) {
      case "addSheet": {
        if (find(op.sheet)) return false;
        list.push(make({ hash: op.sheet, name: op.name, position: op.position, columns: op.columns, frozenColumns: op.frozenColumns }));
        list.sort((a, b) => a.position - b.position);
        return true;
      }
      case "renameSheet": {
        const sheet = find(op.sheet);
        if (!sheet) return false;
        sheet.name = op.name;
        return true;
      }
      case "deleteSheet": {
        const index = list.findIndex((sheet) => sheet.hash === op.sheet);
        if (index < 0) return false;
        list.splice(index, 1);
        if (current?.hash === op.sheet) {
          current = list[Math.min(index, list.length - 1)] ?? null;
          emit("active", current);
        }
        return true;
      }
      case "freezeSheet": {
        const sheet = find(op.sheet);
        if (!sheet) return false;
        sheet.frozenColumns = op.value;
        return true;
      }
      case "resetSheet": {
        const index = list.findIndex((sheet) => sheet.hash === op.sheet);
        if (index < 0) return false;
        const old = list[index];
        list[index] = make({ hash: old.hash, name: old.name, position: old.position, columns: op.columns, frozenColumns: 0 });
        if (current?.hash === op.sheet) {
          current = list[index];
          emit("active", current);
        }
        return true;
      }
      default:
        return false;
    }
  }

  /** Records sheet ops made here: applied, then sent out as a change. */
  function record(ops) {
    const applied = ops.filter(applySheetOp);
    if (!applied.length) return;
    emit("sheets", list);
    emit("change", { ops: applied, source: "local" });
  }

  /** True for the workbook's own ops (the rest belong to a sheet's engine). */
  const isSheetOp = (op) => ["addSheet", "renameSheet", "deleteSheet", "freezeSheet", "resetSheet"].includes(op.op);

  return {
    /** The sheets, in tab order ({hash, name, position, frozenColumns, engine}; read only). */
    sheets: () => list,

    /** The open sheet. */
    active: () => current,

    /** A sheet by hash. */
    sheet: find,

    /** What's wrong with a sheet name, or null. */
    nameError,

    /** Opens another sheet. */
    activate(hash) {
      const sheet = find(hash);
      if (!sheet || sheet === current) return;
      current = sheet;
      emit("active", current);
    },

    /**
     * Adds an empty sheet after the last (named the next free "SheetN" unless a name is given) and opens it.
     *
     * @returns {{ok: true, hash: string} | {ok: false, error: string}}
     */
    addSheet(name) {
      if (list.length >= MAX_SHEETS) return { ok: false, error: fill(text.tooManySheets, { max: MAX_SHEETS }) };
      const hash = newRowHash();
      const position = list.reduce((max, sheet) => Math.max(max, sheet.position), -1) + 1;
      record([{ op: "addSheet", sheet: hash, name: freeName(name ? String(name).trim().slice(0, SHEET_NAME_MAX) : null), position, columns: [], frozenColumns: 0 }]);
      this.activate(hash);
      return { ok: true, hash };
    },

    /**
     * Renames a sheet (names are unique: forms read a sheet by its name).
     *
     * @returns {{ok: true} | {ok: false, error: string}}
     */
    renameSheet(hash, name) {
      const sheet = find(hash);
      const value = String(name ?? "").trim();
      if (!sheet) return { ok: false, error: "" };
      if (value === sheet.name) return { ok: true };
      const error = nameError(value, hash);
      if (error) return { ok: false, error };
      record([{ op: "renameSheet", sheet: hash, name: value, previous: sheet.name }]);
      return { ok: true };
    },

    /**
     * Deletes a sheet and its rows (a workbook keeps at least one).
     *
     * @returns {{ok: true} | {ok: false, error: string}}
     */
    deleteSheet(hash) {
      if (!find(hash)) return { ok: false, error: "" };
      if (list.length <= 1) return { ok: false, error: text.lastSheet };
      record([{ op: "deleteSheet", sheet: hash }]);
      return { ok: true };
    },

    /** Freezes a sheet's first column (1) or not (0). */
    setFrozen(hash, value) {
      const sheet = find(hash);
      const next = value ? 1 : 0;
      if (sheet && sheet.frozenColumns !== next) record([{ op: "freezeSheet", sheet: hash, value: next, previous: sheet.frozenColumns }]);
    },

    /**
     * Puts a file's sheets in (see import.js for reading one): "replace" swaps every sheet for them, "sheet" puts the
     * first over the open sheet (which keeps its name), "append" adds them after the others. Rows go in chunks.
     *
     * @param {Array<{name: string, columns: object[], rows: Array<{cells: object}>}>} incoming
     * @returns {{ok: true, hash: string} | {ok: false, error: string}}
     */
    importSheets(incoming, mode) {
      if (!incoming.length) return { ok: false, error: "" };
      const kept = mode === "replace" ? 0 : list.length;
      if (mode !== "sheet" && kept + incoming.length > MAX_SHEETS) return { ok: false, error: fill(text.tooManySheets, { max: MAX_SHEETS }) };

      const ops = [];
      const rowOps = (hash, rows) => {
        for (let start = 0; start < rows.length; start += IMPORT_CHUNK) {
          ops.push({ op: "insertRows", sheet: hash, rows: rows.slice(start, start + IMPORT_CHUNK).map((row, offset) => ({ hash: newRowHash(), position: start + offset + 1, cells: row.cells })) });
        }
      };
      let open = null;
      if (mode === "sheet" && current) {
        const [first] = incoming;
        ops.push({ op: "resetSheet", sheet: current.hash, columns: first.columns });
        rowOps(current.hash, first.rows);
        open = current.hash;
      } else {
        const doomed = mode === "replace" ? list.map((sheet) => sheet.hash) : [];
        const taken = mode === "replace" ? [] : list.map((sheet) => sheet.name);
        let position = mode === "replace" ? 0 : list.reduce((max, sheet) => Math.max(max, sheet.position), -1) + 1;
        incoming.forEach((sheet) => {
          const hash = newRowHash();
          let name = String(sheet.name || "").trim().slice(0, SHEET_NAME_MAX) || fill(text.sheetName, { number: position + 1 });
          for (let number = 2; taken.includes(name); number += 1) name = `${String(sheet.name).slice(0, SHEET_NAME_MAX - 6)} (${number})`;
          taken.push(name);
          ops.push({ op: "addSheet", sheet: hash, name, position: position++, columns: sheet.columns, frozenColumns: 0 });
          rowOps(hash, sheet.rows);
          open ??= hash;
        });
        // the old sheets go once the new ones are in, so the workbook is never empty
        doomed.forEach((hash) => ops.push({ op: "deleteSheet", sheet: hash }));
      }

      // sheet ops apply to the list; row ops to the (new) sheets' engines, as others' changes do (they don't undo)
      ops.forEach((op) => (isSheetOp(op) ? applySheetOp(op) : find(op.sheet)?.engine.applyRemote([op])));
      emit("sheets", list);
      emit("change", { ops, source: "local" });
      this.activate(open);
      return { ok: true, hash: open };
    },

    /** Applies other editors' changes (or the server's corrections), sheet ops and cell ops alike. */
    applyRemote(ops) {
      let sheetsChanged = false;
      let run = [];
      const flush = () => {
        if (run.length) find(run[0].sheet)?.engine.applyRemote(run);
        run = [];
      };
      ops.forEach((op) => {
        if (isSheetOp(op)) {
          flush();
          sheetsChanged = applySheetOp(op) || sheetsChanged;
          return;
        }
        if (run.length && run[0].sheet !== op.sheet) flush();
        run.push(op);
      });
      flush();
      if (sheetsChanged) emit("sheets", list);
    },

    /** Listens for "change", "sheets" or "active"; returns a function that stops it. */
    on(event, listener) {
      if (!listeners[event]) return () => {};
      listeners[event].add(listener);
      return () => listeners[event].delete(listener);
    },
  };
}
