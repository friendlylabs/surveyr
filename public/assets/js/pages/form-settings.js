/**
 * A form's settings (app/forms/partials/settings): General's save asks first only when the flag group really changes
 * and some responses are flagged (the button's data-flag-confirm*), since that clears their flags.
 */
(function () {
  const form = document.querySelector("[data-form-general]");
  const select = form?.querySelector('select[name="flag_group"]');
  const save = form?.querySelector("[data-flag-confirm]");
  if (!select || !save) return;

  const saved = select.dataset.flagGroup || "";

  /** Arms app.js's confirm (data-pc-confirm) while the choice differs from the saved group. */
  function sync() {
    if (select.value !== saved) {
      save.setAttribute("data-pc-confirm", save.dataset.flagConfirm);
      save.setAttribute("data-pc-confirm-text", save.dataset.flagConfirmText);
      save.setAttribute("data-pc-confirm-icon", "warning");
      save.setAttribute("data-pc-confirm-button", pc.t("Save"));
    } else {
      ["data-pc-confirm", "data-pc-confirm-text", "data-pc-confirm-icon", "data-pc-confirm-button"].forEach((name) => save.removeAttribute(name));
    }
  }
  select.addEventListener("change", sync);
  sync();
})();
