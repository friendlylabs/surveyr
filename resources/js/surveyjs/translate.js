/**
 * The page's translation of a string (window.pc.t, from lang/{locale}.json), or the string itself where the page has
 * none, for the custom questions' own text. Replacements as pc.t: t("Up to :time", { time: "2:00" }).
 */
export function t(text, replace) {
  if (window.pc?.t) return window.pc.t(text, replace);
  let out = text;
  Object.entries(replace || {}).forEach(([key, value]) => {
    out = out.split(`:${key}`).join(String(value));
  });
  return out;
}

/** Text made safe to put in markup. */
export function escape(text) {
  return String(text).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]);
}
