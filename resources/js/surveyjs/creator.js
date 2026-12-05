/**
 * The SurveyJS Creator: the form builder. Load it with <x-surveyjs entry="creator" />; page scripts read window.surveyjs.
 *   const creator = new surveyjs.SurveyCreator({ showLogicTab: true });
 *   surveyjs.renderSurveyCreator(creator, document.getElementById("creator"));
 *   creator.applyCreatorTheme(surveyjs.creatorThemes.DefaultDark);
 * The toolbox has the Microphone (microphone.js), Geo Location (geolocation/) and Image map (image-map/) questions;
 * the Image map's parts are drawn in its hotspot editor, a category of its settings (surveyjs.addImageMapCategory).
 * A page's own dialog in the Creator's look: settings.showDialog() with a survey dressed by propertyGridCss.
 * The Code tab (the Creator's JSON Editor) is a small code editor with survey.json and theme.json (json-editor.js).
 * The Creator assistant (Copilot) reads the element types from buildCatalogue() (catalogue.js) and sits in a page of the
 * Creator's side panel (addCopilotPage, copilot.js).
 */
import "./license.js";

/**
 * Every language SurveyJS knows, so the Translation tab can add any of them (the form library loads only the one
 * picked).
 */
import "survey-core/i18n";
import { Model, settings, addIconsToThemeSet, Serializer, JsonObject } from "survey-core";
import { microphoneIcon } from "./microphone.js";
import { geolocationIcon } from "./geolocation/index.js";
import { imageMapIcon } from "./image-map/index.js";
import { addImageMapCategory } from "./image-map/panel.js";
import "./date.js";
import { SurveyCreator, renderSurveyCreator } from "survey-creator-js";
import { QuestionToolbox, editorLocalization, propertyGridCss, setSurveyJSONForPropertyGrid } from "survey-creator-core";
import { t } from "./translate.js";
import { DefaultLight, DefaultDark } from "survey-creator-core/themes";
import { buildTheme, normalise, themeOptions, decorateSurvey } from "./theme.js";
import { addThemeCategory } from "./theme-category.js";
import { configureJsonEditor } from "./json-editor.js";
import { previewUploads } from "./uploads.js";
import { buildCatalogue } from "./catalogue.js";
import { addCopilotPage } from "./copilot.js";
import "survey-core/survey-core.css";
import "survey-creator-core/survey-creator-core.css";

/** The custom questions' toolbox icons, in both of the Creator's icon sets. */
addIconsToThemeSet("v1", { microphone: microphoneIcon, geolocation: geolocationIcon, hotspot: imageMapIcon });
addIconsToThemeSet("v2", { microphone: microphoneIcon, geolocation: geolocationIcon, hotspot: imageMapIcon });

/**
 * Geo Location's capture mode is its subtype, as a text question's input type is: the Creator gives it sub-items in the
 * toolbox and a second dropdown on the question's bar. The Creator only knows text and rating, so it's told here.
 */
const subtypeProperty = QuestionToolbox.getSubTypePropertyName;
QuestionToolbox.getSubTypePropertyName = (type) => (type === "geolocation" ? "mode" : subtypeProperty(type));
editorLocalization.getLocale("").pv.mode = {
  location: t("Location"),
  path: t("Path"),
  shape: t("Shape"),
  multigeometry: t("Multiple shapes"),
};

window.surveyjs = Object.assign(window.surveyjs || {}, {
  Model,
  previewUploads,
  addImageMapCategory,
  SurveyCreator,
  renderSurveyCreator,
  creatorThemes: { DefaultLight, DefaultDark },
  settings,
  propertyGridCss,
  setSurveyJSONForPropertyGrid,
  buildTheme,
  decorateSurvey,
  normaliseTheme: normalise,
  addThemeCategory,
  configureJsonEditor,
  themeOptions,
  buildCatalogue,
  addCopilotPage,
  Serializer,
  JsonObject,
});
