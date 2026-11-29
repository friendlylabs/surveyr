<p align="center">
  <img src="public/assets/img/logo.svg" alt="Surveyr" width="240" />
</p>

# Surveyr

Surveyr is an open-source platform for building forms and making sense of what they collect, surveys,
questionnaires, inspections, registrations and field data. Build a form, share its link, then filter, flag, chart and
report on the responses, all in one place you host yourself.

## Features

- **Form builder.** Drag-and-drop questions, conditional logic, validation, themes and multi-page forms, built on
  SurveyJS Creator. Location questions with a map, file uploads and voice recordings included.
- **Workspaces and spaces.** Group forms into spaces and decide who can view, edit or manage them; share a single
  form with anyone in the workspace.
- **Responses.** Search, filter and save views of them, flag them for review with your own flag sets, archive them,
  and export them to Excel with their attachments.
- **Visualize.** Charts for every question, grouped and cross-tab charts, and maps, arranged on tabs of your own.
- **Reports.** Written documents that mix text and live charts across one or more forms, with live numbers
  (SurveyQL) in the text. Edit a draft, publish it, and share a public link.
- **Zones.** Shared data sheets (villages, schools, products …) that forms read their choices from, edited like a
  spreadsheet.
- **Webhooks.** Send every new response to another system, with a log of each delivery and resending of failures.
- **Accounts.** Two-factor authentication, passkeys, email sign-in links, session management, roles and
  invitation-only sign-up.
- **Your infrastructure.** Keep uploads on the server, Amazon S3 (or any S3-compatible store) or Cloudflare R2; pick
  the map tiles and place search every map uses.
- **Translatable.** Every string goes through Laravel's translations

### Offline collection

[Surveyr Collect](https://github.com/friendlylabs/surveyr-app) collects responses with no connection and syncs them once the device is back online. Get it from the
[Play Store](https://play.google.com/store/apps/details?id=co.surveyr.collect) app currently supports the original Surveyr API, support in this version is on the way.

## Requirements

- PHP 8.3+ with the usual Laravel extensions
- Composer and Node.js 20+ (for dependencies installation)
- MySQL 8+ or MariaDB 10.6+ (SQLite kinda works for trying it out)
- A [SurveyJS developer licence](https://surveyjs.io/licensing) (see [Licence](#licence))

## Getting started

1. Get the code and install everything (this copies `.env.example` to `.env`, makes an app key, runs the migrations
   and builds the assets). This version lives on the
   [`dawn`](https://github.com/friendlylabs/surveyr/tree/dawn) branch until it becomes `main`:

   ```bash
   git clone -b dawn https://github.com/friendlylabs/surveyr.git
   cd surveyr
   composer setup
   ```
2. Fill in `.env`: and otherapplication requirements, like `APP_NAME`, `APP_URL`, the database (`DB_*`), mail (`MAIL_*`) and your
   `SURVEYJS_LICENSE_KEY`. Run `php artisan migrate` again if you changed the database.
3. Create the first admin. The seeder adds the roles and an admin you can sign in with (`admin@admin.com` /
   `password`)

   ```bash
   php artisan migrate:fresh --seed
   ```
4. Run it:

   ```bash
   # to run adevelopment server
   # This starts the app, the queue worker and Vite together.
   composer dev

   # to build your resources use
   npm run build
   ```

### In production

- Serve `public/` from your web server and build the assets with `npm run build`.
- Keep a queue worker running (`php artisan queue:work`): exports, webhooks and emails go through it.
- Run the scheduler every minute (`* * * * * php artisan schedule:run`): it prunes unsent uploads, old exports,
  webhook logs and zones' change history.
- Behind a proxy or load balancer, set `TRUSTED_PROXIES`.

## Configuration

Beyond Laravel's own settings, `.env` takes:

| Variable                           | What it does                                                                         |
| ---------------------------------- | ------------------------------------------------------------------------------------ |
| `SURVEYJS_LICENSE_KEY`           | Your SurveyJS developer licence key. Keep it in `.env`; never commit it.           |
| `SURVEYR_MULTIPLE_WORKSPACES`    | `true` lets people create workspaces of their own; by default everyone shares one. |
| `SURVEYR_WORKSPACE_NAME`         | The shared workspace's name (defaults to `APP_NAME`).                              |
| `SURVEYR_CONFIRM_EMAILS`         | `true` asks new accounts to confirm their email address.                           |
| `SURVEYR_UPLOADS_MAX_KB`         | The largest file respondents can upload, in KB (default 51200, 50 MB).               |
| `SURVEYR_WEBHOOKS_ALLOW_PRIVATE` | `true` lets webhooks call addresses on private networks (off by default).          |
| `SURVEYR_AVATAR_URL`             | Where default avatars come from (`:seed` is replaced per user).                    |

Storage for uploads and the map provider are set in the app, under **Admin › Settings**. Sign-up rules (open,
invitation-only, allowed email domains) are in `config/auth.php`.

## Development

```bash
composer test                 # the test suite (PHPUnit)
vendor/bin/pint               # code style
```

The app is Laravel 13 with Blade, Tailwind CSS 4 and Vite. SurveyJS powers the form builder and the forms
respondents fill in; everything else (charts, reports, zones) is built in-house.

## Contributing

Contributions are welcome. For bug fixes and small improvements, open a pull request; for anything bigger, open an
issue first so we can talk it through.

## Licence

Surveyr is open-source software that builds on proprietary SurveyJS components for building forms and showing them to
respondents. Whatever the use, you need a developer licence from SurveyJS to use those components. See the
[SurveyJS licensing page](https://surveyjs.io/licensing) and the [EULA](https://surveyjs.io/Developer-License-Agreement.pdf).

## Credits

Surveyr is developed and maintained by [Friendly Labs](https://friendlylabs.io/).

- [SurveyJS](https://surveyjs.io): the form builder and form library
- [Laravel](https://laravel.com): the framework
- [Tailwind CSS](https://tailwindcss.com): styling
- [ApexCharts](https://apexcharts.com): charts
- [Leaflet](https://leafletjs.com): maps
- [Font Awesome](https://fontawesome.com): icons

**Disclaimer:** Surveyr isn't affiliated with or endorsed by any of the projects above. Their names and logos are
trademarks of their respective owners.
