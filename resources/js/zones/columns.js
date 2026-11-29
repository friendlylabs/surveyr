/**
 * A zone sheet's column settings panel (app/zones/partials/column.blade.php), opened from a column's menu: its name,
 * type, a choice column's options and whether the public link shows it. Applying goes through the sheet engine, so
 * the change saves, undoes and reaches other editors like any edit; a new type (or options) that some of the column's
 * values don't fit says how many will be emptied and asks first.
 */

/**
 * The column menu's "Column settings…" action for a sheet, or null on a page without the panel.
 *
 * @param {{engine: object, grid: object}} sheet
 * @param {(text: string, replace?: object) => string} t
 */
export function columnSettings(sheet, t) {
  const panel = document.getElementById("zoneColumn");
  if (!panel) return null;
  const field = (name) => panel.querySelector(`[data-column-${name}]`);
  const error = field("error");
  let key = null;

  /** Shows the options box only for a choice column. */
  function showOptions() {
    field("options-field").hidden = field("type").value !== "choice";
  }

  field("type").addEventListener("change", showOptions);

  field("apply").addEventListener("click", async () => {
    const column = sheet.engine.column(key);
    if (!column) return window.pcOffcanvas.close("zoneColumn");
    const type = field("type").value;
    const options = field("options").value.split(/\r?\n/).map((line) => line.trim()).filter(Boolean);
    const changes = { name: field("name").value, type, public: field("public").checked };
    if (type === "choice") changes.options = [...new Set(options)];

    // values the new type (or options) won't take are emptied: say how many first
    if (type !== column.type || JSON.stringify(changes.options ?? null) !== JSON.stringify(column.options ?? null)) {
      const { invalid } = sheet.engine.typeChangeReport(key, type, changes.options);
      if (invalid.length) {
        const answer = await window.pcDialog.confirm({
          title: invalid.length === 1 ? t("1 value doesn't fit") : t(":count values don't fit", { count: invalid.length }),
          text: t("They'll be emptied. Undo (Ctrl+Z) brings them back."),
          icon: "warning",
          confirmButtonText: t("Change type"),
        });
        if (!answer.isConfirmed) return;
      }
    }

    const result = sheet.engine.updateColumn(key, changes);
    if (!result.ok) {
      error.textContent = result.error;
      error.hidden = false;
      return;
    }
    window.pcOffcanvas.close("zoneColumn");
    sheet.grid.focus();
  });

  return {
    label: t("Column settings…"),
    icon: "fa-sliders",
    run(column) {
      key = column.key;
      panel.querySelector("[data-subtitle]").textContent = column.name || t("Unnamed column");
      field("name").value = column.name ?? "";
      field("type").value = column.type;
      window.pcSelect?.refresh(field("type"));
      field("options").value = (column.options || []).join("\n");
      field("public").checked = column.public !== false;
      error.hidden = true;
      showOptions();
      window.pcOffcanvas.open("zoneColumn");
    },
  };
}
