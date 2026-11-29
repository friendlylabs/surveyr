/**
 * Surveyr Sheets
 *
 * The spreadsheet library behind zones, all of it in the browser:
 *   - engine.js:   one sheet's typed columns and rows, its changes as ops with their inverses (undo, redo, saving,
 *                  others' changes), this viewer's sorting and filtering, the selection, copy and paste
 *   - workbook.js: a zone's sheets together, adding, renaming, deleting and freezing them, putting files in
 *   - grid.js:     draws a sheet's engine and turns pointer, keyboard and clipboard input into its commands
 *   - tabs.js:     the sheet tabs along the bottom
 *   - import.js / xlsx.js / delimited.js: CSV and Excel files in and out, with no library
 *   - types.js:    parsing, showing and sorting values by column type
 *
 *   const book = createWorkbook({ sheets, active, locale });
 *   const grid = createSheetGrid(element, book.active().engine, { readOnly, strings });
 *   book.on("change", ({ ops }) => queueForSaving(ops));
 */
import { createSheetEngine } from "./engine.js";
import { createSheetGrid } from "./grid.js";

export { createSheetEngine, ENGINE_MESSAGES, NAME_MAX } from "./engine.js";
export { createSheetGrid, GRID_STRINGS } from "./grid.js";
export { createWorkbook, MAX_SHEETS, SHEET_NAME_MAX, WORKBOOK_MESSAGES } from "./workbook.js";
export { createSheetTabs, TABS_STRINGS } from "./tabs.js";
export { exportFile, FILE_LIMITS, FILE_MESSAGES, readFile, toSheets } from "./import.js";
export { readXlsx, unzip, writeXlsx, zip } from "./xlsx.js";
export { compareValues, editText, formatValue, MESSAGES, parseDate, parseNumber, parseValue, TEXT_MAX, TYPES } from "./types.js";
export { detectDelimiter, htmlTable, parseDelimited, serializeDelimited } from "./delimited.js";
export { newColumnKey, newRowHash } from "./keys.js";

/**
 * One sheet's engine and the grid drawing it, in one call (a sheet on its own, as the components page shows one).
 *
 * @param {HTMLElement} element
 * @param {object} options  the engine's options (columns, rows, locale, messages, limits) and the grid's
 */
export function createSheet(element, options = {}) {
  const locale = options.locale ?? document.documentElement.lang;
  const engine = createSheetEngine({ ...options, locale, messages: options.messages });
  const grid = createSheetGrid(element, engine, { ...options, locale });
  return { engine, grid };
}
