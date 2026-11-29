/**
 * Column types and delimited text, on Node's built-in runner (no dependencies): npm test in resources/js/libs/surveyr_sheets, or
 * node --test "resources/js/libs/surveyr_sheets/tests/*.test.js" from the app.
 */
import { test } from "node:test";
import assert from "node:assert/strict";
import { compareValues, detectDelimiter, editText, formatValue, htmlTable, parseDate, parseDelimited, parseNumber, parseValue, serializeDelimited } from "../src/index.js";

const number = { key: "n", name: "Pupils", type: "number" };
const date = { key: "d", name: "Opened", type: "date" };
const choice = { key: "c", name: "Level", type: "choice", options: ["Primary", "Secondary"] };
const text = { key: "t", name: "Name", type: "text" };

test("numbers parse the locale's way and the plain way", () => {
  assert.equal(parseNumber("1,234.5", "en"), 1234.5);
  assert.equal(parseNumber("1234.5", "en"), 1234.5);
  assert.equal(parseNumber("-3e2", "en"), -300);
  assert.equal(parseNumber("1.234,5", "de"), 1234.5);
  assert.equal(parseNumber("1234,5", "de"), 1234.5);
  // not grouped in threes, so a plain decimal even in German
  assert.equal(parseNumber("1234.5", "de"), 1234.5);
  assert.equal(parseNumber("1.234", "de"), 1234);
  assert.equal(parseNumber("12 345,6", "fr"), 12345.6);
  assert.equal(parseNumber("abc", "en"), null);
  assert.equal(parseNumber("1,5", "en"), null);
});

test("dates parse from ISO and the locale's order, and must exist", () => {
  assert.equal(parseDate("2026-11-28", "en"), "2026-11-28");
  assert.equal(parseDate("2026-11-28 00:00:00", "en"), "2026-11-28");
  assert.equal(parseDate("11/28/2026", "en-US"), "2026-11-28");
  assert.equal(parseDate("28/11/2026", "en-GB"), "2026-11-28");
  assert.equal(parseDate("28.11.26", "de"), "2026-11-28");
  assert.equal(parseDate("2026-02-30", "en"), null);
  assert.equal(parseDate("soon", "en"), null);
});

test("parseValue checks input against the column's type", () => {
  assert.deepEqual(parseValue(number, "12", { locale: "en" }), { ok: true, value: 12 });
  assert.equal(parseValue(number, "twelve").ok, false);
  assert.deepEqual(parseValue(number, "  "), { ok: true, value: null });
  assert.deepEqual(parseValue(choice, " secondary "), { ok: true, value: "Secondary" });
  assert.equal(parseValue(choice, "Tertiary").ok, false);
  assert.match(parseValue(date, "nope", { locale: "en-GB" }).error, /28\/11\/2026/);
  // text keeps its spaces; empty is null
  assert.deepEqual(parseValue(text, " District "), { ok: true, value: " District " });
  assert.deepEqual(parseValue(text, ""), { ok: true, value: null });
  assert.equal(parseValue(text, "x".repeat(2001)).ok, false);
});

test("values show and edit by type", () => {
  assert.equal(formatValue(number, 1234.5, { locale: "en" }), "1,234.5");
  assert.equal(editText(number, 1234.5, { locale: "de" }), "1234,5");
  assert.equal(formatValue(date, "2026-11-28", { locale: "en-GB" }), "28 Nov 2026");
  assert.equal(editText(date, "2026-11-28"), "2026-11-28");
  assert.equal(formatValue(text, null), "");
});

test("values sort by type, empty last", () => {
  const sorted = (column, values) => values.slice().sort((a, b) => compareValues(column, a, b, { locale: "en" }));
  assert.deepEqual(sorted(number, [10, null, 9, 100]), [9, 10, 100, null]);
  assert.deepEqual(sorted(text, ["school 10", "School 9", null, "abc"]), ["abc", "School 9", "school 10", null]);
  assert.deepEqual(sorted(date, ["2026-01-02", "2025-12-31"]), ["2025-12-31", "2026-01-02"]);
});

test("delimited text reads quoted cells, line breaks and Excel's trailing newline", () => {
  assert.deepEqual(parseDelimited('a\t"b\nc"\r\n1\t"say ""hi"""\r\n', "\t"), [["a", "b\nc"], ["1", 'say "hi"']]);
  assert.deepEqual(parseDelimited("﻿name;code\nKenya;KE"), [["name", "code"], ["Kenya", "KE"]]);
  assert.deepEqual(parseDelimited("a\t\tc", "\t"), [["a", "", "c"]]);
  assert.deepEqual(parseDelimited(""), []);
  assert.equal(detectDelimiter("a,b,c\n1;2"), ",");
  assert.equal(detectDelimiter("a\tb"), "\t");
});

test("delimited text is written so it reads back the same", () => {
  const rows = [["a", "b\tc"], ['say "hi"', "line\nbreak"], ["", null]];
  const written = serializeDelimited(rows, "\t");
  assert.equal(written, 'a\t"b\tc"\r\n"say ""hi"""\t"line\nbreak"\r\n\t');
  assert.deepEqual(parseDelimited(written, "\t"), [["a", "b\tc"], ['say "hi"', "line\nbreak"], ["", ""]]);
  assert.equal(htmlTable([["<b>", "x\ny"]]), "<table><tbody><tr><td>&lt;b&gt;</td><td>x<br>y</td></tr></tbody></table>");
});
