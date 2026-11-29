/**
 * The flag group panels (app/flags/partials/group-fields): a row per flag (colour, label and, hidden, the key that keeps
 * an edited flag's responses), added from the line under them, removed by its button, and numbered flags[0][label], ...
 * as they're posted. The add panel opens empty with one row; a list row's Edit ([data-flag-edit] + data-flag-payload:
 * action, subtitle, fields) fills the edit panel with its group and opens it.
 */
(function () {
  /** A flag row, filled with `flag` when given. */
  function addRow(editor, flag = {}) {
    const row = editor.querySelector("[data-flag-row]").content.firstElementChild.cloneNode(true);
    row.querySelector("[data-flag-key]").value = flag.key || "";
    row.querySelector("[data-flag-label]").value = flag.label || "";
    row.querySelector("[data-flag-color]").value = flag.color || "#19b394";
    editor.querySelector("[data-flag-rows]").append(row);
    number(editor);
    return row;
  }

  /** Names the rows' fields by their place (flags[0][key], ...); the last row can't be removed. */
  function number(editor) {
    const rows = [...editor.querySelectorAll("[data-flag-item]")];
    rows.forEach((row, index) => {
      row.querySelector("[data-flag-key]").name = `flags[${index}][key]`;
      row.querySelector("[data-flag-label]").name = `flags[${index}][label]`;
      row.querySelector("[data-flag-color]").name = `flags[${index}][color]`;
      row.querySelector("[data-flag-remove]").hidden = rows.length < 2;
    });
  }

  /** Puts the rows back to the given flags (one empty row when there are none). */
  function fill(editor, flags) {
    editor.querySelector("[data-flag-rows]").replaceChildren();
    (Array.isArray(flags) && flags.length ? flags : [{}]).forEach((flag) => addRow(editor, flag));
  }

  document.querySelectorAll("[data-flag-editor]").forEach((editor) => {
    editor.addEventListener("click", (event) => {
      if (event.target.closest("[data-flag-add]")) {
        addRow(editor).querySelector("[data-flag-label]").focus();
        return;
      }
      const remove = event.target.closest("[data-flag-remove]");
      if (remove) {
        remove.closest("[data-flag-item]").remove();
        number(editor);
      }
    });
    // the add panel opens empty each time
    editor.addEventListener("pc:open", () => {
      if (!editor.hasAttribute("data-flag-new")) return;
      const form = editor.querySelector("form");
      form.reset();
      window.clearFormErrors?.(form);
      fill(editor, []);
    });
    fill(editor, []);
  });

  // a row's Edit: the edit panel posts to its group, filled with its name, description and flags
  document.addEventListener("click", (event) => {
    const trigger = event.target.closest("[data-flag-edit]");
    if (!trigger) return;
    const panel = document.getElementById(trigger.dataset.flagEdit);
    const form = panel?.querySelector("form");
    if (!form) return;
    const payload = JSON.parse(trigger.dataset.flagPayload || "{}");
    form.reset();
    window.clearFormErrors?.(form);
    form.action = payload.action;
    form.elements.name.value = payload.fields?.name ?? "";
    form.elements.description.value = payload.fields?.description ?? "";
    const subtitle = panel.querySelector("[data-subtitle]");
    if (subtitle) subtitle.textContent = payload.subtitle ?? "";
    fill(panel, payload.fields?.flags);
    window.pcOffcanvas?.open(panel.id);
  });
})();
