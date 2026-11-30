/**
 * Files never go into a form's answers as text: file questions, signature pads (and the Microphone question, which
 * uploads on its own) always hand what they hold to the survey's upload handler, which stores it and answers with a
 * reference ("upload:{hash}" on the public form). A preview (the builder's Preview tab, the preview page) has nowhere
 * to store anything, so it keeps each file as a link that lives only in that browser tab (blob:) and is never sent.
 * Page scripts call these through window.surveyjs.
 *   surveyjs.keepFilesOut(survey);    // the public form, a response shown read-only
 *   surveyjs.previewUploads(survey);  // previews
 */

import { Serializer } from "survey-core";

/** Types of question whose files would otherwise be kept in the answer as text. */
const FILE_TYPES = ["file", "signaturepad"];

// "Store file content in JSON result as text" is gone: never offered in the builder, off by default, and taken out of
// a form when it's saved (App\Support\FormSchema)
FILE_TYPES.forEach((type) => {
  const property = Serializer.findProperty(type, "storeDataAsText");
  if (!property) return;
  property.visible = false;
  property.defaultValue = false;
});

/** What the install lets respondents upload: the picker's accept list and the largest file, in bytes. */
function limits() {
  try {
    return JSON.parse(document.querySelector('meta[name="surveyr-uploads"]')?.content || "{}");
  } catch {
    return {};
  }
}

/**
 * Makes every file question and signature pad upload instead of keeping its file as text (dynamic panels' too). A file
 * question without its own accepted types or size limit takes the install's, so the picker offers only what the server
 * takes; one with its own keeps them (the server's limits still apply).
 */
export function keepFilesOut(survey) {
  const { accept, maxBytes } = limits();
  const upload = (question) => {
    if (!FILE_TYPES.includes(question.getType())) return;
    question.storeDataAsText = false;
    if (question.getType() !== "file") return;
    if (accept && !question.acceptedTypes) question.acceptedTypes = accept;
    if (maxBytes && (!question.maxSize || question.maxSize > maxBytes)) question.maxSize = maxBytes;
  };
  survey.getAllQuestions(true).forEach((question) => {
    upload(question);
    if (question.getType() === "paneldynamic") question.template.questions.forEach(upload);
  });
  survey.onDynamicPanelAdded.add((_, options) => options.panel?.questions.forEach(upload));
}

/** A preview's uploads: kept as links in this browser tab only, shown back from them. */
export function previewUploads(survey) {
  keepFilesOut(survey);
  survey.onUploadFiles.add((_, options) => {
    options.callback(options.files.map((file) => ({ file, content: URL.createObjectURL(file) })));
  });
  survey.onDownloadFile.add((_, options) => options.callback("success", options.content));
}
