/**
 * The form builder (app/forms/build): mounts the SurveyJS Creator (window.surveyjs, <x-surveyjs entry="creator">) on
 * #formBuilder with the form from #formBuilderConfig, and autosaves.
 *   - Each save sends the revision it started from; the server refuses (409) when someone else saved in between, and
 *     saving stops until the page is reloaded, so nobody's changes are lost silently.
 *   - The head's status reads Saved / Saving… / Unsaved changes / Not saved; a save that fails on the connection or
 *     the server is tried again on its own (after 2, 5, 10 and 30 s, then every minute, and at once when the browser
 *     is back online), and leaving with unsaved changes asks first.
 *   - The Creator follows the app's light / dark theme and brand colour.
 */
(function () {
  const host = document.getElementById("formBuilder");
  const configEl = document.getElementById("formBuilderConfig");
  if (!host || !configEl || !window.surveyjs?.SurveyCreator) return;

  const config = JSON.parse(configEl.textContent);
  const status = document.querySelector("[data-pc-save-status]");
  const statusText = status?.querySelector("[data-pc-save-text]");
  let revision = config.revision;
  let conflict = false;
  let dirty = false;

  const labels = {
    saved: pc.t("Saved"),
    saving: pc.t("Saving…"),
    unsaved: pc.t("Unsaved changes"),
    error: pc.t("Not saved"),
    conflict: pc.t("Changed elsewhere"),
  };

  /** Shows the save state in the page head. */
  function setStatus(state) {
    if (!status) return;
    status.dataset.state = state;
    statusText.textContent = labels[state];
  }

  /**
   * Tries a failed save again: after 2, 5, 10 and 30 seconds, then every minute, and at once when the browser comes
   * back online. `failures` counts the failures in a row (the first one tells the user; the rest only keep the status).
   */
  function retrying(run) {
    const delays = [2000, 5000, 10000, 30000, 60000];
    let timer = null;
    const retry = {
      failures: 0,
      schedule() {
        clearTimeout(timer);
        timer = setTimeout(fire, delays[Math.min(retry.failures++, delays.length - 1)]);
      },
      reset() {
        retry.failures = 0;
        clearTimeout(timer);
        timer = null;
      },
    };
    function fire() {
      clearTimeout(timer);
      timer = null;
      run();
    }
    window.addEventListener("online", () => timer && fire());
    return retry;
  }

  /** The form's theme choices (forms.theme); set up first, as the Creator reads them while it's built. */
  let theme = surveyjs.normaliseTheme(config.theme);

  /**
   * The Theme category in the survey's settings (property grid), drawn by the Creator's own editors; it reads and
   * changes `theme`, and is registered before the Creator exists.
   */
  const themeLabels = Object.fromEntries(["Theme", "Style", "Layout", "Palette", "Brand colour", "Mode", "Font", "Background image", "Background opacity (%)", "Page colour", "Image placement", "Cover", "Left half", "Right half",
    "Classic", "Brutalist", "Soft", "Minimal", "Editorial", "Panels", "Panelless", "Custom colour", "Light", "Dark", "Nunito Sans", "System", "Serif", "Mono",
    "Header", "Basic", "Advanced", "Header width", "Form width", "Full width", "Header height (px, 0 fits the content)", "Logo position",
    "Logo vertical position", "Title position", "Title vertical position", "Left", "Center", "Right", "Top", "Middle", "Bottom",
    "Header background", "None", "Accent", "Custom", "Header colour", "Header image", "Header image opacity (%)"]
    .map((text) => [text, pc.t(text)]));
  surveyjs.addThemeCategory({ labels: themeLabels, get: () => theme, set: (key, value) => chooseTheme(key, value) });
  const imageMapCategory = surveyjs.addImageMapCategory({ upload: (file) => upload(file) });

  const creator = new surveyjs.SurveyCreator({
    showLogicTab: true,
    showJSONEditorTab: true,
    showTranslationTab: true,
    showThemeTab: false,
    showCreatorThemeSettings: false,
    autoSaveEnabled: true,
  });
  creator.autoSaveDelay = 800;
  creator.JSON = config.content;

  /** A choice question's toolbar offers choices from a zone (pages/zone-choices.js). */
  window.pcZoneChoices?.(creator, config.zones || []);

  /**
   * The Creator in the app's current theme, in the app's colours: its toolbars and panels on the sheet colour, the
   * canvas behind the form on the page background, the brand colour for its accents, and the border colour around its
   * light buttons in place of their faint shadow, which left them white on white.
   */
  function applyTheme() {
    const dark = document.documentElement.dataset.pcTheme === "dark";
    const base = dark ? surveyjs.creatorThemes.DefaultDark : surveyjs.creatorThemes.DefaultLight;
    const styles = getComputedStyle(document.documentElement);
    const token = (name) => styles.getPropertyValue(name).trim();
    const sheet = token("--color-pc-sheet");
    const canvas = token("--color-pc-bg");
    const brand = token("--color-pc-brand");
    const border = token("--color-pc-border");
    creator.applyCreatorTheme({
      ...base,
      cssVariables: {
        ...base.cssVariables,
        ...(brand ? { "--sjs2-color-project-brand-600": brand } : {}),
        ...(sheet ? { "--sjs2-color-bg-basic-primary": sheet } : {}),
        ...(canvas ? { "--sjs2-color-utility-surface-designer": canvas, "--sjs2-color-utility-surface-survey": canvas } : {}),
        ...(border
          ? {
              "--ctr-button-shadow-offset-y": "0px",
              "--ctr-button-shadow-blur": "0px",
              "--ctr-button-shadow-spread": "1px",
              "--ctr-button-shadow-color": border,
            }
          : {}),
      },
    });
  }
  applyTheme();
  document.addEventListener("pc:theme", applyTheme);

  /**
   * The Preview tab shows the form as respondents see it, header included, and keeps any file, signature or recording
   * in this browser tab only.
   */
  creator.onSurveyInstanceCreated.add((_, options) => {
    if (options.area === "designer-tab") designerHeader();
    if (options.area !== "preview-tab") return;
    surveyjs.decorateSurvey(options.survey, theme, { question: pc.t("Question"), enter: pc.t("or press Enter ↵") });
    surveyjs.previewUploads(options.survey);
  });

  /**
   * The settings pane stays on the Preview tab: the Designer's property grid (and its category strip) is shown again
   * when the Preview opens, as the Designer hides it on leaving. The Preview draws the form once, so a change made in
   * the pane redraws it (refreshPreview). With Copilot open (pages/assistant.js) it stays the side panel's page on the
   * Preview too, so the two never show at once; the strip still shows, to leave it for a settings category.
   */
  creator.onActiveTabChanged.add((_, options) => {
    if (options.tabName !== "preview") return;
    const designer = creator.getPlugin("designer");
    if (!designer?.propertyGridTab) return;
    if (creator.sidebar?.activePage === "surveyr-copilot") {
      designer.updateTabControl();
      return;
    }
    designer.propertyGridTab.visible = true;
    designer.updateTabControl();
    designer.setPropertyGridIsActivePage();
  });

  /** Redraws the Preview with the form and theme as they are now, a moment after the last change. */
  const refreshPreview = pc.debounce(() => {
    if (creator.activeTab === "preview") creator.getPlugin("preview")?.update();
  }, 400);

  /**
   * A change redraws the Preview and marks the form unsaved; the Designer's header follows "Make the title and
   * description visible" as it's ticked.
   */
  creator.onModified.add((_, options) => {
    refreshPreview();
    if (options?.name === "showTitle") designerHeader();
    if (conflict) return;
    dirty = true;
    setStatus("unsaved");
  });

  const surveyRetry = retrying(() => dirty && !conflict && creator.saveSurvey());

  /** Saves the form; offline or on a server error it's tried again on its own (a change in between saves sooner). */
  creator.saveSurveyFunc = async (saveNo, callback) => {
    if (conflict) {
      callback(saveNo, false);
      return;
    }
    setStatus("saving");

    try {
      const response = await fetch(config.saveUrl, {
        method: "POST",
        headers: {
          Accept: "application/json",
          "Content-Type": "application/json",
          "X-Requested-With": "XMLHttpRequest",
          "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]')?.content || "",
        },
        body: JSON.stringify({ content: creator.JSON, revision }),
      });
      const data = await response.json().catch(() => ({}));

      if (response.status === 409) {
        conflict = true;
        setStatus("conflict");
        callback(saveNo, false);
        pcDialog
          .confirm({
            title: pc.t("This form changed elsewhere"),
            text: data.message || "",
            icon: "warning",
            confirmButtonText: pc.t("Reload"),
          })
          .then(({ isConfirmed }) => {
            if (isConfirmed) {
              dirty = false;
              location.reload();
            }
          });
        return;
      }

      if (response.status === 419) {
        setStatus("error");
        toast.error({ message: pc.t("Your session expired. Reload the page and try again.") });
        callback(saveNo, false);
        return;
      }
      if (!response.ok || !data.success) throw new Error(data.message || "save");

      revision = data.revision;
      dirty = false;
      surveyRetry.reset();
      setStatus("saved");
      if (data.title) {
        const heading = document.querySelector(".pc-page-title");
        if (heading) heading.textContent = data.title;
      }
      callback(saveNo, true);
    } catch (err) {
      setStatus("error");
      if (!surveyRetry.failures) toast.error({ message: pc.t("Couldn't save the form. It will be tried again; keep this page open.") });
      surveyRetry.schedule();
      callback(saveNo, false);
    }
  };

  /** Leaving with changes that haven't reached the server asks first. */
  window.addEventListener("beforeunload", (e) => {
    if (dirty || themePending || status?.dataset.state === "saving") {
      e.preventDefault();
      e.returnValue = "";
    }
  });

  /** Posts a request with the app's headers; resolves to [response, body]. */
  async function post(url, body) {
    const isForm = body instanceof FormData;
    const response = await fetch(url, {
      method: "POST",
      headers: {
        Accept: "application/json",
        ...(isForm ? {} : { "Content-Type": "application/json" }),
        "X-Requested-With": "XMLHttpRequest",
        "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]')?.content || "",
      },
      body: isForm ? body : JSON.stringify(body),
    });
    return [response, await response.json().catch(() => ({}))];
  }

  /** Uploads one image for the form; resolves to its URL. */
  async function upload(file) {
    const body = new FormData();
    body.append("file", file);
    const [response, data] = await post(config.assetUrl, body);
    if (!response.ok || !data.url) throw new Error(data.errors?.file?.[0] || data.message || pc.t("Couldn't upload the image."));
    return data.url;
  }

  /**
   * An Image map's picture and parts are drawn in its hotspot editor, the Image map category of its settings
   * (resources/js/surveyjs/image-map/panel.js): opened from its toolbar button, and as soon as one is added.
   */
  const editImageMap = (question) => imageMapCategory.open(creator, question);
  creator.onElementGetActions.add((_, options) => {
    if (options.element.getType?.() !== "hotspot") return;
    options.actions.unshift({
      id: "image-map",
      title: pc.t("Edit image map"),
      iconName: "icon-hotspot",
      visibleIndex: 5,
      action: () => editImageMap(options.element),
    });
  });
  creator.onQuestionAdded.add((_, options) => {
    if (options.question.getType() === "hotspot" && !options.question.imageLink) editImageMap(options.question);
  });

  /** Images (logo, pictures in questions) go to the server instead of into the form as text. */
  creator.onUploadFile.add(async (_, options) => {
    try {
      const url = await upload(options.files[0]);
      options.callback("success", url);
    } catch (err) {
      toast.error({ message: err.message });
      options.callback("error");
    }
  });

  /*
  |--------------------------------------------------------------------------
  | Theme
  |--------------------------------------------------------------------------
  |
  | Style, layout, palette (or a custom colour), mode, font and a background image (resources/js/surveyjs/theme.js),
  | chosen in the Theme category. Each change applies to the Creator at once (its Preview tab shows the form in it)
  | and saves a moment later.
  |
  */

  /**
   * Applies the theme to the Creator; its Preview tab shows the form in it. The Designer keeps its editing look but
   * lays its header out as the theme arranges it (designerHeader).
   */
  function applyFormTheme() {
    creator.theme = surveyjs.buildTheme(theme);
    refreshPreview();
    designerHeader();
  }

  /**
   * The Designer's header, arranged as the advanced header will be: where the logo and the title go, its height and
   * background, as variables on the builder that app.css (.pc-builder[data-header="advanced"]) lays the header out
   * with. Nothing is written into the form. The Designer's header is hidden when the title isn't shown. Each vertical
   * position has two rows, the logo's over the title's, so the two stack when they share a cell (and sit side by side
   * when only the column differs).
   */
  function designerHeader() {
    const advanced = theme.headerView === "advanced";
    host.dataset.header = advanced ? "advanced" : "basic";
    host.toggleAttribute("data-header-hidden", creator.survey?.showTitle === false);
    if (!advanced) return;

    const column = { left: 1, center: 2, right: 3 };
    const row = { top: 1, middle: 3, bottom: 5 };
    const sameCell = theme.headerLogoX === theme.headerTitleX && theme.headerLogoY === theme.headerTitleY;
    const vars = {
      "--pc-header-logo-column": column[theme.headerLogoX],
      "--pc-header-logo-row": row[theme.headerLogoY],
      "--pc-header-logo-justify": { left: "start", center: "center", right: "end" }[theme.headerLogoX],
      "--pc-header-title-column": column[theme.headerTitleX],
      "--pc-header-title-row": row[theme.headerTitleY] + (sameCell ? 1 : 0),
      "--pc-header-title-justify": { left: "start", center: "center", right: "end" }[theme.headerTitleX],
      "--pc-header-title-align": theme.headerTitleX,
      "--pc-header-height": theme.headerHeight ? `${theme.headerHeight}px` : "auto",
      "--pc-header-background": creator.theme?.cssVariables?.["--sjs-header-backcolor"] || "transparent",
      "--pc-header-image": theme.headerImage ? `url("${encodeURI(theme.headerImage)}")` : "none",
      "--pc-header-image-opacity": theme.headerImage ? theme.headerImageOpacity / 100 : 1,
    };
    Object.entries(vars).forEach(([name, value]) => host.style.setProperty(name, String(value)));
  }
  applyFormTheme();

  /**
   * A theme waiting to be saved counts as unsaved (the beforeunload guard asks first); one save runs at a time and a
   * change made during it saves again after, so an older theme can never land after a newer one. The wait only
   * gathers keystrokes into one request: the theme is applied at once and kept here until a save gets through.
   */
  let themePending = false;
  let themeSaving = false;
  const storeThemeSoon = pc.debounce(storeTheme, 500);
  const themeRetry = retrying(() => themePending && storeTheme());
  function saveTheme() {
    themePending = true;
    setStatus("unsaved");
    storeThemeSoon();
  }

  /**
   * Saves the theme. A refusal (a choice it won't take) or an ended session isn't sent again; offline or on a server
   * error it's kept as unsaved and tried again on its own. An image copied from another form comes back at its new
   * address, taken on unless it was changed meanwhile. A change made during the save goes after it (a failed one
   * waits for its retry).
   */
  async function storeTheme() {
    if (themeSaving) return;
    themeSaving = true;
    themePending = false;
    setStatus("saving");
    try {
      const sent = theme;
      const [response, data] = await post(config.themeUrl, sent);
      if (response.status === 422 || response.status === 419) {
        themeRetry.reset();
        setStatus("error");
        toast.error({ message: response.status === 419 ? pc.t("Your session expired. Reload the page and try again.") : Object.values(data.errors || {})[0]?.[0] || data.message || pc.t("Couldn't save the theme. Try again.") });
        return;
      }
      if (!response.ok) throw new Error("theme");
      themeRetry.reset();
      const adopted = ["backgroundImage", "headerImage"].filter((key) => data.theme && data.theme[key] !== sent[key] && theme[key] === sent[key]);
      if (adopted.length) {
        theme = surveyjs.normaliseTheme({ ...theme, ...Object.fromEntries(adopted.map((key) => [key, data.theme[key]])) });
        applyFormTheme();
      }
      setStatus(dirty || themePending ? "unsaved" : "saved");
    } catch (err) {
      themePending = true;
      setStatus("error");
      if (!themeRetry.failures) toast.error({ message: pc.t("Couldn't save the theme. It will be tried again; keep this page open.") });
      themeRetry.schedule();
    } finally {
      themeSaving = false;
      if (themePending && !themeRetry.failures) storeTheme();
    }
  }

  /**
   * Changes one choice (a custom palette starts from the brand green, a custom header from white), applies it and
   * saves.
   */
  function chooseTheme(key, value) {
    const next = { ...theme, [key]: value };
    if (key === "palette" && value === "custom" && !next.color) next.color = "#19b394";
    if (key === "headerBackground" && value === "custom" && !next.headerColor) next.headerColor = "#ffffff";
    theme = surveyjs.normaliseTheme(next);
    applyFormTheme();
    saveTheme();
  }

  /**
   * Puts a whole theme on the form (theme.json in the Code tab): applied at once and saved, and returns
   * what couldn't be used, each as { text, key }: keys a theme doesn't have, and values it doesn't take (they fall
   * back). Images uploaded to another form are kept: the save copies them into this form (FormTheme::adoptImages) and
   * the theme takes the copies' addresses (storeTheme).
   */
  function useTheme(choices) {
    const known = Object.keys(theme);
    const next = surveyjs.normaliseTheme(choices);
    const same = (a, b) => String(a).toLowerCase() === String(b).toLowerCase();
    const problems = [
      ...Object.keys(choices).filter((key) => !known.includes(key)).map((key) => ({ key, text: pc.t("\":key\" isn't a theme setting.", { key }) })),
      ...known
        .filter((key) => choices[key] != null && next[key] != null && !same(choices[key], next[key]))
        .map((key) => ({ key, text: pc.t("\":key\" can't be :value; it stays :fallback.", { key, value: JSON.stringify(choices[key]), fallback: JSON.stringify(next[key]) }) })),
    ];
    theme = next;
    applyFormTheme();
    creator.designerPropertyGrid?.refresh();
    saveTheme();
    return problems;
  }

  /** The Code tab (resources/js/surveyjs/json-editor.js) shows and edits the theme as theme.json. */
  surveyjs.configureJsonEditor({
    theme: {
      get: () => theme,
      set: useTheme,
    },
  });

  /**
   * The Creator assistant (pages/assistant.js), while an admin has it on: it applies its edits through the Creator and
   * its theme through useTheme, and uploads attached images like the Creator's own.
   */
  window.pcAssistant?.(creator, { url: config.assistantUrl, getTheme: () => theme, useTheme, upload });

  surveyjs.renderSurveyCreator(creator, host);
})();
