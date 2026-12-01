/**
 * A form in several languages (translated in the builder's Translation tab): which languages it has, what each is called
 * in itself, which one a respondent sees first, and SurveyJS's own texts (buttons, required messages) in it, loaded only
 * when that language is picked (survey-core's packs, named by language rather than by code, hence CODE_FILES). A form's
 * untranslated texts are in SurveyJS's default language (English unless set); a form can also say which language it
 * opens in (its "locale").
 *   const languages = formLanguages(survey);          // [{code: "en", name: "English"}, {code: "sw", name: "Kiswahili"}]
 *   await useLanguage(survey, firstLanguage(survey, languages));
 */
import { surveyLocalization } from "survey-core";

/** survey-core's language packs by their code (each pack registers its texts under that code). */
const CODE_FILES = {
  ar: "arabic", eu: "basque", bg: "bulgarian", mm: "burmese", ca: "catalan", hr: "croatian", cs: "czech", da: "danish",
  nl: "dutch", en: "english", et: "estonian", fi: "finnish", fr: "french", ka: "georgian", de: "german", el: "greek",
  ht: "haitian-creole", he: "hebrew", hi: "hindi", hu: "hungarian", is: "icelandic", id: "indonesian", it: "italian",
  ja: "japanese", kk: "kazakh", ko: "korean", lv: "latvian", lt: "lithuanian", mk: "macedonian", ms: "malay",
  "nl-BE": "nl-BE", no: "norwegian", fa: "persian", fil: "philippines", pl: "polish", "pt-br": "portuguese-br",
  pt: "portuguese", ro: "romanian", ru: "russian", sr: "serbian", "zh-cn": "simplified-chinese", sk: "slovak",
  sl: "slovenian", es: "spanish", sw: "swahili", sv: "swedish", tg: "tajik", tel: "telugu", th: "thai",
  "zh-tw": "traditional-chinese", tr: "turkish", uk: "ukrainian", ur: "urdu", vi: "vietnamese", cy: "welsh",
};

/** Languages written right to left: the page turns round for them. */
const RTL = ["ar", "he", "fa", "ur"];

/** The packs, each its own small file, fetched when first needed. */
const packs = import.meta.glob("/node_modules/survey-core/fesm/i18n/*.mjs");

/** The language a form's untranslated texts are in. */
const defaultCode = () => surveyLocalization.defaultLocale || "en";

/** A language's name in itself ("Kiswahili", "français"), or its code when the browser doesn't know it. */
function nameOf(code) {
  try {
    const name = new Intl.DisplayNames([code], { type: "language" }).of(code);
    return name ? name.charAt(0).toLocaleUpperCase(code) + name.slice(1) : code;
  } catch {
    return code;
  }
}

/**
 * The form's languages: its default first, then those it's translated into.
 *
 * @returns {Array<{code: string, name: string}>}
 */
export function formLanguages(survey) {
  const fallback = defaultCode();
  const codes = [fallback, ...survey.getUsedLocales().filter((code) => code && code !== "default")];
  return [...new Set(codes)].map((code) => ({ code, name: nameOf(code) }));
}

/**
 * The language a respondent sees first: ?lang=, else the first of their browser's languages the form has, else the one
 * the form opens in, else its default.
 */
export function firstLanguage(survey, languages) {
  const codes = languages.map((language) => language.code.toLowerCase());
  const pick = (wanted) => {
    const code = String(wanted || "").toLowerCase();
    if (codes.includes(code)) return languages[codes.indexOf(code)].code;
    const base = code.split("-")[0];
    return base && codes.includes(base) ? languages[codes.indexOf(base)].code : null;
  };
  const asked = new URL(location.href).searchParams.get("lang");
  return pick(asked) || (navigator.languages || [navigator.language]).map(pick).find(Boolean) || pick(survey.locale) || languages[0]?.code || defaultCode();
}

/** Shows the survey in a language: SurveyJS's own texts loaded first, the page's direction and language following it. */
export async function useLanguage(survey, code) {
  const file = CODE_FILES[code] || CODE_FILES[code.split("-")[0]];
  const load = file && packs[`/node_modules/survey-core/fesm/i18n/${file}.mjs`];
  if (load && code !== "en") {
    try {
      await load();
    } catch {
      // SurveyJS's own texts stay in English; the form's translations still show
    }
  }
  survey.locale = code === defaultCode() ? "" : code;
  document.documentElement.lang = code;
  document.documentElement.dir = RTL.includes(code.split("-")[0]) ? "rtl" : "ltr";
}
