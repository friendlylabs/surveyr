/**
 * The add / edit chart panels (app/responses/visualize/partials/chart-fields), shared by Visualize and the report
 * editor: the kind chips, the grouped chart's number rows, and the "Show as" lists, which follow the question picked
 * (the visuals each question takes come from the panel's data-viz-question-visuals, or the page's config; a panel for
 * one chart starts filled from its data-viz-chart-fields). A card's
 * Edit button ([data-viz-chart-edit]) fills the panel its payload names (default #updateChart) with the chart's fields.
 */

/**
 * Sets up every [data-viz-chart-form] panel on the page, or within `scope` (panels swapped in later; the page-wide
 * Edit listener is only added for the whole page).
 *
 * @param {{questionVisuals?: object, groupedVisuals: object, maxSeries: number, strings: {visuals: object}}} config
 * @param {ParentNode} scope
 */
export function chartForms(config, scope = document) {
  /** Options for a select: [value, text] pairs, `chosen` selected. */
  function options(select, pairs, chosen = "") {
    select.replaceChildren(...pairs.map(([value, text]) => {
      const option = document.createElement("option");
      option.value = value;
      option.textContent = text;
      option.selected = value === chosen;
      return option;
    }));
  }

  /** A visual's name, as the page's strings give it. */
  const visualName = (visual) => config.strings.visuals[visual] || visual;

  /** The visuals each of the panel's questions can take: its own list, or the page's. */
  function questionVisuals(form) {
    const own = form.closest("[data-viz-chart-form]")?.dataset.vizQuestionVisuals;
    return own ? JSON.parse(own) : config.questionVisuals || {};
  }

  /** The question chart's "Show as": the default, then the visuals the picked question can take. */
  function fillVisuals(form, chosen = "") {
    const question = form.querySelector("[data-viz-chart-question]")?.value;
    const select = form.querySelector("[data-viz-chart-visual]");
    if (select) options(select, ["", ...(questionVisuals(form)[question] || [])].map((visual) => [visual, visualName(visual)]), chosen);
    // a map (location question) can be labelled and coloured by other questions
    const mapFields = form.querySelector("[data-viz-chart-map]");
    if (mapFields) {
      const map = (questionVisuals(form)[question] || []).includes("map");
      mapFields.hidden = !map;
      mapFields.querySelectorAll("select").forEach((field) => (field.disabled = !map));
    }
  }

  /** The grouped chart's "Show as": what its mode and number of series allow (ChartRules::groupedVisuals). */
  function fillGroupedVisuals(form, chosen = "") {
    const select = form.querySelector("[data-viz-grouped-visual]");
    if (!select) return;
    const split = form.querySelector('[data-viz-chart-mode][value="split"]').checked;
    const rows = form.querySelectorAll("[data-viz-series-item]").length;
    const allowed = config.groupedVisuals[split ? "split" : rows > 1 ? "multi" : "single"];
    options(select, allowed.map((visual) => [visual, visualName(visual)]), allowed.includes(chosen) ? chosen : allowed[0]);
  }

  /** Numbers the series rows' fields (series[0][question], ...) and caps them at the most a chart takes. */
  function numberSeries(form) {
    const rows = [...form.querySelectorAll("[data-viz-series-item]")];
    rows.forEach((row, index) => {
      row.querySelector("[data-viz-series-question]").name = `series[${index}][question]`;
      row.querySelector("[data-viz-series-aggregate]").name = `series[${index}][aggregate]`;
      row.querySelector("[data-viz-series-remove]").hidden = rows.length < 2;
    });
    form.querySelector("[data-viz-series-add]").hidden = rows.length >= config.maxSeries;
  }

  /** Adds a number row, filled with `series` when given. */
  function addSeries(form, series = {}) {
    const row = form.querySelector("[data-viz-series-row]").content.firstElementChild.cloneNode(true);
    row.querySelector("[data-viz-series-question]").value = series.question || "";
    row.querySelector("[data-viz-series-aggregate]").value = series.aggregate || "sum";
    form.querySelector("[data-viz-series]").append(row);
    numberSeries(form);
  }

  /** Shows one kind's fields and one mode's, disabling the others so they aren't posted; the chips mark the choice. */
  function syncKind(form) {
    form.querySelectorAll("[data-viz-chart-kind], [data-viz-chart-mode]").forEach((radio) => radio.closest(".pc-tab")?.classList.toggle("pc-tab-active", radio.checked));
    const kind = form.querySelector("[data-viz-chart-kind]:checked")?.value || "question";
    form.querySelectorAll("[data-viz-kind]").forEach((fieldset) => {
      const on = fieldset.dataset.vizKind === kind;
      fieldset.hidden = !on;
      fieldset.disabled = !on;
    });
    const mode = form.querySelector("[data-viz-chart-mode]:checked")?.value || "numbers";
    form.querySelectorAll("[data-viz-mode]").forEach((block) => {
      const on = block.dataset.vizMode === mode;
      block.hidden = !on;
      block.querySelectorAll("select, input").forEach((field) => (field.disabled = !on));
    });
  }

  /** Puts the form back to a chart's fields (or empty, for a new chart). */
  function fillChart(form, fields = {}) {
    form.reset();
    window.clearFormErrors?.(form);
    const kind = fields.kind || "question";
    form.querySelector(`[data-viz-chart-kind][value="${kind}"]`).checked = true;
    form.querySelector(`[data-viz-chart-mode][value="${fields.mode || "numbers"}"]`).checked = true;
    form.querySelector("[data-viz-series]").replaceChildren();
    (fields.series?.length ? fields.series : [{}]).forEach((series) => addSeries(form, series));
    const own = form.querySelector(`[data-viz-kind="${kind}"]`);
    if (kind === "grouped") {
      form.querySelector('[name="label"]').value = fields.label || "";
      form.querySelector('[name="split"]').value = fields.split || "";
    } else {
      form.querySelector('[name="question"]').value = fields.question || "";
      ["colour", "caption"].forEach((rule) => {
        const field = form.querySelector(`[name="${rule}"]`);
        if (field) field.value = fields[rule] || "";
      });
    }
    own.querySelector('[name="title"]').value = fields.title || "";
    syncKind(form);
    fillVisuals(form, kind === "question" ? fields.visual || "" : "");
    fillGroupedVisuals(form, kind === "grouped" ? fields.visual || "" : "");
  }

  scope.querySelectorAll("[data-viz-chart-form]").forEach((modal) => {
    const form = modal.querySelector("form");
    if (!form) return;
    form.addEventListener("change", (event) => {
      if (event.target.matches("[data-viz-chart-question]")) fillVisuals(form);
      if (event.target.matches("[data-viz-chart-kind], [data-viz-chart-mode]")) {
        syncKind(form);
        fillGroupedVisuals(form, form.querySelector("[data-viz-grouped-visual]").value);
      }
    });
    form.addEventListener("click", (event) => {
      if (event.target.closest("[data-viz-series-add]")) {
        addSeries(form);
        fillGroupedVisuals(form, form.querySelector("[data-viz-grouped-visual]").value);
      }
      const remove = event.target.closest("[data-viz-series-remove]");
      if (remove) {
        remove.closest("[data-viz-series-item]").remove();
        numberSeries(form);
        fillGroupedVisuals(form, form.querySelector("[data-viz-grouped-visual]").value);
      }
    });
    // the add panel opens empty each time
    if (modal.hasAttribute("data-viz-chart-new")) modal.addEventListener("pc:open", () => fillChart(form));
    // a panel for one chart (the report studio's inspector) opens with its fields
    fillChart(form, JSON.parse(modal.dataset.vizChartFields || "{}"));
  });

  // a card's Edit: the panel it names posts to that chart, filled with its fields
  if (scope !== document) return;
  document.addEventListener("click", (event) => {
    const trigger = event.target.closest("[data-viz-chart-edit]");
    if (!trigger) return;
    const payload = JSON.parse(trigger.dataset.vizPayload || "{}");
    const panelId = payload.panel || "updateChart";
    const form = document.getElementById(panelId)?.querySelector("form");
    if (!form) return;
    form.action = payload.action;
    fillChart(form, payload.fields || {});
    window.pcOffcanvas?.open(panelId);
  });
}
