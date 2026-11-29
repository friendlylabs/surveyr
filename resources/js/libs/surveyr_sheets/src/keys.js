/**
 * Random keys: a row's hash (20 hex characters, the app's HasHash format, so the server keeps the ones the editor
 * mints) and a column's key (8 hex characters, as App\Models\ZoneSheet::newColumn makes them).
 */

/** Random hex of the given number of bytes. */
function randomHex(bytes) {
  const values = crypto.getRandomValues(new Uint8Array(bytes));
  return Array.from(values, (byte) => byte.toString(16).padStart(2, "0")).join("");
}

/** A new row hash. */
export function newRowHash() {
  return randomHex(10);
}

/**
 * A new column key, not among those taken, with at least one letter: an all-digit key would sort first among a row's
 * cells (JavaScript lists number-like keys before the rest) and read as a number in PHP.
 *
 * @param {Iterable<string>} taken
 */
export function newColumnKey(taken = []) {
  const used = new Set(taken);
  let key;
  do {
    key = randomHex(4);
  } while (used.has(key) || /^\d+$/.test(key));
  return key;
}
