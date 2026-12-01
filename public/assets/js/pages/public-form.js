/**
 * The public form (public/form): renders the form from #publicFormConfig with the SurveyJS runner in its theme and
 * sends the answers when it's completed. SurveyJS shows "saving…", then its thank-you message or the error; the form's
 * redirect (navigateToUrl, set under Settings › Submission) is followed only once the response is stored.
 * Files go to private storage as they're picked (FormsController@upload): the answer keeps "upload:{hash}", and the
 * preview comes from the short-lived link the upload returned. Signatures are uploaded the same way.
 * A translated form opens in the respondent's language and has a picker at the top corner (resources/js/surveyjs/
 * languages.js).
 */
(function () {
  const host = document.getElementById("publicForm");
  const configEl = document.getElementById("publicFormConfig");
  if (!host || !configEl || !window.surveyjs?.Model) return;

  const config = JSON.parse(configEl.textContent);
  const survey = new surveyjs.Model(config.content);
  survey.applyTheme(surveyjs.buildTheme(config.theme));
  // the style's mark, question count and Enter to go on (resources/js/surveyjs/theme.js)
  surveyjs.decorateSurvey(survey, config.theme, { question: pc.t("Question"), enter: pc.t("or press Enter ↵") });

  // a panelless form is clear so the page embedding it shows through; on a page of its own it paints the page in its
  // theme's colour instead, so it never sits on a background its theme didn't choose
  if (window.self === window.top && document.documentElement.classList.contains("pc-public-clear")) {
    document.documentElement.style.background = surveyjs.pageColour(config.theme);
  }

  // files and signatures are uploaded, never kept in the answer as text (resources/js/surveyjs/uploads.js)
  surveyjs.keepFilesOut(survey);

  const previews = new Map();
  const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || "";

  /** Uploads one file; resolves to SurveyJS's {file, content} or rejects with the reason. */
  async function upload(file) {
    const body = new FormData();
    body.append("file", file);
    const response = await fetch(config.uploadUrl, {
      method: "POST",
      body,
      headers: { Accept: "application/json", "X-Requested-With": "XMLHttpRequest", "X-CSRF-TOKEN": csrf() },
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok || !data.success) {
      throw new Error(data.errors?.file?.[0] || data.message || pc.t("The file couldn't be uploaded."));
    }
    previews.set(data.content, data.preview);
    return { file, content: data.content };
  }

  survey.onUploadFiles.add(async (_, options) => {
    try {
      options.callback(await Promise.all(options.files.map(upload)));
    } catch (err) {
      options.callback([], [err.message]);
    }
  });
  survey.onDownloadFile.add((_, options) => {
    const preview = previews.get(options.content);
    preview ? options.callback("success", preview) : options.callback("error");
  });

  // follow the redirect ourselves, after the response is safely stored
  const redirect = survey.navigateToUrl;
  survey.navigateToUrl = "";
  const startedAt = Date.now();

  survey.onComplete.add(async (sender, options) => {
    options.showSaveInProgress(pc.t("Sending your response…"));
    try {
      const response = await fetch(config.submitUrl, {
        method: "POST",
        headers: {
          Accept: "application/json",
          "Content-Type": "application/json",
          "X-Requested-With": "XMLHttpRequest",
          "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]')?.content || "",
        },
        body: JSON.stringify({
          data: sender.data,
          meta: { locale: sender.locale || config.locale, seconds: Math.round((Date.now() - startedAt) / 1000) },
        }),
      });
      const data = await response.json().catch(() => ({}));
      if (!response.ok || !data.success) throw new Error(data.message || "");

      options.showSaveSuccess(pc.t("Your response has been sent."));
      if (redirect) location.href = redirect;
    } catch (err) {
      options.showSaveError(err.message || pc.t("Your response couldn't be sent. Check your connection and try again."));
    }
  });

  // a translated form opens in the respondent's language (?lang=, their browser's, the form's own) and can be switched
  // with the picker; it's drawn once that language's texts are loaded, and the response records it (meta.locale)
  const languages = surveyjs.formLanguages(survey);
  const picker = document.querySelector("[data-form-language]");
  const select = picker?.querySelector("[data-form-language-select]");
  const first = surveyjs.firstLanguage(survey, languages);
  if (picker && languages.length > 1) {
    select.replaceChildren(...languages.map(({ code, name }) => new Option(name, code, code === first, code === first)));
    select.addEventListener("change", async () => {
      await surveyjs.useLanguage(survey, select.value);
      const url = new URL(location.href);
      url.searchParams.set("lang", select.value);
      history.replaceState(history.state, "", url);
    });
    picker.hidden = false;
  }
  surveyjs.useLanguage(survey, first).finally(() => surveyjs.renderSurvey(survey, host));
})();
