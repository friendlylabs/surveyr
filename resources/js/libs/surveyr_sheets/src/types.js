/**
 * Column types: how typed input (a cell edit, a paste, an import) becomes a stored value, how a value shows, and how
 * two values sort. Stored values match App\Models\ZoneRow: text and choices as strings, numbers as numbers, dates as
 * YYYY-MM-DD; empty is null (the cell is left out).
 *
 *   parseValue(column, "1.234,5", { locale: "de" }) // { ok: true, value: 1234.5 }
 *   formatValue(column, 1234.5, { locale: "en" })    // "1,234.5"
 */

/** The column types. */
export const TYPES = ["text", "number", "choice", "date"];

/** Longest text a cell holds (the server's limit too). */
export const TEXT_MAX = 2000;

/** Messages, in English unless the page passes its own. */
export const MESSAGES = {
  number: "Enter a number.",
  date: "Enter a date, such as :example.",
  choice: "Pick one of the column's options.",
  long: "Text is at most :max characters.",
};

const separatorCache = new Map();
const dateOrderCache = new Map();

/** The locale's group and decimal separators. */
function separators(locale) {
  const key = locale || "";
  if (!separatorCache.has(key)) {
    const parts = new Intl.NumberFormat(locale || undefined).formatToParts(12345.6);
    separatorCache.set(key, {
      group: parts.find((part) => part.type === "group")?.value ?? ",",
      decimal: parts.find((part) => part.type === "decimal")?.value ?? ".",
    });
  }
  return separatorCache.get(key);
}

/** The order the locale writes day, month and year in, e.g. ["month", "day", "year"]. */
function dateOrder(locale) {
  const key = locale || "";
  if (!dateOrderCache.has(key)) {
    const parts = new Intl.DateTimeFormat(locale || undefined, { year: "numeric", month: "numeric", day: "numeric" })
      .formatToParts(new Date(2001, 10, 22));
    dateOrderCache.set(key, parts.map((part) => part.type).filter((type) => ["day", "month", "year"].includes(type)));
  }
  return dateOrderCache.get(key);
}

/** Replaces :name placeholders. */
function fill(text, values) {
  return Object.entries(values).reduce((out, [key, value]) => out.replaceAll(`:${key}`, value), text);
}

/** YYYY-MM-DD, when the parts make a real date. */
function isoDate(year, month, day) {
  const date = new Date(Date.UTC(year, month - 1, day));
  if (date.getUTCFullYear() !== year || date.getUTCMonth() !== month - 1 || date.getUTCDate() !== day) return null;
  return `${String(year).padStart(4, "0")}-${String(month).padStart(2, "0")}-${String(day).padStart(2, "0")}`;
}

/** A number from text written the locale's way (1.234,5 in German) or the plain way (1234.5); null if it isn't one. */
export function parseNumber(input, locale) {
  const text = String(input).trim().replace(/[\s  ']/g, "");
  if (text === "") return null;
  const { group, decimal } = separators(locale);
  const escape = (mark) => mark.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
  const plain = /^[+-]?(\d+\.?\d*|\.\d+)(e[+-]?\d+)?$/i;
  let normal = text;

  // grouped the locale's way (1.234.567,5 in German): groups of three dropped, the decimal mark made a point
  const grouped = new RegExp(`^[+-]?\\d{1,3}(${escape(group)}\\d{3})+(${escape(decimal)}\\d+)?$`);
  if (grouped.test(text)) {
    normal = text.split(group).join("").replace(decimal, ".");
  } else if (decimal !== "." && text.includes(decimal) && !text.includes(".")) {
    normal = text.replace(decimal, ".");
  }

  if (!plain.test(normal)) return null;
  const value = Number(normal);
  return Number.isFinite(value) ? value : null;
}

/** A date (YYYY-MM-DD) from ISO text (with or without a time) or the locale's numeric order; null if it isn't one. */
export function parseDate(input, locale) {
  const text = String(input).trim();
  if (text === "") return null;

  const iso = text.match(/^(\d{4})-(\d{1,2})-(\d{1,2})(?:[T ].*)?$/);
  if (iso) return isoDate(Number(iso[1]), Number(iso[2]), Number(iso[3]));

  const parts = text.match(/^(\d{1,4})[./-](\d{1,2})[./-](\d{1,4})$/);
  if (!parts) return null;
  const values = {};
  dateOrder(locale).forEach((type, index) => {
    values[type] = Number(parts[index + 1]);
  });
  let year = values.year;
  if (year < 100) year += year < 50 ? 2000 : 1900;
  return isoDate(year, values.month, values.day);
}

/** An example date as the locale writes it, for messages. */
function exampleDate(locale) {
  return new Intl.DateTimeFormat(locale || undefined, { year: "numeric", month: "2-digit", day: "2-digit" }).format(new Date(2026, 10, 28));
}

/**
 * Typed input as the column stores it.
 *
 * @param {{type: string, options?: string[]}} column
 * @param {*} input  text, or a value already typed
 * @param {{locale?: string, messages?: object}} [context]
 * @returns {{ok: true, value: *} | {ok: false, error: string}}
 */
export function parseValue(column, input, { locale, messages = {} } = {}) {
  const text = { ...MESSAGES, ...messages };
  if (input === null || input === undefined) return { ok: true, value: null };
  if (typeof input === "string" && input.trim() === "" && column.type !== "text") return { ok: true, value: null };

  switch (column.type) {
    case "number": {
      const value = typeof input === "number" ? (Number.isFinite(input) ? input : null) : parseNumber(input, locale);
      return value === null ? { ok: false, error: text.number } : { ok: true, value };
    }
    case "date": {
      const value = parseDate(input, locale);
      return value === null ? { ok: false, error: fill(text.date, { example: exampleDate(locale) }) } : { ok: true, value };
    }
    case "choice": {
      const wanted = String(input).trim().toLocaleLowerCase();
      const option = (column.options || []).find((candidate) => String(candidate).trim().toLocaleLowerCase() === wanted);
      return option === undefined ? { ok: false, error: text.choice } : { ok: true, value: option };
    }
    default: {
      const value = String(input);
      if (value === "") return { ok: true, value: null };
      if (value.length > TEXT_MAX) return { ok: false, error: fill(text.long, { max: TEXT_MAX }) };
      return { ok: true, value };
    }
  }
}

/** A value as the cell shows it: numbers grouped the locale's way, dates in its short form. */
export function formatValue(column, value, { locale } = {}) {
  if (value === null || value === undefined) return "";
  if (column.type === "number" && typeof value === "number") {
    return new Intl.NumberFormat(locale || undefined, { maximumFractionDigits: 10 }).format(value);
  }
  if (column.type === "date" && /^\d{4}-\d{2}-\d{2}$/.test(value)) {
    const [year, month, day] = value.split("-").map(Number);
    return new Intl.DateTimeFormat(locale || undefined, { dateStyle: "medium", timeZone: "UTC" }).format(new Date(Date.UTC(year, month - 1, day)));
  }
  return String(value);
}

/** A value as the cell editor starts with it, and as it's copied: numbers ungrouped in the locale's way, dates ISO. */
export function editText(column, value, { locale } = {}) {
  if (value === null || value === undefined) return "";
  if (column.type === "number" && typeof value === "number") {
    return new Intl.NumberFormat(locale || undefined, { maximumFractionDigits: 10, useGrouping: false }).format(value);
  }
  return String(value);
}

/** Compares two values of the column for sorting, empty last whichever way. */
export function compareValues(column, a, b, { locale } = {}) {
  const emptyA = a === null || a === undefined || a === "";
  const emptyB = b === null || b === undefined || b === "";
  if (emptyA || emptyB) return emptyA === emptyB ? 0 : emptyA ? 1 : -1;
  if (column.type === "number") return Number(a) - Number(b);
  if (column.type === "date") return a < b ? -1 : a > b ? 1 : 0;
  return collator(locale).compare(String(a), String(b));
}

const collatorCache = new Map();

/** The locale's text order (numbers inside text in number order, case ignored), built once per locale. */
function collator(locale) {
  const key = locale || "";
  if (!collatorCache.has(key)) collatorCache.set(key, new Intl.Collator(locale || undefined, { numeric: true, sensitivity: "base" }));
  return collatorCache.get(key);
}
