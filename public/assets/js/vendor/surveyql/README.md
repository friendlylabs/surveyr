# SurveyQL (query core)

`surveyql.min.js` is the browser build of SurveyQL's query engine only: no `draw`/`save`, no chart libraries, no I/O.
It exposes `window.SurveyQL` and needs `window.Survey` (survey-core) set before it loads; `resources/js/report.js`
does both.

Used by the reports for inline `query:{…}` answers (`app/Support/Reports/Queries.php`).

Built from the surveyQL repo (base commit `b66f217`, plus `src/embed`):

    npm run build
    cp dist/embed/surveyql.global.js <forms>/public/assets/js/vendor/surveyql/surveyql.min.js
