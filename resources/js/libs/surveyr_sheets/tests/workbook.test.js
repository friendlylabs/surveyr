/**
 * The workbook, Excel files and file import, on Node's built-in runner (no dependencies): npm test in
 * resources/js/libs/surveyr_sheets, or node --test "resources/js/libs/surveyr_sheets/tests/*.test.js" from the app.
 */
import { test } from "node:test";
import assert from "node:assert/strict";
import { createWorkbook, readXlsx, toSheets, unzip, writeXlsx, zip } from "../src/index.js";

/** A workbook of two sheets: Kenya (open) and Tanzania. */
function book() {
  return createWorkbook({
    locale: "en",
    sheets: [
      { hash: "a".repeat(20), name: "Kenya", position: 0, columns: [{ key: "name0001", name: "Name", type: "text" }], rows: [{ hash: "1".repeat(20), position: 1, cells: { name0001: "Moi" } }] },
      { hash: "b".repeat(20), name: "Tanzania", position: 1, columns: [], rows: [] },
    ],
  });
}

/** Every change event the workbook sends. */
function changes(workbook) {
  const seen = [];
  workbook.on("change", (event) => seen.push(event));
  return seen;
}

test("a sheet's cell edits come out tagged with the sheet", () => {
  const workbook = book();
  const seen = changes(workbook);
  workbook.active().engine.setCell(1, 0, "Moi Girls");
  assert.equal(seen[0].ops[0].sheet, "a".repeat(20));
  assert.equal(seen[0].ops[0].op, "set");
});

test("sheets are added, renamed, frozen and deleted in the browser, each a sheet op", () => {
  const workbook = book();
  const seen = changes(workbook);

  const { hash } = workbook.addSheet();
  assert.equal(workbook.active().hash, hash);
  assert.equal(workbook.active().name, "Sheet3");
  assert.deepEqual(seen[0].ops[0], { op: "addSheet", sheet: hash, name: "Sheet3", position: 2, columns: [], frozenColumns: 0 });

  assert.equal(workbook.renameSheet(hash, "Kenya").ok, false);
  assert.equal(workbook.renameSheet(hash, "  ").ok, false);
  assert.equal(workbook.renameSheet(hash, " Uganda ").ok, true);
  assert.deepEqual(seen[1].ops[0], { op: "renameSheet", sheet: hash, name: "Uganda", previous: "Sheet3" });

  workbook.setFrozen(hash, 1);
  assert.equal(workbook.active().frozenColumns, 1);

  assert.equal(workbook.deleteSheet(hash).ok, true);
  assert.deepEqual(workbook.sheets().map((sheet) => sheet.name), ["Kenya", "Tanzania"]);
  assert.equal(workbook.active().name, "Tanzania");
  workbook.deleteSheet("b".repeat(20));
  assert.equal(workbook.deleteSheet("a".repeat(20)).ok, false);
});

test("others' sheet and cell ops apply without coming back out", () => {
  const workbook = book();
  const seen = changes(workbook);
  workbook.applyRemote([
    { op: "addSheet", sheet: "c".repeat(20), name: "Uganda", position: 2, columns: [], frozenColumns: 0 },
    { op: "set", sheet: "a".repeat(20), row: "1".repeat(20), col: "name0001", value: "Moi Primary", previous: "Moi" },
    { op: "renameSheet", sheet: "b".repeat(20), name: "TZ", previous: "Tanzania" },
  ]);
  assert.deepEqual(workbook.sheets().map((sheet) => sheet.name), ["Kenya", "TZ", "Uganda"]);
  assert.equal(workbook.sheet("a".repeat(20)).engine.value(1, 0), "Moi Primary");
  assert.equal(seen.length, 0);
});

test("a file's sheets go in three ways, rows in chunks", () => {
  const incoming = [{ name: "Kenya", columns: [{ key: "k", name: "School", type: "text" }], rows: Array.from({ length: 2500 }, (_, index) => ({ cells: { k: `S${index}` } })) }];

  const appended = book();
  const seen = changes(appended);
  appended.importSheets(incoming, "append");
  assert.deepEqual(appended.sheets().map((sheet) => sheet.name), ["Kenya", "Tanzania", "Kenya (2)"]);
  assert.equal(appended.active().engine.totalRows(), 2500);
  assert.deepEqual(seen[0].ops.map((op) => op.op), ["addSheet", "insertRows", "insertRows"]);

  const over = book();
  over.importSheets(incoming, "sheet");
  assert.equal(over.active().name, "Kenya");
  assert.equal(over.active().engine.value(1, 0), "S0");
  assert.equal(over.sheets().length, 2);

  const replaced = book();
  const replacedSeen = changes(replaced);
  replaced.importSheets(incoming, "replace");
  assert.deepEqual(replaced.sheets().map((sheet) => sheet.name), ["Kenya"]);
  assert.deepEqual(replacedSeen[0].ops.map((op) => op.op).slice(-2), ["deleteSheet", "deleteSheet"]);
});

test("zip files go out and come back", async () => {
  const bytes = await zip([{ name: "a.txt", data: "hello" }, { name: "dir/b.xml", data: "<x>é</x>" }]);
  const files = await unzip(bytes.buffer);
  assert.equal(new TextDecoder().decode(files.get("a.txt")), "hello");
  assert.equal(new TextDecoder().decode(files.get("dir/b.xml")), "<x>é</x>");
});

test("Excel files are written and read back: text, numbers, dates, booleans", async () => {
  const blob = await writeXlsx([
    { name: "Schools & co", rows: [["Name", "Pupils", "Opened", "Open"], ["Moi <Girls>", 900, { date: "2001-02-03" }, true], ["Azania", 120.5, new Date("1999-12-31T00:00:00Z"), false]] },
    { name: "Empty", rows: [] },
  ]);
  const sheets = await readXlsx(await blob.arrayBuffer());
  assert.deepEqual(sheets.map((sheet) => sheet.name), ["Schools & co", "Empty"]);
  const [header, first, second] = sheets[0].rows;
  assert.deepEqual(header, ["Name", "Pupils", "Opened", "Open"]);
  assert.deepEqual([first[0], first[1], first[2].toISOString().slice(0, 10), first[3]], ["Moi <Girls>", 900, "2001-02-03", true]);
  assert.deepEqual([second[1], second[2].toISOString().slice(0, 10)], [120.5, "1999-12-31"]);
});

test("files become sheets: Excel number and date columns typed, CSV text kept, limits held", () => {
  const [sheet] = toSheets([{ name: "Uganda", rows: [["Name", "Pupils", "Opened", ""], ["Gulu", 300, new Date("2001-02-03T00:00:00Z")], ["Mbale", 12, new Date("2002-03-04T00:00:00Z")]] }], true);
  assert.deepEqual(sheet.columns.map((column) => `${column.name}:${column.type}`), ["Name:text", "Pupils:number", "Opened:date"]);
  assert.deepEqual(sheet.columns.map((column) => sheet.rows[0].cells[column.key]), ["Gulu", 300, "2001-02-03"]);

  const [csv] = toSheets([{ name: "Codes", rows: [["Code"], ["007"], [""]] }], false);
  assert.deepEqual(csv.rows, [{ cells: { [csv.columns[0].key]: "007" } }]);

  assert.throws(() => toSheets([{ name: "Wide", rows: [Array.from({ length: 101 }, (_, index) => `C${index}`)] }], false), /at most 100 columns/);
  assert.throws(() => toSheets([{ name: "Long", rows: [["A"], ["x".repeat(2001)]] }], false), /at most 2000 characters/);
  assert.throws(() => toSheets([{ name: "Empty", rows: [] }], false), /no data/);
});
