/**
 * Excel files (.xlsx), read and written in the browser with no library: an .xlsx is a zip of XML parts, so this is a
 * small zip reader / writer (DecompressionStream / CompressionStream for the deflate) and just enough of the
 * spreadsheet XML: worksheets with their names and visibility, shared and inline strings, numbers, booleans, and dates
 * (number cells whose style has a date format). Formulas come in as their last saved values.
 *
 *   const sheets = await readXlsx(arrayBuffer);   // [{ name, rows: [[value, ...], ...] }], dates as Date
 *   const blob = await writeXlsx([{ name, rows }]);
 */

// ---- zip ------------------------------------------------------------------------------------------------------------

/** The CRC-32 table zip uses. */
const CRC_TABLE = Array.from({ length: 256 }, (_, index) => {
  let crc = index;
  for (let bit = 0; bit < 8; bit += 1) crc = crc & 1 ? 0xedb88320 ^ (crc >>> 1) : crc >>> 1;
  return crc >>> 0;
});

/** The CRC-32 of the bytes. */
function crc32(bytes) {
  let crc = 0xffffffff;
  for (let index = 0; index < bytes.length; index += 1) crc = CRC_TABLE[(crc ^ bytes[index]) & 0xff] ^ (crc >>> 8);
  return (crc ^ 0xffffffff) >>> 0;
}

/** Bytes passed through a (de)compression stream. */
async function stream(bytes, transform) {
  const response = new Response(new Blob([bytes]).stream().pipeThrough(transform));
  return new Uint8Array(await response.arrayBuffer());
}

/**
 * A zip's files, by name, as bytes.
 *
 * @param {ArrayBuffer} buffer
 * @returns {Promise<Map<string, Uint8Array>>}
 */
export async function unzip(buffer) {
  const bytes = new Uint8Array(buffer);
  const view = new DataView(buffer);
  // the end-of-central-directory record, searched for from the end (a comment may follow it)
  let end = -1;
  for (let offset = bytes.length - 22; offset >= Math.max(0, bytes.length - 65557); offset -= 1) {
    if (view.getUint32(offset, true) === 0x06054b50) {
      end = offset;
      break;
    }
  }
  if (end < 0) throw new Error("Not a zip file");
  const count = view.getUint16(end + 10, true);
  let offset = view.getUint32(end + 16, true);
  const files = new Map();
  const decoder = new TextDecoder();
  for (let index = 0; index < count; index += 1) {
    if (view.getUint32(offset, true) !== 0x02014b50) throw new Error("Broken zip directory");
    const method = view.getUint16(offset + 10, true);
    const size = view.getUint32(offset + 20, true);
    const nameLength = view.getUint16(offset + 28, true);
    const extraLength = view.getUint16(offset + 30, true);
    const commentLength = view.getUint16(offset + 32, true);
    const local = view.getUint32(offset + 42, true);
    const name = decoder.decode(bytes.subarray(offset + 46, offset + 46 + nameLength));
    const start = local + 30 + view.getUint16(local + 26, true) + view.getUint16(local + 28, true);
    const data = bytes.subarray(start, start + size);
    files.set(name, method === 8 ? await stream(data, new DecompressionStream("deflate-raw")) : data.slice());
    offset += 46 + nameLength + extraLength + commentLength;
  }
  return files;
}

/**
 * A zip of the files (deflated).
 *
 * @param {Array<{name: string, data: string|Uint8Array}>} files
 * @returns {Promise<Uint8Array>}
 */
export async function zip(files) {
  const encoder = new TextEncoder();
  const parts = [];
  const directory = [];
  let offset = 0;
  for (const file of files) {
    const name = encoder.encode(file.name);
    const raw = typeof file.data === "string" ? encoder.encode(file.data) : file.data;
    const packed = await stream(raw, new CompressionStream("deflate-raw"));
    const crc = crc32(raw);
    const local = new DataView(new ArrayBuffer(30));
    local.setUint32(0, 0x04034b50, true);
    local.setUint16(4, 20, true);
    local.setUint16(8, 8, true);
    local.setUint32(14, crc, true);
    local.setUint32(18, packed.length, true);
    local.setUint32(22, raw.length, true);
    local.setUint16(26, name.length, true);
    parts.push(new Uint8Array(local.buffer), name, packed);

    const entry = new DataView(new ArrayBuffer(46));
    entry.setUint32(0, 0x02014b50, true);
    entry.setUint16(4, 20, true);
    entry.setUint16(6, 20, true);
    entry.setUint16(10, 8, true);
    entry.setUint32(16, crc, true);
    entry.setUint32(20, packed.length, true);
    entry.setUint32(24, raw.length, true);
    entry.setUint16(28, name.length, true);
    entry.setUint32(42, offset, true);
    directory.push(new Uint8Array(entry.buffer), name);
    offset += 30 + name.length + packed.length;
  }
  const directorySize = directory.reduce((sum, part) => sum + part.length, 0);
  const end = new DataView(new ArrayBuffer(22));
  end.setUint32(0, 0x06054b50, true);
  end.setUint16(8, files.length, true);
  end.setUint16(10, files.length, true);
  end.setUint32(12, directorySize, true);
  end.setUint32(16, offset, true);
  const all = [...parts, ...directory, new Uint8Array(end.buffer)];
  const out = new Uint8Array(all.reduce((sum, part) => sum + part.length, 0));
  let position = 0;
  all.forEach((part) => {
    out.set(part, position);
    position += part.length;
  });
  return out;
}

// ---- XML --------------------------------------------------------------------------------------------------------------

/** Text with XML's entities read. */
function unescapeXml(text) {
  return text.replace(/&(#x[0-9a-f]+|#\d+|amp|lt|gt|quot|apos);/gi, (match, entity) => {
    if (entity[0] === "#") return String.fromCodePoint(entity[1].toLowerCase() === "x" ? parseInt(entity.slice(2), 16) : parseInt(entity.slice(1), 10));
    return { amp: "&", lt: "<", gt: ">", quot: '"', apos: "'" }[entity.toLowerCase()];
  });
}

/** Text made safe for XML. */
function escapeXml(text) {
  return String(text).replace(/[&<>"]/g, (char) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" })[char])
    // characters XML 1.0 can't hold
    .replace(/[\u0000-\u0008\u000b\u000c\u000e-\u001f]/g, "");
}

/** An element's attributes, by name (namespace prefixes dropped). */
function attributes(source) {
  const out = {};
  for (const [, name, value] of source.matchAll(/([\w:]+)\s*=\s*"([^"]*)"/g)) out[name.replace(/^.*:/, "")] = unescapeXml(value);
  return out;
}

/** The text of every <t> in a piece of XML, joined (rich text runs read as one). */
function texts(source) {
  return [...source.matchAll(/<(?:\w+:)?t(?:\s[^>]*)?>([\s\S]*?)<\/(?:\w+:)?t>/g)].map((match) => unescapeXml(match[1])).join("");
}

/** A column's index from a cell reference (B3 → 1). */
function columnIndex(reference) {
  const letters = reference.replace(/\d+$/, "").toUpperCase();
  let index = 0;
  for (const letter of letters) index = index * 26 + (letter.charCodeAt(0) - 64);
  return index - 1;
}

/** A column's letters from its index (1 → B). */
function columnLetters(index) {
  let name = "";
  for (let n = index + 1; n > 0; n = Math.floor((n - 1) / 26)) name = String.fromCharCode(65 + ((n - 1) % 26)) + name;
  return name;
}

/** The built-in number formats that are dates or times. */
const DATE_FORMATS = new Set([14, 15, 16, 17, 18, 19, 20, 21, 22, 45, 46, 47]);

/** True for a format code that shows a date (d, m, y, h or s outside quotes and brackets). */
function isDateFormat(code) {
  const bare = code.replace(/"[^"]*"|\[[^\]]*\]|\\./g, "");
  return /[dmyhs]/i.test(bare) && !/^[#0.,%\s]*$/.test(bare);
}

/** A date from Excel's serial number (days since 1899-12-30, the 1900 system). */
function serialDate(serial) {
  return new Date(Math.round((serial - 25569) * 86400000));
}

// ---- reading ------------------------------------------------------------------------------------------------------------

/**
 * The visible worksheets of an .xlsx file, in order: their names and rows of values (strings, numbers, booleans,
 * Dates; empty cells undefined).
 *
 * @param {ArrayBuffer} buffer
 * @returns {Promise<Array<{name: string, rows: Array<Array<*>>}>>}
 */
export async function readXlsx(buffer) {
  const files = await unzip(buffer);
  const decoder = new TextDecoder();
  const read = (name) => (files.has(name) ? decoder.decode(files.get(name)) : "");

  const shared = [...read("xl/sharedStrings.xml").matchAll(/<(?:\w+:)?si>([\s\S]*?)<\/(?:\w+:)?si>/g)].map((match) => texts(match[1]));

  // which cell styles show dates
  const styles = read("xl/styles.xml");
  const customFormats = new Map([...styles.matchAll(/<(?:\w+:)?numFmt\b([^>]*)\/?>/g)].map((match) => {
    const attrs = attributes(match[1]);
    return [Number(attrs.numFmtId), attrs.formatCode || ""];
  }));
  const cellXfs = (styles.match(/<(?:\w+:)?cellXfs\b[^>]*>([\s\S]*?)<\/(?:\w+:)?cellXfs>/) || [, ""])[1];
  const dateStyles = [...cellXfs.matchAll(/<(?:\w+:)?xf\b([^>]*?)(?:\/>|>)/g)].map((match) => {
    const id = Number(attributes(match[1]).numFmtId || 0);
    return DATE_FORMATS.has(id) || (customFormats.has(id) && isDateFormat(customFormats.get(id)));
  });

  // the worksheets, by the workbook's order, through its relationships
  const targets = new Map([...read("xl/_rels/workbook.xml.rels").matchAll(/<(?:\w+:)?Relationship\b([^>]*)\/?>/g)].map((match) => {
    const attrs = attributes(match[1]);
    return [attrs.Id, attrs.Target.replace(/^\/?(xl\/)?/, "xl/")];
  }));
  const sheets = [];
  for (const match of read("xl/workbook.xml").matchAll(/<(?:\w+:)?sheet\b([^>]*)\/?>/g)) {
    const attrs = attributes(match[1]);
    if (attrs.state === "hidden" || attrs.state === "veryHidden") continue;
    const xml = read(targets.get(attrs.id) || "");
    const rows = [];
    for (const rowMatch of xml.matchAll(/<(?:\w+:)?row\b([^>]*?)(?:\/>|>([\s\S]*?)<\/(?:\w+:)?row>)/g)) {
      const rowNumber = Number(attributes(rowMatch[1]).r || rows.length + 1);
      const row = [];
      let nextColumn = 0;
      for (const cellMatch of (rowMatch[2] || "").matchAll(/<(?:\w+:)?c\b([^>]*?)(?:\/>|>([\s\S]*?)<\/(?:\w+:)?c>)/g)) {
        const cell = attributes(cellMatch[1]);
        const body = cellMatch[2] || "";
        const index = cell.r ? columnIndex(cell.r) : nextColumn;
        nextColumn = index + 1;
        const raw = (body.match(/<(?:\w+:)?v>([\s\S]*?)<\/(?:\w+:)?v>/) || [])[1];
        let value;
        if (cell.t === "s") value = raw === undefined ? undefined : shared[Number(raw)];
        else if (cell.t === "inlineStr") value = texts(body);
        else if (cell.t === "str") value = raw === undefined ? undefined : unescapeXml(raw);
        else if (cell.t === "b") value = raw === undefined ? undefined : raw === "1";
        else if (cell.t === "e") value = undefined;
        else if (raw !== undefined) {
          const number = Number(raw);
          value = dateStyles[Number(cell.s || 0)] ? serialDate(number) : number;
        }
        row[index] = value;
      }
      rows[rowNumber - 1] = row;
    }
    sheets.push({ name: attrs.name || `Sheet${sheets.length + 1}`, rows: Array.from(rows, (row) => row || []) });
  }
  return sheets;
}

// ---- writing --------------------------------------------------------------------------------------------------------------

/**
 * An .xlsx file of the sheets: strings as text, numbers as numbers, Dates (or {date: "YYYY-MM-DD"}) as dates.
 *
 * @param {Array<{name: string, rows: Array<Array<*>>}>} sheets
 * @returns {Promise<Blob>}
 */
export async function writeXlsx(sheets) {
  const names = [];
  const worksheets = sheets.map((sheet, index) => {
    // Excel's sheet names: 31 characters, none of []:*?/\, unique
    let name = String(sheet.name || "").replace(/[[\]:*?/\\]/g, " ").trim().slice(0, 31) || `Sheet${index + 1}`;
    for (let number = 2; names.includes(name.toLowerCase()); number += 1) name = `${name.slice(0, 27)} (${number})`;
    names.push(name.toLowerCase());
    const rows = sheet.rows.map((row, rowIndex) => {
      const cells = row.map((value, colIndex) => {
        const reference = `${columnLetters(colIndex)}${rowIndex + 1}`;
        if (value === null || value === undefined || value === "") return "";
        if (typeof value === "number" && Number.isFinite(value)) return `<c r="${reference}"><v>${value}</v></c>`;
        if (typeof value === "boolean") return `<c r="${reference}" t="b"><v>${value ? 1 : 0}</v></c>`;
        const date = value instanceof Date ? value : value && value.date ? new Date(`${value.date}T00:00:00Z`) : null;
        if (date && !Number.isNaN(date.getTime())) return `<c r="${reference}" s="1"><v>${date.getTime() / 86400000 + 25569}</v></c>`;
        return `<c r="${reference}" t="inlineStr"><is><t xml:space="preserve">${escapeXml(value)}</t></is></c>`;
      }).join("");
      return `<row r="${rowIndex + 1}">${cells}</row>`;
    }).join("");
    return { name, xml: `<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>${rows}</sheetData></worksheet>` };
  });

  const files = [
    { name: "[Content_Types].xml", data: `<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>${worksheets.map((_, index) => `<Override PartName="/xl/worksheets/sheet${index + 1}.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>`).join("")}</Types>` },
    { name: "_rels/.rels", data: `<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>` },
    { name: "xl/workbook.xml", data: `<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>${worksheets.map((sheet, index) => `<sheet name="${escapeXml(sheet.name)}" sheetId="${index + 1}" r:id="rId${index + 1}"/>`).join("")}</sheets></workbook>` },
    { name: "xl/_rels/workbook.xml.rels", data: `<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">${worksheets.map((_, index) => `<Relationship Id="rId${index + 1}" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet${index + 1}.xml"/>`).join("")}<Relationship Id="rId${worksheets.length + 1}" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>` },
    { name: "xl/styles.xml", data: `<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts count="1"><numFmt numFmtId="164" formatCode="yyyy-mm-dd"/></numFmts><fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs></styleSheet>` },
    ...worksheets.map((sheet, index) => ({ name: `xl/worksheets/sheet${index + 1}.xml`, data: sheet.xml })),
  ];
  return new Blob([await zip(files)], { type: "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" });
}
