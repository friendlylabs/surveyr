/**
 * Files in and out of a workbook, in the browser. A CSV (its delimiter guessed) or an .xlsx (xlsx.js) becomes sheets
 * as the workbook takes them (workbook.importSheets): row 1 names the columns; in an Excel file a column of nothing but
 * numbers comes in as a number column and one of nothing but dates as a date column, everything else (and all of a
 * CSV, where "007" must stay "007") as text. A sheet goes out as a CSV (with a BOM, so Excel reads it as UTF-8) or as
 * an .xlsx with every sheet.
 *
 *   const sheets = await readFile(file);         // [{ name, columns, rows: [{ cells }] }]
 *   book.importSheets(sheets, "append");
 *   const blob = await exportFile(book, "xlsx");  // or exportFile(book, "csv", hash)
 */
import { detectDelimiter, parseDelimited, serializeDelimited } from "./delimited.js";
import { newColumnKey } from "./keys.js";
import { TEXT_MAX } from "./types.js";
import { readXlsx, writeXlsx } from "./xlsx.js";

/** Limits a file must keep to (a sheet's own). */
export const FILE_LIMITS = { rows: 200000, columns: 100, text: TEXT_MAX, name: 100 };

/** Messages, in English unless the page passes its own. */
export const FILE_MESSAGES = {
  unreadable: "The file couldn't be read. Save it as CSV or Excel (.xlsx) and try again.",
  empty: "The file has no data.",
  tooManyRows: "A sheet has at most :max rows.",
  tooManyColumns: "A sheet has at most :max columns.",
  tooLong: "A cell holds at most :max characters.",
};

/** Replaces :name placeholders. */
function fill(text, values) {
  return Object.entries(values).reduce((out, [key, value]) => out.replaceAll(`:${key}`, value), text);
}

/** True for an empty cell. */
function blank(value) {
  return value === undefined || value === null || (typeof value === "string" && value.trim() === "");
}

/** A value as cell text (numbers plain, dates YYYY-MM-DD, booleans TRUE / FALSE as Excel shows them). */
function asText(value) {
  if (value instanceof Date) return value.toISOString().slice(0, 10);
  if (typeof value === "boolean") return value ? "TRUE" : "FALSE";
  return String(value);
}

/**
 * Sheets as a workbook takes them, from a file's raw rows.
 *
 * @param {Array<{name: string, rows: Array<Array<*>>}>} raw
 * @param {boolean} typed  true for an Excel file (number and date columns are kept as such)
 * @param {object} messages
 * @returns {Array<{name: string, columns: object[], rows: Array<{cells: object}>}>}
 */
export function toSheets(raw, typed, messages = {}) {
  const text = { ...FILE_MESSAGES, ...messages };
  const sheets = raw.map(({ name, rows }) => {
    const [header = [], ...lines] = rows;
    if (lines.length > FILE_LIMITS.rows) throw new Error(fill(text.tooManyRows, { max: FILE_LIMITS.rows.toLocaleString() }));
    let width = Math.max(header.length, ...lines.map((line) => line.length), 0);
    // columns past the last with a name or a value aren't columns
    while (width > 0 && blank(header[width - 1]) && lines.every((line) => blank(line[width - 1]))) width -= 1;
    if (width > FILE_LIMITS.columns) throw new Error(fill(text.tooManyColumns, { max: FILE_LIMITS.columns }));

    const keys = [];
    const columns = Array.from({ length: width }, (_, index) => {
      const values = lines.map((line) => line[index]).filter((value) => !blank(value));
      let type = "text";
      if (typed && values.length && values.every((value) => typeof value === "number" && Number.isFinite(value))) type = "number";
      else if (typed && values.length && values.every((value) => value instanceof Date)) type = "date";
      const key = newColumnKey(keys);
      keys.push(key);
      return { key, name: blank(header[index]) ? "" : asText(header[index]).slice(0, FILE_LIMITS.name), type, public: true };
    });

    const out = [];
    lines.forEach((line) => {
      const cells = {};
      columns.forEach((column, index) => {
        const value = line[index];
        if (blank(value)) return;
        const stored = column.type === "number" ? value : column.type === "date" ? value.toISOString().slice(0, 10) : asText(value);
        if (typeof stored === "string" && stored.length > FILE_LIMITS.text) throw new Error(fill(text.tooLong, { max: FILE_LIMITS.text }));
        cells[column.key] = stored;
      });
      if (Object.keys(cells).length) out.push({ cells });
    });
    return { name: String(name || "").trim(), columns, rows: out };
  }).filter((sheet) => sheet.columns.length || sheet.rows.length);
  if (!sheets.length) throw new Error(text.empty);
  return sheets;
}

/**
 * A file's sheets: an .xlsx's visible worksheets, or a CSV as one sheet named after the file.
 *
 * @param {File} file
 * @param {object} [messages]
 * @throws {Error} with a message to show when it can't be read or passes a limit
 */
export async function readFile(file, messages = {}) {
  const text = { ...FILE_MESSAGES, ...messages };
  const xlsx = /\.xlsx$/i.test(file.name);
  let raw;
  try {
    if (xlsx) {
      raw = await readXlsx(await file.arrayBuffer());
    } else {
      const content = await file.text();
      raw = [{ name: file.name.replace(/\.[^.]+$/, ""), rows: parseDelimited(content, detectDelimiter(content)) }];
    }
  } catch {
    throw new Error(text.unreadable);
  }
  return toSheets(raw, xlsx, messages);
}

/** A sheet's rows for a file: row 1 its column names, then each row's values (numbers as numbers, dates as dates). */
function fileRows(sheet) {
  const columns = sheet.engine.columns();
  const rows = [columns.map((column) => column.name ?? "")];
  sheet.engine.rows().forEach((row) => {
    rows.push(columns.map((column) => {
      const value = row.cells[column.key];
      if (value === undefined || value === null) return null;
      if (column.type === "date" && typeof value === "string") return { date: value };
      return value;
    }));
  });
  return rows;
}

/**
 * A file of the workbook: "csv" (the given sheet, else the open one) or "xlsx" (the given sheet, else every sheet).
 *
 * @returns {Promise<Blob>}
 */
export async function exportFile(book, format, hash = null) {
  const chosen = hash ? [book.sheet(hash)] : format === "csv" ? [book.active()] : book.sheets();
  if (format === "csv") {
    const rows = fileRows(chosen[0]).map((row) => row.map((value) => (value && value.date ? value.date : value)));
    return new Blob([`﻿${serializeDelimited(rows, ",")}`], { type: "text/csv;charset=utf-8" });
  }
  return writeXlsx(chosen.map((sheet) => ({ name: sheet.name, rows: fileRows(sheet) })));
}
