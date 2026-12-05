/**
 * The SurveyJS form library: renders a form for respondents (public runner, previews, a submission shown read-only).
 * Load it with <x-surveyjs entry="form" />; page scripts read window.surveyjs. It includes the Microphone and Geo Location questions,
 * and draws date and time answers in the app's picker (date.js).
 *   const survey = new surveyjs.Model(json);
 *   surveyjs.renderSurvey(survey, document.getElementById("survey"));
 *   survey.applyTheme(surveyjs.themes.DefaultDark);
 */
import "./license.js";
import "./microphone.js";
import "./geolocation/index.js";
import "./image-map/index.js";
import "./date.js";
import { Model } from "survey-core";
import { renderSurvey } from "survey-js-ui";
import { DefaultLight, DefaultDark } from "survey-core/themes";
import { buildTheme, pageColour, decorateSurvey } from "./theme.js";
import { keepFilesOut, previewUploads } from "./uploads.js";
import { firstLanguage, formLanguages, useLanguage } from "./languages.js";
import "survey-core/survey-core.css";

window.surveyjs = Object.assign(window.surveyjs || {}, { Model, renderSurvey, themes: { DefaultLight, DefaultDark }, buildTheme, pageColour, decorateSurvey, keepFilesOut, previewUploads, formLanguages, firstLanguage, useLanguage });
