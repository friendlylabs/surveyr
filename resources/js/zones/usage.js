/**
 * The forms reading a zone through its public link (the zone page's usage: [{form, url, sheet, columns}], from
 * ZoneReferences) and what a change would break for them. Forms name sheets and columns in their links, so renaming,
 * hiding or deleting one leaves those forms without their choices; the page asks first (sheets, imports) or offers to
 * undo (columns).
 *
 *   const usage = zoneUsage(config.usage);
 *   usage.sheetForms("Schools");               // ["Visit form", ...]
 *   usage.lostColumns("Schools", before, after);
 */

/** The column names a sheet gives its link: row 1's text, or "Column {index}" for one left blank (ZoneFeed). */
export function feedNames(columns) {
  return new Set(columns.map((column, index) => (column.public === false ? null : column.name || `Column ${index}`)).filter(Boolean));
}

/**
 * @param {Array<{form: string, url: ?string, sheet: ?string, columns: string[]}>} usage
 */
export function zoneUsage(usage = []) {
  const titles = (references) => [...new Set(references.map((reference) => reference.form))];
  // a link without ?sheet= reads every sheet, so its columns count on each
  const onSheet = (name) => usage.filter((reference) => reference.sheet === name || reference.sheet === null);

  return {
    /** True when no form reads the zone. */
    isEmpty: () => usage.length === 0,

    /** The forms whose links name the sheet. */
    sheetForms: (name) => titles(usage.filter((reference) => reference.sheet === name)),

    /** The forms reading any of the columns on the sheet. */
    columnForms: (name, columns) => titles(onSheet(name).filter((reference) => reference.columns.some((column) => columns.includes(column)))),

    /** The column names forms read on the sheet that were in `before` and aren't in `after`. */
    lostColumns(name, before, after) {
      const read = new Set(onSheet(name).flatMap((reference) => reference.columns));
      return [...read].filter((column) => before.has(column) && !after.has(column));
    },
  };
}

/** A short list of names: "A", "A and B", "A, B and 3 more". */
export function listNames(names, translate) {
  const shown = names.slice(0, 3).map((name) => `“${name}”`);
  const rest = names.length - shown.length;
  if (rest > 0) return translate(":names and :count more", { names: shown.join(", "), count: rest });
  if (shown.length < 2) return shown.join("");
  return translate(":names and :last", { names: shown.slice(0, -1).join(", "), last: shown[shown.length - 1] });
}
