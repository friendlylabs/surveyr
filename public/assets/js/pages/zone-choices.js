/**
 * Choices from a zone, in the form builder: a choice question (dropdown, tag box, radio group, checkboxes) gets a
 * toolbar button that opens a dialog in the Creator's own look (its popup, with a small survey dressed like the
 * property grid), its fields laid out like legacy's data link modal. It writes the question's choices link
 * (choicesByUrl: the zone's public link with ?sheet= and, as chosen, &search={question}&column= to follow an answer,
 * &sort_by=&sort_order=, &limit= and &distinct=, as legacy forms and the mobile app read it). A question already
 * reading a zone opens with its choices; the trash button stops using the zone. The footer: Cancel at the start; the
 * trash button beside Update at the end. builder.js calls window.pcZoneChoices(creator, zones) once the Creator exists.
 */
(function () {
  /** Question types whose choices can come from a link. */
  const CHOICE_TYPES = ["dropdown", "tagbox", "radiogroup", "checkbox"];

  window.pcZoneChoices = function (creator, zones) {
    const { Model, settings, propertyGridCss, setSurveyJSONForPropertyGrid } = window.surveyjs;

    /** What the question's choices link says, when it points at one of the zones. */
    function current(question) {
      const url = question.choicesByUrl?.url;
      if (!url) return null;
      let parsed;
      try {
        parsed = new URL(url, location.origin);
      } catch {
        return null;
      }
      const base = `${parsed.origin}${parsed.pathname}`;
      const index = zones.findIndex((item) => item.url === base || item.legacyUrl === base);
      if (index < 0) return null;
      const param = (name) => parsed.searchParams.get(name) || undefined;
      const search = param("search") || "";
      return {
        zone: String(index),
        sheet: param("sheet"),
        distinct: param("distinct"),
        value: question.choicesByUrl.valueName || undefined,
        label: question.choicesByUrl.titleName || undefined,
        answer: /^\{(.+)\}$/.test(search) ? search.slice(1, -1) : undefined,
        column: param("column"),
        sortBy: param("sort_by"),
        order: param("sort_order"),
        limit: param("limit") ? Number(param("limit")) : undefined,
      };
    }

    /**
     * The dialog's survey, laid out like legacy's data link modal: the zone; the sheet beside unique values; the saved
     * value beside the shown label; the answer to match beside its column; then sorting, order and a row limit.
     */
    function settingsSurvey(question) {
      const others = creator.survey
        .getAllQuestions()
        .filter((item) => item !== question)
        .map((item) => ({ value: item.name, text: item.title && item.title !== item.name ? `${item.title} (${item.name})` : item.name }));
      const dropdown = (name, title, extra = {}) => ({ type: "dropdown", name, title, allowClear: false, choices: [], ...extra });

      const json = zones.length
        ? {
            elements: [
              dropdown("zone", pc.t("Zone"), { isRequired: true, placeholder: pc.t("Choose a zone"), choices: zones.map((item, index) => ({ value: String(index), text: item.name })) }),
              // the rest wait for a zone (and its sheet) to pick from
              dropdown("sheet", pc.t("Sheet"), { isRequired: true, placeholder: pc.t("Choose a sheet"), enableIf: "{zone} notempty" }),
              dropdown("distinct", pc.t("Unique values of"), { allowClear: true, placeholder: pc.t("Every row"), startWithNewLine: false, enableIf: "{sheet} notempty", description: pc.t("Lists each value of a column once.") }),
              dropdown("value", pc.t("Saved value"), { isRequired: true, placeholder: pc.t("Choose a column"), visibleIf: "{distinct} empty", enableIf: "{sheet} notempty", description: pc.t("The column saved as the answer.") }),
              dropdown("label", pc.t("Shown label"), { isRequired: true, placeholder: pc.t("Choose a column"), visibleIf: "{distinct} empty", enableIf: "{sheet} notempty", startWithNewLine: false, description: pc.t("The column respondents see.") }),
              dropdown("answer", pc.t("Match the answer to"), { allowClear: true, placeholder: pc.t("No filter"), choices: others, enableIf: "{sheet} notempty", description: pc.t("Only rows containing that answer.") }),
              dropdown("column", pc.t("In column"), { allowClear: true, placeholder: pc.t("Any column"), startWithNewLine: false, enableIf: "{answer} notempty" }),
              dropdown("sortBy", pc.t("Sort by"), { allowClear: true, placeholder: pc.t("No sorting"), enableIf: "{sheet} notempty" }),
              dropdown("order", pc.t("Order"), {
                startWithNewLine: false,
                defaultValue: "asc",
                enableIf: "{sortBy} notempty",
                choices: [
                  { value: "asc", text: pc.t("Ascending") },
                  { value: "desc", text: pc.t("Descending") },
                ],
              }),
              { type: "text", name: "limit", title: pc.t("Limit"), inputType: "number", min: 1, step: 1, placeholder: pc.t("All rows"), startWithNewLine: false, enableIf: "{sheet} notempty" },
            ],
          }
        : { elements: [{ type: "html", name: "empty", html: `<p>${pc.escapeHtml(pc.t("No zone has a public link yet. Make one in Zones, then come back."))}</p>` }] };
      setSurveyJSONForPropertyGrid(json, true, false);

      const survey = new Model(json);
      survey.css = propertyGridCss;
      // sized by its fields, not stretched to a container: in a dialog that would leave it no height
      survey.fitToContainer = false;
      survey.questionDescriptionLocation = "underInput";
      survey.questionErrorLocation = "bottom";
      survey.checkErrorsMode = "onComplete";

      const zone = () => zones[Number(survey.getValue("zone"))] ?? null;
      const sheet = () => zone()?.sheets.find((item) => item.name === survey.getValue("sheet")) ?? null;
      const choose = (name, options, chosen) => {
        survey.getQuestionByName(name).choices = options;
        const values = options.map((item) => item.value ?? item);
        survey.setValue(name, values.includes(chosen) ? chosen : undefined);
      };

      /** The sheets of the chosen zone. */
      const showSheets = (chosen) => choose("sheet", (zone()?.sheets || []).map((item) => item.name), chosen ?? zone()?.sheets[0]?.name);
      /** The chosen sheet's columns, wherever a column is picked. */
      const showColumns = (chosen = {}) => {
        const columns = sheet()?.columns || [];
        choose("distinct", columns, chosen.distinct);
        choose("value", columns, chosen.value ?? columns[0]);
        choose("label", columns, chosen.label ?? columns[1] ?? columns[0]);
        choose("column", columns, chosen.column);
        choose("sortBy", columns, chosen.sortBy);
      };

      survey.onValueChanged.add((_, options) => {
        if (options.name === "zone") {
          showSheets();
          showColumns();
        }
        if (options.name === "sheet") showColumns();
      });

      // a question already reading a zone opens on its settings; one that isn't opens blank (picking a zone then fills
      // in its first sheet and columns)
      const now = current(question);
      if (zones.length && now) {
        survey.setValue("zone", now.zone);
        showSheets(now.sheet);
        showColumns(now);
        if (now.answer) survey.setValue("answer", now.answer);
        if (now.order) survey.setValue("order", now.order);
        if (now.limit) survey.setValue("limit", now.limit);
      }

      return { survey, zone, sheet };
    }

    /** The choices link for what the dialog says. */
    function linkFor(survey, zone, sheet) {
      const params = [`sheet=${encodeURIComponent(sheet.name)}`];
      const add = (name, value) => value && params.push(`${name}=${encodeURIComponent(value)}`);
      const answer = survey.getValue("answer");
      // the {question} placeholder stays as it is: the form fills it with that answer
      if (answer) {
        params.push(`search={${answer}}`);
        add("column", survey.getValue("column"));
      }
      if (survey.getValue("sortBy")) {
        add("sort_by", survey.getValue("sortBy"));
        add("sort_order", survey.getValue("order") || "asc");
      }
      const limit = Math.floor(Number(survey.getValue("limit")));
      if (limit > 0) add("limit", String(limit));
      add("distinct", survey.getValue("distinct"));
      return `${zone.url}?${params.join("&")}`;
    }

    /** Opens the dialog for a question. */
    function open(question) {
      const { survey, zone, sheet } = settingsSurvey(question);
      const linked = !!current(question);

      const popup = settings.showDialog(
        {
          componentName: "survey",
          data: { survey, model: survey },
          title: pc.t("Choices from a zone"),
          cssClass: "svc-property-editor svc-creator-popup pc-zone-choices",
          displayMode: creator.isMobileView ? "overlay" : "popup",
          // no field takes focus on opening: it landed on a disabled one
          isFocusedContent: false,
          showCloseButton: true,
          onApply: () => {
            if (!zones.length || survey.hasErrors(true)) return false;
            const distinct = survey.getValue("distinct");
            question.choicesByUrl.url = linkFor(survey, zone(), sheet());
            // unique values come back as {values: [...]}: plain text, each its own value and label
            question.choicesByUrl.path = distinct ? "values" : "";
            question.choicesByUrl.valueName = distinct ? "" : survey.getValue("value");
            question.choicesByUrl.titleName = distinct ? "" : survey.getValue("label");
            return true;
          },
          onCancel: () => true,
        },
        creator.rootElement,
      );

      const toolbar = popup.footerToolbar;
      const apply = toolbar.getActionById("apply");
      apply.title = pc.t("Update");
      apply.visible = zones.length > 0;
      // the trash button sits just before Update, while the question reads a zone
      const unlink = toolbar.addAction({
        id: "zone-unlink",
        iconName: "icon-delete",
        iconSize: 20,
        title: pc.t("Stop using the zone"),
        showTitle: false,
        visible: linked,
        innerCss: "pc-zone-choices-unlink",
        action: () => {
          question.choicesByUrl.url = "";
          question.choicesByUrl.path = "";
          question.choicesByUrl.valueName = "";
          question.choicesByUrl.titleName = "";
          popup.model.hide();
        },
      });
      toolbar.actions.splice(toolbar.actions.indexOf(unlink), 1);
      toolbar.actions.splice(toolbar.actions.indexOf(apply), 0, unlink);
    }

    // the toolbar button on choice questions
    creator.onElementGetActions.add((_, options) => {
      if (!CHOICE_TYPES.includes(options.element.getType?.())) return;
      options.actions.unshift({
        id: "zone-choices",
        title: pc.t("Choices from a zone"),
        iconName: "icon-pg-data-24x24",
        visibleIndex: 5,
        action: () => open(options.element),
      });
    });
  };
})();
