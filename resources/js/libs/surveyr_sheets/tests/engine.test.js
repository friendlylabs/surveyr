/**
 * The sheet engine, on Node's built-in runner (no dependencies): npm test in resources/js/libs/surveyr_sheets, or
 * node --test "resources/js/libs/surveyr_sheets/tests/*.test.js" from the app.
 */
import { test } from "node:test";
import assert from "node:assert/strict";
import { createSheetEngine } from "../src/index.js";

/** A sheet of schools: name, region, pupils (a number), level (a choice); data rows only (no names row) unless asked. */
function schools(options = {}) {
  return createSheetEngine({
    locale: "en",
    headerRow: false,
    columns: [
      { key: "name", name: "Name", type: "text", public: true },
      { key: "region", name: "Region", type: "text", public: true },
      { key: "pupils", name: "Pupils", type: "number", public: true },
      { key: "level", name: "Level", type: "choice", options: ["Primary", "Secondary"], public: true },
    ],
    rows: [
      { hash: "a".repeat(20), position: 1, cells: { name: "Moi", region: "Nairobi", pupils: 900, level: "Primary" } },
      { hash: "b".repeat(20), position: 2, cells: { name: "Bwiru", region: "Mwanza", pupils: 120 } },
      { hash: "c".repeat(20), position: 3, cells: { name: "Azania", region: "Dar es Salaam", pupils: 1500, level: "Secondary" } },
    ],
    ...options,
  });
}

/** Every change event the engine sends. */
function changes(sheet) {
  const seen = [];
  sheet.on("change", (event) => seen.push(event));
  return seen;
}

/** The sheet's names column, in view order. */
function names(sheet) {
  return Array.from({ length: sheet.rowCount() }, (_, row) => sheet.value(row, 0));
}

test("a cell edit is parsed by type, sent as one op, and undone and redone", () => {
  const sheet = schools();
  const seen = changes(sheet);

  assert.deepEqual(sheet.setCell(1, 2, "1,250"), { ok: true });
  assert.equal(sheet.value(1, 2), 1250);
  assert.deepEqual(seen[0], { source: "local", label: "Edit", ops: [{ op: "set", row: "b".repeat(20), col: "pupils", value: 1250, previous: 120 }] });

  assert.equal(sheet.setCell(1, 2, "lots").ok, false);
  assert.equal(sheet.setCell(1, 3, "University").ok, false);
  assert.equal(seen.length, 1);

  sheet.undo();
  assert.equal(sheet.value(1, 2), 120);
  assert.deepEqual(seen[1].ops, [{ op: "set", row: "b".repeat(20), col: "pupils", value: 120, previous: 1250 }]);
  assert.equal(seen[1].source, "undo");
  sheet.redo();
  assert.equal(sheet.value(1, 2), 1250);
  assert.equal(seen[2].source, "redo");
});

test("an edit that changes nothing sends nothing", () => {
  const sheet = schools();
  const seen = changes(sheet);
  sheet.setCell(0, 0, "Moi");
  assert.equal(seen.length, 0);
  assert.equal(sheet.canUndo(), false);
});

test("copy gives tab-separated text and an HTML table of the selection", () => {
  const sheet = schools();
  sheet.selectRange({ row: 0, col: 0 }, { row: 1, col: 2 });
  const copied = sheet.copy();
  assert.equal(copied.text, "Moi\tNairobi\t900\r\nBwiru\tMwanza\t120");
  assert.match(copied.html, /<td>Bwiru<\/td>/);
});

test("paste fills from the active cell, adds rows, skips what a column can't take, and is one undo step", () => {
  const sheet = schools();
  const seen = changes(sheet);
  sheet.select(2, 1);

  const result = sheet.paste("Ilala\t1600\r\nKinondoni\tmany\r\nTemeke\t300\r\n");

  assert.equal(result.ok, true);
  assert.equal(result.addedRows, 2);
  assert.deepEqual(result.errors.map((error) => [error.row, error.col, error.input]), [[3, 2, "many"]]);
  assert.equal(sheet.rowCount(), 5);
  assert.deepEqual(names(sheet), ["Moi", "Bwiru", "Azania", null, null]);
  assert.equal(sheet.value(2, 1), "Ilala");
  assert.equal(sheet.value(3, 1), "Kinondoni");
  assert.equal(sheet.value(3, 2), null);
  assert.equal(sheet.value(4, 2), 300);
  assert.deepEqual(sheet.selection().range, { top: 2, bottom: 4, left: 1, right: 2 });
  assert.equal(seen.length, 1);
  // new rows are named by the editor, in the app's hash format, after the last row
  const inserted = seen[0].ops.find((op) => op.op === "insertRows").rows;
  assert.ok(inserted.every((row) => /^[a-f0-9]{20}$/.test(row.hash) && row.position > 3));

  sheet.undo();
  assert.equal(sheet.rowCount(), 3);
  assert.equal(sheet.value(2, 1), "Dar es Salaam");
});

test("one value pasted over a bigger selection fills it", () => {
  const sheet = schools();
  sheet.selectRange({ row: 0, col: 1 }, { row: 2, col: 1 });
  sheet.paste("Coast");
  assert.deepEqual([0, 1, 2].map((row) => sheet.value(row, 1)), ["Coast", "Coast", "Coast"]);
});

test("a paste wider than the sheet asks before adding columns", () => {
  const sheet = schools();
  sheet.select(0, 3);

  assert.deepEqual(sheet.paste("Primary\tA\tB"), { ok: false, errors: [], needsColumns: 2 });
  assert.equal(sheet.columns().length, 4);

  sheet.paste("Primary\tA\tB", { addColumns: true });
  assert.deepEqual(sheet.columns().map((column) => column.name), ["Name", "Region", "Pupils", "Level", "Column 5", "Column 6"]);
  assert.equal(sheet.value(0, 5), "B");
});

test("rows and columns stay within the sheet's limits", () => {
  const sheet = schools({ maxRows: 4, maxColumns: 4 });
  assert.equal(sheet.insertRows(0, 2).ok, false);
  assert.equal(sheet.addColumn({ name: "Extra" }).ok, false);
  sheet.select(2, 0);
  assert.equal(sheet.paste("x\ny\nz").ok, false);
});

test("rows insert between others without renumbering, and delete and come back with undo", () => {
  const sheet = schools();
  const { hashes } = sheet.insertRows(1, 2);

  assert.deepEqual(names(sheet), ["Moi", null, null, "Bwiru", "Azania"]);
  const positions = sheet.rows().map((row) => row.position);
  assert.deepEqual(positions.slice(0, 1).concat(positions.slice(3)), [1, 2, 3]);
  assert.ok(positions[1] > 1 && positions[2] < 2);

  sheet.deleteRows([hashes[0], "a".repeat(20)]);
  assert.deepEqual(names(sheet), [null, "Bwiru", "Azania"]);
  sheet.undo();
  assert.deepEqual(names(sheet), ["Moi", null, null, "Bwiru", "Azania"]);
});

test("positions are renumbered when the gaps run out", () => {
  const sheet = createSheetEngine({
    headerRow: false,
    columns: [{ key: "k", name: "K", type: "text" }],
    rows: [{ hash: "a".repeat(20), position: 1, cells: { k: "first" } }, { hash: "b".repeat(20), position: 1 + 1e-9, cells: { k: "second" } }],
  });
  const seen = changes(sheet);
  sheet.insertRows(1);
  assert.deepEqual(names(sheet), ["first", null, "second"]);
  assert.equal(seen[0].ops[0].op, "moveRows");
  assert.ok(sheet.rows().every((row, index, all) => index === 0 || row.position > all[index - 1].position));
});

test("rows move before another row", () => {
  const sheet = schools();
  sheet.moveRows(["c".repeat(20)], "a".repeat(20));
  assert.deepEqual(names(sheet), ["Azania", "Moi", "Bwiru"]);
  sheet.moveRows(["c".repeat(20)]);
  assert.deepEqual(names(sheet), ["Moi", "Bwiru", "Azania"]);
});

test("the viewer's sort and filters change the view only; sorting the sheet changes its order", () => {
  const sheet = schools();
  const seen = changes(sheet);

  sheet.setSort("pupils", "desc");
  assert.deepEqual(names(sheet), ["Azania", "Moi", "Bwiru"]);
  sheet.setFilter("region", { text: "M" });
  assert.deepEqual(names(sheet), ["Azania", "Bwiru"]);
  assert.equal(sheet.totalRows(), 3);
  sheet.setFilter("level", { values: ["", "Primary"] });
  assert.deepEqual(names(sheet), ["Bwiru"]);
  assert.deepEqual(sheet.distinct("level"), ["Primary", "Secondary", ""]);
  sheet.clearFilters();
  sheet.setSort(null);
  assert.deepEqual(names(sheet), ["Moi", "Bwiru", "Azania"]);
  assert.equal(seen.length, 0);

  sheet.sortSheet("name");
  assert.deepEqual(names(sheet), ["Azania", "Bwiru", "Moi"]);
  assert.equal(seen[0].ops[0].op, "moveRows");
});

test("edits in a sorted view reach the right row", () => {
  const sheet = schools();
  sheet.setSort("pupils", "asc");
  sheet.setCell(0, 0, "Bwiru Girls");
  assert.equal(sheet.rowAt(sheet.rowIndex("b".repeat(20))).cells.name, "Bwiru Girls");
});

test("columns add, rename, move and delete, with names unique and kept as typed", () => {
  const sheet = schools();

  assert.equal(sheet.addColumn({ name: "Name" }).ok, false);
  assert.equal(sheet.addColumn({ name: "  " }).ok, false);
  const { key } = sheet.addColumn({ name: "District " }, 2);
  assert.deepEqual(sheet.columns().map((column) => column.name), ["Name", "Region", "District ", "Pupils", "Level"]);
  assert.match(key, /^[a-f0-9]{8}$/);

  assert.equal(sheet.updateColumn(key, { name: "Region" }).ok, false);
  sheet.updateColumn(key, { name: "Ward", public: false });
  assert.equal(sheet.column(key).public, false);

  sheet.moveColumn(key, 0);
  assert.equal(sheet.columns()[0].name, "Ward");
  sheet.deleteColumn("pupils");
  assert.equal(sheet.columnIndex("pupils"), -1);
  sheet.undo();
  assert.equal(sheet.rowAt(0).cells.pupils, 900);
});

test("changing a column's type converts its values and empties those that don't fit", () => {
  const sheet = schools();
  sheet.setCell(1, 3, "Secondary");

  // pupils as text keeps the digits; region as a number fits nowhere
  assert.deepEqual(sheet.typeChangeReport("region", "number"), { converted: 0, invalid: [
    { hash: "a".repeat(20), value: "Nairobi" }, { hash: "b".repeat(20), value: "Mwanza" }, { hash: "c".repeat(20), value: "Dar es Salaam" },
  ] });
  assert.deepEqual(sheet.updateColumn("pupils", { type: "text" }), { ok: true, cleared: 0 });
  assert.equal(sheet.rowAt(0).cells.pupils, "900");

  // dropping an option empties its cells
  assert.deepEqual(sheet.updateColumn("level", { options: ["Primary"] }), { ok: true, cleared: 2 });
  assert.equal(sheet.rowAt(2).cells.level, undefined);

  sheet.undo();
  assert.equal(sheet.rowAt(2).cells.level, "Secondary");
  assert.deepEqual(sheet.column("level").options, ["Primary", "Secondary"]);
});

test("other editors' changes apply without joining this viewer's undo steps", () => {
  const sheet = schools();
  const seen = changes(sheet);

  sheet.applyRemote([
    { op: "set", row: "a".repeat(20), col: "name", value: "Moi Primary", previous: "Moi" },
    { op: "set", row: "z".repeat(20), col: "name", value: "Gone", previous: null },
  ]);

  assert.equal(sheet.value(0, 0), "Moi Primary");
  assert.equal(sheet.canUndo(), false);
  assert.equal(seen[0].source, "remote");
  assert.equal(seen[0].ops.length, 1);
});

test("an undo whose row someone else deleted skips that row", () => {
  const sheet = schools();
  sheet.setCell(1, 0, "Bwiru Girls");
  sheet.applyRemote([{ op: "deleteRows", rows: [{ hash: "b".repeat(20), position: 2, cells: {} }] }]);
  assert.equal(sheet.undo(), true);
  assert.deepEqual(names(sheet), ["Moi", "Azania"]);
});

test("the selection moves, stretches, jumps to the edges and stays inside the sheet", () => {
  // no empty reaches past the data here, so the data's edges are the sheet's
  const sheet = schools({ minRows: 0, minColumns: 0 });
  sheet.select(0, 0);
  sheet.move(1, 1);
  assert.deepEqual(sheet.selection().anchor, { row: 1, col: 1 });
  sheet.move(5, 0, { extend: true });
  assert.deepEqual(sheet.selection().range, { top: 1, bottom: 2, left: 1, right: 1 });
  sheet.move(0, 1, { edge: true });
  assert.deepEqual(sheet.selection().anchor, { row: 1, col: 3 });
  sheet.move(-9, -9);
  assert.deepEqual(sheet.selection().anchor, { row: 0, col: 0 });

  sheet.selectRow(2);
  assert.deepEqual(sheet.selection().range, { top: 2, bottom: 2, left: 0, right: 3 });
  sheet.deleteSelectedRows();
  assert.deepEqual(sheet.selection().anchor, { row: 1, col: 0 });
  sheet.selectAll();
  sheet.clear();
  assert.deepEqual(names(sheet), [null, null]);
});

test("the sheet reaches 50,000 rows and 26 columns past its data, and typing there adds what's needed", () => {
  const sheet = schools();
  const seen = changes(sheet);
  assert.deepEqual(sheet.extent(), { rows: 50000, cols: 26 });

  // the selection may sit in the empty reach; Ctrl+arrows still stop at the data's edge
  sheet.select(40000, 20);
  assert.deepEqual(sheet.selection().anchor, { row: 40000, col: 20 });
  sheet.select(0, 0);
  sheet.move(1, 0, { edge: true });
  assert.deepEqual(sheet.selection().anchor, { row: 2, col: 0 });

  assert.deepEqual(sheet.setCell(5, 5, "Ward 9"), { ok: true });
  assert.equal(sheet.rowCount(), 6);
  assert.deepEqual(sheet.columns().map((column) => column.name), ["Name", "Region", "Pupils", "Level", "Column 5", "Column 6"]);
  assert.equal(sheet.value(5, 5), "Ward 9");
  assert.equal(seen.length, 1);

  // empty input there adds nothing
  sheet.setCell(9, 0, "");
  assert.equal(sheet.rowCount(), 6);

  sheet.undo();
  assert.equal(sheet.rowCount(), 3);
  assert.equal(sheet.columns().length, 4);
});

test("the row limit is 200,000", () => {
  const sheet = schools();
  assert.equal(sheet.insertRows(3, 199998).ok, false);
  assert.equal(sheet.insertRows(3, 199997).ok, true);
  assert.deepEqual(sheet.extent(), { rows: 200000, cols: 26 });
});

test("row 1 holds the column names and edits like any cell", () => {
  const sheet = schools({ headerRow: true });
  const seen = changes(sheet);

  // view row 0 is row 1: the names; data starts at view row 1
  assert.equal(sheet.isNamesRow(0), true);
  assert.equal(sheet.rowCount(), 4);
  assert.equal(sheet.value(0, 0), "Name");
  assert.equal(sheet.value(1, 0), "Moi");
  assert.equal(sheet.rowIndex("a".repeat(20)), 1);

  // typing in row 1 renames the column, any text allowed (spaces kept, empty, even a repeat)
  sheet.setCell(0, 1, "District ");
  assert.equal(sheet.column("region").name, "District ");
  assert.deepEqual(seen[0].ops, [{ op: "updateColumn", key: "region", changes: { name: "District " }, previous: { name: "Region" } }]);
  sheet.setCell(0, 1, "Name");
  assert.equal(sheet.column("region").name, "Name");
  sheet.undo();
  assert.equal(sheet.column("region").name, "District ");

  // typed past the last column, row 1 adds it (and unnamed ones before it)
  sheet.setCell(0, 6, "Ward");
  assert.deepEqual(sheet.columns().map((column) => column.name), ["Name", "District ", "Pupils", "Level", "", "", "Ward"]);

  // a value typed under an unnamed column leaves row 1 empty, as in a spreadsheet
  sheet.setCell(1, 7, "x");
  assert.equal(sheet.columns()[7].name, "");
  assert.equal(sheet.value(0, 7), null);
});

test("row 1 copies, clears and takes a pasted header line", () => {
  const sheet = createSheetEngine({ locale: "en" });
  assert.equal(sheet.rowCount(), 1);

  // a sheet pasted from Excel with its header line, into A1
  sheet.select(0, 0);
  const result = sheet.paste("Name\tRegion\r\nMoi\tNairobi\r\nBwiru\tMwanza\r\n", { addColumns: true });
  assert.equal(result.ok, true);
  assert.deepEqual(sheet.columns().map((column) => column.name), ["Name", "Region"]);
  assert.equal(sheet.rowCount(), 3);
  assert.equal(sheet.value(2, 1), "Mwanza");
  assert.deepEqual(sheet.selection().range, { top: 0, bottom: 2, left: 0, right: 1 });

  sheet.selectRange({ row: 0, col: 0 }, { row: 1, col: 1 });
  assert.equal(sheet.copy().text, "Name\tRegion\r\nMoi\tNairobi");

  sheet.clear();
  assert.deepEqual(sheet.columns().map((column) => column.name), ["", ""]);
  assert.equal(sheet.value(1, 0), null);
  assert.equal(sheet.value(2, 0), "Bwiru");
});

test("inserting at row 1 puts rows above the first data row; row 1 isn't deleted", () => {
  const sheet = schools({ headerRow: true });
  sheet.insertRows(0, 1);
  assert.equal(sheet.value(1, 0), null);
  assert.equal(sheet.value(2, 0), "Moi");
  sheet.selectRange({ row: 0, col: 0 }, { row: 2, col: 0 });
  sheet.deleteSelectedRows();
  assert.equal(sheet.value(0, 0), "Name");
  assert.equal(sheet.value(1, 0), "Bwiru");
});

test("cut only copies; pasting the cut cells moves them in one undo step", () => {
  const sheet = schools();
  sheet.selectRange({ row: 0, col: 1 }, { row: 1, col: 1 });
  const cut = sheet.cut();

  // nothing empties at the cut
  assert.equal(cut.text, "Nairobi\r\nMwanza");
  assert.equal(sheet.value(0, 1), "Nairobi");

  const seen = changes(sheet);
  sheet.moveCells({ top: 0, bottom: 1, left: 1, right: 1 }, { row: 1, col: 0 });
  // the destination takes them (overlapping the source's second cell), the rest of the source empties
  assert.deepEqual([sheet.value(1, 0), sheet.value(2, 0)], ["Nairobi", "Mwanza"]);
  assert.deepEqual([sheet.value(0, 1), sheet.value(1, 1)], [null, null]);
  assert.equal(seen.length, 1);
  assert.equal(seen[0].label, "Move");

  sheet.undo();
  assert.deepEqual([sheet.value(0, 1), sheet.value(1, 1), sheet.value(1, 0), sheet.value(2, 0)], ["Nairobi", "Mwanza", "Bwiru", "Azania"]);
});
