/**
 * Zones (app/zones/show, and the sample sheet on the components page), bundled with the sheets library
 * (resources/js/libs/surveyr_sheets). A zone runs in the browser as a workbook ([data-workbook]: every sheet, the open one, the save
 * address): the grid draws the open sheet, the tabs along the bottom add, open, rename and delete sheets, files come in
 * (the import modal, or one dropped on the sheet) and go out (the export menu) right here, and only the changes go to
 * the server (zones/saving.js), others' coming back the same way. The sample sheet ([data-sheet-config]) is one sheet
 * on its own whose edits stay on the page. Texts come through pc.t(), questions through pcDialog, notes through
 * pcToast.
 */
import { createSheet, createSheetGrid, createSheetTabs, createWorkbook, exportFile, readFile } from "../libs/surveyr_sheets/src/index.js";
import { keepSaved } from "./saving.js";
import { feedNames, listNames, zoneUsage } from "./usage.js";
import { columnSettings } from "./columns.js";

/** A text in the page's language, with :name placeholders filled. */
function translate(text, replace) {
  if (window.pc?.t) return window.pc.t(text, replace);
  // pc-core.js may not have loaded yet: the text as it is, its placeholders filled
  return Object.entries(replace || {}).reduce((out, [key, value]) => out.split(`:${key}`).join(String(value)), text);
}

/** The library's texts in the page's language. */
function strings() {
  const t = (text) => translate(text);
  return {
    grid: {
      label: t("Sheet"),
      row: t("Row"),
      selectAll: t("Select all"),
      columnMenu: t("Options for :name"),
      announce: t(":column, row :row: :value"),
      empty: t("empty"),
      skipped: t(":count values didn't fit their columns and were left out."),
      readOnly: t("This sheet is read only."),
      value: t("Cell value"),
      editing: t("Editing"),
      count: t("Count: :count"),
      sum: t("Sum: :sum"),
      average: t("Average: :average"),
      sortAsc: t("Sort A to Z"),
      sortDesc: t("Sort Z to A"),
      clearSort: t("Clear sort"),
      filter: t("Filter: cells containing…"),
      clearFilter: t("Clear filter"),
      freeze: t("Freeze first column"),
      unfreeze: t("Unfreeze first column"),
      insertLeft: t("Insert column left"),
      insertRight: t("Insert column right"),
      deleteColumn: t("Delete column"),
      copy: t("Copy"),
      cut: t("Cut"),
      pasteHint: t("Paste (Ctrl+V)"),
      insertAbove: t("Insert row above"),
      insertBelow: t("Insert row below"),
      deleteRows: t("Delete rows"),
      clearCells: t("Clear cells"),
      types: { text: t("Text"), number: t("Number"), choice: t("Choice"), date: t("Date") },
    },
    tabs: {
      add: t("Add sheet"),
      sheets: t("Sheets"),
      options: t("Options for :name"),
      rename: t("Rename"),
      remove: t("Delete"),
      removeConfirm: t("Delete :name?"),
      removeText: t("Its rows are deleted, and forms reading this sheet lose those choices. This can't be undone."),
      sheetName: t("Sheet name"),
      renameHint: t("Double-click to rename"),
      renameConfirm: t("Rename :name?"),
      renameButton: t("Rename"),
    },
    saving: {
      saved: t("Saved"),
      saving: t("Saving…"),
      unsaved: t("Unsaved changes"),
      retrying: t("Couldn't save, trying again"),
      failed: t("Not saved"),
      refused: t("These changes couldn't be saved. Reload the zone and try again."),
      conflict: t("Someone else changed a cell you edited; it now shows their value."),
      invalid: t("This value didn't fit its column and wasn't saved."),
      partly: t("Some changes couldn't be saved. Reload the zone to see it as saved."),
      reload: t("This zone changed elsewhere. Loading it again…"),
    },
    messages: {
      number: t("Enter a number."),
      date: t("Enter a date, such as :example."),
      choice: t("Pick one of the column's options."),
      long: t("Text is at most :max characters."),
      nameRequired: t("Give the column a name."),
      nameTaken: t("Another column is already called \":name\"."),
      nameLong: t("A column's name is at most :max characters."),
      tooManyColumns: t("A sheet has at most :max columns."),
      tooManyRows: t("A sheet has at most :max rows."),
      badType: t("Pick a column type."),
      newColumn: t("Column :number"),
      sheetName: t("Sheet:number"),
      sheetNameRequired: t("Give the sheet a name."),
      sheetNameTaken: t("Another sheet is already called \":name\"."),
      sheetNameLong: t("A sheet's name is at most :max characters."),
      tooManySheets: t("A zone has at most :max sheets."),
      lastSheet: t("A zone keeps at least one sheet."),
    },
    files: {
      unreadable: t("The file couldn't be read. Save it as CSV or Excel (.xlsx) and try again."),
      empty: t("The file has no data."),
      tooManyRows: t("A sheet has at most :max rows."),
      tooManyColumns: t("A sheet has at most :max columns."),
      tooLong: t("A cell holds at most :max characters."),
      choose: t("Choose a file to import."),
    },
  };
}

/** Shows a short note. */
function notify(message) {
  if (window.pcToast) window.pcToast.info(message);
}

/** Asks a yes / no question in the app's dialog; the confirm button says what happens (Delete unless told). */
async function confirmAsk(title, text, button = translate("Delete")) {
  if (!window.pcDialog) return window.confirm(`${title}

${text}`);
  const answer = await window.pcDialog.confirm({ title, text, icon: "danger", confirmButtonText: button, cancelButtonText: translate("Cancel") });
  return answer.isConfirmed;
}

/** A file name's safe part. */
function slug(text) {
  return String(text).normalize("NFKD").replace(/[̀-ͯ]/g, "").toLowerCase().replace(/[^a-z0-9]+/g, "-").replace(/^-|-$/g, "") || "sheet";
}

/** Hands a file to the browser to save. */
function download(blob, name) {
  const link = document.createElement("a");
  link.href = URL.createObjectURL(blob);
  link.download = name;
  document.body.append(link);
  link.click();
  link.remove();
  setTimeout(() => URL.revokeObjectURL(link.href), 1000);
}

/**
 * A zone as a workbook in the browser: the grid of the open sheet (drawn again when another opens), the tabs, the row
 * count and selection figures, saving, the column settings panel, import, export and dropped files.
 */
function mountWorkbook(element, config) {
  const text = strings();
  const frame = element.parentElement;
  const status = frame.querySelector("[data-sheet-status]");
  const count = frame.querySelector("[data-sheet-count]");
  const book = createWorkbook({ sheets: config.sheets, active: config.active, locale: document.documentElement.lang, messages: text.messages });
  let grid = null;
  const columnActions = [];

  /** Draws the open sheet's grid (a fresh one per sheet). */
  function showSheet() {
    grid?.destroy();
    grid = null;
    const sheet = book.active();
    if (!sheet) return;
    grid = createSheetGrid(element, sheet.engine, {
      readOnly: config.readOnly,
      frozenColumns: sheet.frozenColumns,
      strings: text.grid,
      notify,
      columnActions,
      onStatus: (line) => {
        if (status) status.textContent = line;
      },
      onFreeze: (value) => book.setFrozen(sheet.hash, value),
    });
    // only the vertical scrollbar (pc-scrollbar.js); sideways scrolling stays on the trackpad, Shift+wheel and keys
    element.querySelector(".pc-spreadsheet-scroller").dataset.pcScrollbar = "y";
    showCount();
    // the address keeps the open sheet, so a reload opens it again
    const url = new URL(location.href);
    url.searchParams.set("sheet", sheet.hash);
    history.replaceState(null, "", url);
  }

  /** The open sheet's row count, in the bar. */
  function showCount() {
    const total = book.active()?.engine.totalRows() ?? 0;
    if (count) count.textContent = total === 1 ? translate("1 row") : translate(":count rows", { count: total.toLocaleString() });
  }

  book.on("active", showSheet);
  book.on("change", showCount);
  // others froze or unfroze the open sheet
  book.on("sheets", () => {
    const sheet = book.active();
    if (grid && sheet) grid.setFrozenColumns(sheet.frozenColumns);
  });
  showSheet();

  const usage = zoneUsage(config.usage);
  createSheetTabs(frame.querySelector("[data-sheet-tabs]"), book, {
    readOnly: config.readOnly,
    strings: text.tabs,
    confirm: confirmAsk,
    notify,
    // forms name the sheet in their links: renamed or deleted, they lose its choices
    impact: (action, sheet) => {
      const forms = usage.sheetForms(sheet.name);
      if (!forms.length) return null;
      const names = listNames(forms, translate);
      return action === "delete"
        ? translate("Its rows are deleted. Choices in :forms come from this sheet and stop working. This can't be undone.", { forms: names })
        : translate("Choices in :forms come from this sheet by its name. Renamed, they stop working until those forms' links are changed too.", { forms: names });
    },
  });

  // the column settings panel works on the open sheet
  const settings = columnSettings({ get engine() { return book.active().engine; }, get grid() { return grid; } }, translate);
  if (settings) columnActions.push(settings);

  const saving = config.changesUrl ? keepSaved({
    workbook: book,
    grid: () => grid,
    url: config.changesUrl,
    version: config.version,
    status: frame.querySelector("[data-sheet-save]"),
    notify,
    strings: text.saving,
  }) : null;

  // export, from the header's menu
  document.querySelectorAll("[data-export]").forEach((button) => button.addEventListener("click", async () => {
    const sheet = book.active();
    const kind = button.dataset.export;
    const blob = await exportFile(book, kind === "csv" ? "csv" : "xlsx", kind === "all" ? null : sheet.hash);
    download(blob, kind === "all" ? `${config.fileName}.xlsx` : `${config.fileName}-${slug(sheet.name)}.${kind}`);
  }));

  watchColumns(book, usage, saving);
  importing(book, text, saving, usage);
  element.workbook = book;
}

/**
 * Columns forms read: when an edit here renames, hides or deletes one (as the link names it), saving waits and the page
 * says which forms lose their choices, offering to undo it.
 */
function watchColumns(book, usage, saving) {
  if (usage.isEmpty()) return;
  const names = new Map(book.sheets().map((sheet) => [sheet.hash, feedNames(sheet.engine.columns())]));
  book.on("change", async ({ ops, source }) => {
    const lost = [];
    new Set(ops.map((op) => op.sheet)).forEach((hash) => {
      const sheet = book.sheets().find((item) => item.hash === hash);
      if (!sheet) return names.delete(hash);
      const before = names.get(hash) ?? new Set();
      const after = feedNames(sheet.engine.columns());
      names.set(hash, after);
      // only an edit made here is asked about (not an undo, others' changes or a sheet op, which asked already)
      if (source === "local" && ops.every((op) => !op.op.endsWith("Sheet"))) {
        const columns = usage.lostColumns(sheet.name, before, after);
        if (columns.length) lost.push({ sheet, columns });
      }
    });
    if (!lost.length) return;

    const release = saving?.hold();
    const { sheet, columns } = lost[0];
    const forms = usage.columnForms(sheet.name, columns);
    const keep = window.pcDialog
      ? (await window.pcDialog.confirm({
        title: translate("Forms read :columns", { columns: listNames(columns, translate) }),
        text: translate("Choices in :forms come from this column by its name. Renamed, hidden or deleted, they stop working.", { forms: listNames(forms, translate) }),
        icon: "warning",
        confirmButtonText: translate("Keep the change"),
        cancelButtonText: translate("Undo"),
      })).isConfirmed
      : window.confirm(translate("Forms read :columns", { columns: listNames(columns, translate) }));
    if (!keep) {
      // the edit and its undo cancel out: both leave the save queue, so nothing is sent
      const undone = [];
      const stop = book.on("change", ({ ops: undoOps }) => undone.push(...undoOps));
      sheet.engine.undo();
      stop();
      saving?.discard([...ops, ...undone]);
    }
    release?.();
  });
}

/**
 * What an import would break: the sheet and column names forms read that the file's sheets wouldn't keep (replacing
 * the zone drops sheets the file hasn't got; overwriting the open sheet drops the columns its first sheet hasn't got).
 */
function importImpact(book, usage, sheets, mode) {
  if (usage.isEmpty() || mode === "append") return null;
  const lost = [];
  const check = (name, fileSheet) => {
    const before = feedNames(book.sheets().find((sheet) => sheet.name === name)?.engine.columns() ?? []);
    const after = feedNames(fileSheet?.columns ?? []);
    if (mode === "replace" && !fileSheet && usage.sheetForms(name).length) return lost.push(...usage.sheetForms(name));
    const columns = usage.lostColumns(name, before, after);
    if (columns.length) lost.push(...usage.columnForms(name, columns));
  };
  if (mode === "replace") book.sheets().forEach((sheet) => check(sheet.name, sheets.find((item) => item.name === sheet.name)));
  else check(book.active()?.name, sheets[0]);
  return lost.length ? [...new Set(lost)] : null;
}

/**
 * Importing: the modal's file (or one dropped on the sheet, which opens the modal with it) is read in the browser and
 * its sheets put in as the chosen mode says; the waiting edits are saved first. One that would drop sheets or columns
 * forms read asks first.
 */
function importing(book, text, saving, usage) {
  const modal = document.getElementById("importSheet");
  const input = modal?.querySelector("[data-import-file]");
  if (!input) return;
  const error = modal.querySelector("[data-import-error]");
  const showError = (message) => {
    error.textContent = message;
    error.hidden = !message;
    input.toggleAttribute("aria-invalid", Boolean(message));
  };
  input.addEventListener("change", () => showError(""));

  modal.querySelector("[data-import-submit]").addEventListener("click", async () => {
    const file = input.files?.[0];
    if (!file) return showError(text.files.choose);
    const mode = modal.querySelector("[name=importMode]:checked")?.value || "append";
    try {
      const sheets = await readFile(file, text.files);
      const breaks = importImpact(book, usage, sheets, mode);
      if (breaks && !(await confirmAsk(
        translate("Import over sheets forms read?"),
        translate("Choices in :forms come from sheets or columns this file doesn't have, and stop working.", { forms: listNames(breaks, translate) }),
        translate("Import"),
      ))) return;
      await saving?.flush();
      const result = book.importSheets(sheets, mode);
      if (!result.ok) return showError(result.error);
      input.value = "";
      window.pcModal?.close("importSheet");
    } catch (problem) {
      showError(problem.message);
    }
  });

  // a file dragged over the sheet: a drop area shows; dropped, it opens the modal with the file chosen
  const frame = document.querySelector(".pc-spreadsheet-frame");
  const area = document.createElement("div");
  area.className = "pc-spreadsheet-drop";
  area.hidden = true;
  area.innerHTML = `<div class="pc-spreadsheet-drop-label"><i class="fa-regular fa-file-import" aria-hidden="true"></i><span>${translate("Drop a CSV or Excel file to import it")}</span></div>`;
  frame.append(area);
  let depth = 0;
  const hasFiles = (event) => [...(event.dataTransfer?.types || [])].includes("Files");
  document.addEventListener("dragenter", (event) => {
    if (!hasFiles(event)) return;
    depth += 1;
    area.hidden = false;
  });
  document.addEventListener("dragleave", (event) => {
    if (!hasFiles(event)) return;
    depth = Math.max(0, depth - 1);
    if (!depth) area.hidden = true;
  });
  document.addEventListener("dragover", (event) => {
    if (hasFiles(event)) event.preventDefault();
  });
  document.addEventListener("drop", (event) => {
    if (!hasFiles(event)) return;
    event.preventDefault();
    depth = 0;
    area.hidden = true;
    const file = event.dataTransfer.files[0];
    if (!file) return;
    const files = new DataTransfer();
    files.items.add(file);
    input.files = files.files;
    showError("");
    window.pcModal?.open("importSheet");
  });
}

/** The components page's sample: one sheet on its own, its edits staying on the page. */
function mountSample(element, config) {
  const text = strings();
  const status = element.parentElement.querySelector("[data-sheet-status]");
  const sheet = createSheet(element, {
    columns: config.columns,
    rows: config.rows,
    readOnly: config.readOnly,
    frozenColumns: config.frozenColumns,
    strings: text.grid,
    messages: text.messages,
    notify,
    onStatus: (line) => {
      if (status) status.textContent = line;
    },
  });
  element.querySelector(".pc-spreadsheet-scroller").dataset.pcScrollbar = "y";
  element.sheet = sheet;
}

/** Sets the page up. */
function start() {
  document.querySelectorAll("[data-sheet]").forEach((element) => {
    if (element.dataset.sheetMounted) return;
    element.dataset.sheetMounted = "1";
    const frame = element.parentElement;
    const workbook = frame.querySelector("[data-workbook]");
    const sample = frame.querySelector("[data-sheet-config]");
    if (workbook) mountWorkbook(element, JSON.parse(workbook.textContent));
    else if (sample) mountSample(element, JSON.parse(sample.textContent));
  });
}

if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", start);
else start();
