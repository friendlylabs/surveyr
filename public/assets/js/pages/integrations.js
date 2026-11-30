/**
 * Integrations (app/integrations): API keys and Connectors.
 *   - API keys: making a key and rotating one answer with the key, shown once in #keyMade (closing it reloads the list)
 *   - both: a panel's form picker shows only when it follows chosen forms; a digest's weekday only when it's weekly
 */
(function () {
  /* ---------- API keys: the key shown once ---------- */
  const made = document.getElementById("keyMade");
  const value = document.getElementById("keyMadeValue");
  if (made && value) {
    /** submitForm's handler for New key and Rotate: show the key, or the errors as usual. */
    function answered(data, response, form) {
      if (!(response.ok && data.success)) {
        if (data.errors) Object.entries(data.errors).forEach(([name, messages]) => fieldError(form, name, messages[0]));
        return toast.error({ message: data.message });
      }
      pcOffcanvas.close("addIntegration");
      value.value = data.key;
      pcModal.open("keyMade");
    }

    // the add panel's form and each row's Rotate form
    document.querySelectorAll("[data-key-form]").forEach((holder) => {
      const form = holder.tagName === "FORM" ? holder : holder.querySelector("form");
      form.removeAttribute("onsubmit");
      form.addEventListener("submit", (e) => submitForm(e, (data, response) => answered(data, response, form)));
    });

    made.querySelector("[data-key-copy]").addEventListener("click", () => copyToClipboard(value));
    made.addEventListener("pc:close", () => {
      value.value = "";
      location.reload();
    });
  }

  /* ---------- panels: fields that show only for some choices ---------- */
  /** Shows the form picker only for chosen forms, and a digest's weekday only when it's weekly. */
  function sync(form) {
    if (!form) return;
    const scope = form.querySelector("[data-key-scope]");
    const forms = form.querySelector("[data-key-forms]");
    if (scope && forms) forms.hidden = scope.value !== "chosen";
    const frequency = form.querySelector("[data-digest-frequency]");
    const weekday = form.querySelector("[data-digest-weekday]");
    if (frequency && weekday) weekday.hidden = frequency.value !== "weekly";
  }
  document.querySelectorAll(".pc-offcanvas form").forEach((form) => {
    form.addEventListener("change", (e) => {
      if (e.target.matches("[data-key-scope], [data-digest-frequency]")) sync(form);
    });
    sync(form);
  });
  // after app.js fills or resets a panel
  document.addEventListener("pc:filled", (e) => sync(e.target.querySelector("form")));
  document.addEventListener("pc:open", (e) => sync(e.target.querySelector?.("form")), true);
})();
