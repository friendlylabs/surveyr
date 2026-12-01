/**
 * A form's preview (app/forms/preview): renders the form from #formPreviewConfig with the SurveyJS runner
 * (<x-surveyjs entry="form">) in the form's own theme (the builder's Theme panel; resources/js/surveyjs/theme.js).
 * Completing it only shows the completed page; nothing is sent anywhere, files and signatures included (they stay in
 * this browser tab: surveyjs.previewUploads).
 */
(function () {
  const host = document.getElementById("formPreview");
  const configEl = document.getElementById("formPreviewConfig");
  if (!host || !configEl || !window.surveyjs?.Model) return;

  const config = JSON.parse(configEl.textContent);
  // drawn as respondents see it, its header (logo, title, description) included
  const survey = new surveyjs.Model(config.content);
  survey.applyTheme(surveyjs.buildTheme(config.theme));
  // the style's mark, question count and Enter to go on (resources/js/surveyjs/theme.js)
  surveyjs.decorateSurvey(survey, config.theme, { question: pc.t("Question"), enter: pc.t("or press Enter ↵") });
  surveyjs.previewUploads(survey);

  surveyjs.renderSurvey(survey, host);
})();
