/**
 * Admin settings (admin/settings): each search (the side list's, the narrow screen's sheet's) hides the groups of its
 * own list it doesn't match; a group picked in the sheet opens (the side list's tab, which keeps ?group=) and the sheet
 * closes. Each storage form (Private storage, Public assets) shows only the chosen storage's line and fields (those of
 * the others are disabled, so they aren't sent), and its test button posts the form to its test route instead of
 * saving it. Mail shows the server's fields only for SMTP, and tests the same way, as does Copilot's model.
 */
pc.qsa("[data-settings-search]").forEach((search) => {
  const list = search.closest(".pc-settings-nav, .pc-offcanvas-body");
  search.addEventListener("input", () => {
    const words = search.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
    let shown = 0;
    pc.qsa("[data-settings-item]", list).forEach((item) => {
      item.hidden = !words.every((word) => item.dataset.settingsItem.includes(word));
      shown += item.hidden ? 0 : 1;
    });
    list.querySelector("[data-settings-none]").hidden = shown > 0;
  });
});

document.addEventListener("click", (e) => {
  const pick = e.target.closest("[data-settings-pick]");
  if (!pick) return;
  document.querySelector(`[data-pc-trigger="tabs"][data-pc-value="${CSS.escape(pick.dataset.settingsPick)}"]`)?.click();
  pc.qsa("[data-settings-pick]").forEach((item) => item.classList.toggle("pc-tab-active", item === pick));
  window.pcOffcanvas?.close("settingsGroups");
});

// each storage form (Uploads, Public assets): only the chosen storage's fields (data-storage-fields lists the storages a
// block belongs to), the public assets' own keys only when "the same keys as Uploads" is off; hidden fields are disabled,
// so they aren't sent
pc.qsa("[data-storage-form]").forEach((form) => {
  /** Shows the chosen storage's fields. */
  function sync() {
    const driver = form.querySelector("[data-storage-driver]")?.value;
    pc.qsa("[data-storage-hint]", form).forEach((hint) => { hint.hidden = hint.dataset.storageHint !== driver; });
    pc.qsa("[data-storage-fields]", form).forEach((fields) => {
      fields.hidden = !fields.dataset.storageFields.split(" ").includes(driver);
    });
    // the keys are shared only when the checkbox shows (Private storage is the same kind) and is ticked
    const shared = form.querySelector("[data-asset-same-keys]");
    const sameKeys = !!shared?.checked && !shared.closest("[hidden]");
    pc.qsa("[data-asset-keys]", form).forEach((keys) => { keys.hidden = !!sameKeys; });
    pc.qsa("[data-storage-fields] input", form).forEach((input) => { input.disabled = !!input.closest("[hidden]"); });
  }
  form.addEventListener("change", (e) => { if (e.target.matches("[data-storage-driver], [data-asset-same-keys]")) sync(); });
  sync();

  // the same fields, checked without saving
  form.querySelector("[data-storage-test]")?.addEventListener("click", (e) => {
    const save = form.action;
    form.action = form.dataset.testUrl;
    submitForm({ preventDefault() {}, target: form, submitter: e.currentTarget });
    form.action = save;
  });
});

// Copilot: the test asks the model for an answer with the fields as typed, unsaved
pc.qsa("[data-copilot-form]").forEach((form) => {
  form.querySelector("[data-copilot-test]").addEventListener("click", (e) => {
    const save = form.action;
    form.action = form.dataset.testUrl;
    submitForm({ preventDefault() {}, target: form, submitter: e.currentTarget });
    form.action = save;
  });
});

// Mail: the server's fields and the test button only for SMTP; the test posts the form to its test route, unsaved
pc.qsa("[data-mail-form]").forEach((form) => {
  const driver = form.querySelector("[data-mail-driver]");
  const sync = () => pc.qsa("[data-mail-fields]", form).forEach((block) => { block.hidden = driver.value !== "smtp"; });
  driver.addEventListener("change", sync);
  sync();

  form.querySelector("[data-mail-test]").addEventListener("click", (e) => {
    const save = form.action;
    form.action = form.dataset.testUrl;
    submitForm({ preventDefault() {}, target: form, submitter: e.currentTarget });
    form.action = save;
  });
});
