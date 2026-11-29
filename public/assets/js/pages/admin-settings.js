/**
 * Admin settings (admin/settings): the search hides the groups it doesn't match; the storage form shows only the chosen
 * storage's line and fields (those of the others are disabled, so they aren't sent), and Test connection posts the form
 * to the test route instead of saving it.
 */
(function () {
  const search = document.querySelector("[data-settings-search]");
  search?.addEventListener("input", () => {
    const words = search.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
    let shown = 0;
    pc.qsa("[data-settings-item]").forEach((item) => {
      item.hidden = !words.every((word) => item.dataset.settingsItem.includes(word));
      shown += item.hidden ? 0 : 1;
    });
    document.querySelector("[data-settings-none]").hidden = shown > 0;
  });
})();

(function () {
  const form = document.querySelector("[data-storage-form]");
  if (!form) return;

  /** Shows the chosen storage's fields. */
  function sync() {
    const driver = form.querySelector("[data-storage-driver]")?.value;
    pc.qsa("[data-storage-hint]", form).forEach((hint) => { hint.hidden = hint.dataset.storageHint !== driver; });
    pc.qsa("[data-storage-fields]", form).forEach((fields) => {
      const on = fields.dataset.storageFields === driver;
      fields.hidden = !on;
      pc.qsa("input", fields).forEach((input) => { input.disabled = !on; });
    });
  }
  form.addEventListener("change", (e) => { if (e.target.matches("[data-storage-driver]")) sync(); });
  sync();

  // the same fields, checked without saving
  form.querySelector("[data-storage-test]")?.addEventListener("click", (e) => {
    const save = form.action;
    form.action = form.dataset.testUrl;
    submitForm({ preventDefault() {}, target: form, submitter: e.currentTarget });
    form.action = save;
  });
})();
