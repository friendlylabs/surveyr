/**
 * Delimited text, as Excel and Google Sheets put it on the clipboard (tab-separated) and as CSV files hold it: cells
 * with the delimiter, a quote or a line break are quoted, quotes doubled. Also the HTML table copied alongside, which
 * keeps cells apart when pasted into a spreadsheet or a document.
 *
 *   parseDelimited('a\t"b\nc"\r\n1\t2', "\t") // [["a", "b\nc"], ["1", "2"]]
 *   serializeDelimited([["a", "b"]], ",")       // "a,b"
 */

/**
 * Rows of cells from delimited text; a line break at the very end doesn't add an empty row.
 *
 * @param {string} text
 * @param {string} [delimiter] "\t" for the clipboard, "," or ";" for CSV; guessed from the first line when left out
 * @returns {string[][]}
 */
export function parseDelimited(text, delimiter) {
  const source = String(text ?? "").replace(/^﻿/, "");
  const mark = delimiter ?? detectDelimiter(source);
  const rows = [];
  let row = [];
  let cell = "";
  let quoted = false;
  let index = 0;

  while (index < source.length) {
    const char = source[index];
    if (quoted) {
      if (char === '"') {
        if (source[index + 1] === '"') {
          cell += '"';
          index += 2;
          continue;
        }
        quoted = false;
      } else {
        cell += char;
      }
      index += 1;
      continue;
    }
    if (char === '"' && cell === "") {
      quoted = true;
    } else if (char === mark) {
      row.push(cell);
      cell = "";
    } else if (char === "\r" || char === "\n") {
      row.push(cell);
      rows.push(row);
      row = [];
      cell = "";
      if (char === "\r" && source[index + 1] === "\n") index += 1;
    } else {
      cell += char;
    }
    index += 1;
  }
  if (cell !== "" || row.length) {
    row.push(cell);
    rows.push(row);
  }
  return rows;
}

/** The delimiter the text's first line most likely uses: a tab, a semicolon or a comma. */
export function detectDelimiter(text) {
  const firstLine = String(text ?? "").split(/\r?\n/, 1)[0];
  const counts = ["\t", ";", ","].map((mark) => [mark, firstLine.split(mark).length - 1]);
  const [best] = counts.sort((a, b) => b[1] - a[1]);
  return best[1] > 0 ? best[0] : ",";
}

/**
 * Delimited text from rows of cells (lines joined with CRLF for the clipboard and Excel).
 *
 * @param {Array<Array<string|null|undefined>>} rows
 * @param {string} [delimiter]
 */
export function serializeDelimited(rows, delimiter = "\t") {
  return rows.map((row) => row.map((cell) => quoteCell(cell ?? "", delimiter)).join(delimiter)).join("\r\n");
}

/** A cell, quoted when it holds the delimiter, a quote or a line break. */
function quoteCell(value, delimiter) {
  const text = String(value);
  return text.includes(delimiter) || /["\r\n]/.test(text) ? `"${text.replaceAll('"', '""')}"` : text;
}

/** An HTML table of the rows, for the clipboard's text/html. */
export function htmlTable(rows) {
  const escape = (value) => String(value ?? "").replace(/[&<>"]/g, (char) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" })[char]);
  const body = rows.map((row) => `<tr>${row.map((cell) => `<td>${escape(cell).replace(/\r?\n/g, "<br>")}</td>`).join("")}</tr>`).join("");
  return `<table><tbody>${body}</tbody></table>`;
}
