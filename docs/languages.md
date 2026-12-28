# Languages

## Source language

English is the source of all texts of the interface; every other language is a translation of it (Auftrag 132). New texts are written in English first.

| Where | Source | Translation |
|---|---|---|
| Backend | `backend/lang/en/*.php` | `backend/lang/de/*.php` |
| Frontend | `frontend/i18n/locales/en.json` | `frontend/i18n/locales/de.json` |
| Layers of the frontend | `frontend/layers/<layer>/i18n/locales/en.json` | `…/de.json` |

`backend/lang/de.json` translates sentences of packages. Its keys are the English sentences, so there is no `en.json` next to it.

## The list of languages

`config/locales.json` at the root of the repository is the one list for backend, frontend and manual (Auftrag 164). A new language is a new entry, not new code.

| Field | Meaning |
|---|---|
| `default` | The language when none fits the person: no choice, and none of the languages of the browser (`Accept-Language`) is in the list. Also of a new project without a language |
| `source` | The language the texts are written in; a missing translation shows its text |
| `code` | BCP 47, the name of the files: `de`, `pt-BR` |
| `region` | BCP 47 with the country, for dates, numbers and money: `de-CH` |
| `name` | Its own name: `Français` |
| `direction` | `ltr` or `rtl` |
| `status` | `draft` (for the makers only), `beta` (may have gaps, they show in English), `stable` |
| `platform` | `web` |
| `ui` | A language of the interface; `false`: only for content |

The backend reads it with `App\Core\Locales`; `App\Core\LocaleCode` is a code people may choose (`ui` and no draft). `Accept-Language` takes the best match, `fr-CH` finds `fr`; without a match it is `default`. A language without `backend/lang/<code>/` answers in English.

Mails about a project are in its language, all others in the language of the account (`users.locale`), without one in the language of the installation (`APP_LOCALE` in `backend/.env`, English in `.env.example`). `APP_LOCALE` also answers a request without `Accept-Language`; it is separate from `default`.

The frontend reads it with `frontend/scripts/locales.mjs` in `nuxt.config.ts`: the languages with `ui`, drafts in development only. A language without `frontend/i18n/locales/<code>.json` is left out with a warning. A layer brings its texts in the languages it has; the app decides which are offered. `<html lang>` and `useRegion()` take the region, `<html dir>` the direction. Dates, numbers and money are formatted with `useRegion()`, never with a fixed region. A missing text shows in the source language (`frontend/i18n/i18n.config.ts`).

The manual (`frontend/scripts/manual/`) is built in every language with `ui` that has a folder `handbuch/<code>/`. A chapter a language does not have is shown in English with a sentence that says so. The stable languages must have the same chapters; for the others `npm run manual` lists the gaps. Title, sentence and headings of a further language stand in `handbuch/config.mjs` (`texts.<code>`, with `missing` and `sections`), without them they are English.

The language of a project, of a template and of the names of labels is narrower: `App\Planer\PlanLocales`, the languages of the format planer-v2. Contacts and invoices are as narrow (`addressbook.locales` in `config/addressbook.php`).

The API has the scalar `LocaleCode` for all of them. It writes codes in capitals (`DE`, `EN`; `pt-BR` would be `PT-BR`), because clients in use read them so, and reads any case (`DE` or `de`). It knows every language people may choose; the narrower fields refuse the others with a rule (`App\Rules\PlanLocale`).

## Commands

In `backend/`:

| Command | What it does |
|---|---|
| `php artisan locale:list` | The languages with region, direction, status and how much is translated |
| `php artisan locale:add {code} {--region=} {--name=} {--direction=ltr}` | Makes the files of a new language with all keys and empty texts, a folder for the manual and the entry in `config/locales.json` with the status `draft`. It stops when the language exists or the code is not BCP 47 |
| `php artisan locale:translate {code} {--changed} {--dry-run}` | Drafts the missing texts of the interface and the backend with the Claude API, not the manual. `--changed` renews the drafts whose English text changed. `--dry-run` shows what would be translated and calls nothing |
| `php artisan locale:check` | See below |

- **An empty text counts as missing** and shows the English one, in the backend (`FilledTextsLoader`) and in the frontend (`filledTextsPlugin` in `scripts/locales.mjs`).
- `locale:translate` sends the English texts, the name of their file and the terms of `docs/glossary.md`, nothing else. It needs `ANTHROPIC_API_KEY`; the model is `ANTHROPIC_MODEL`.
- **Texts of a person are never overwritten.** `config/translations/<code>.json` keeps a hash of the source and of the draft for each drafted text; what differs from its draft was changed by a person and is only named when its English text changes. The file belongs in the commit.
- A draft with other placeholders or plural forms than it needs is not written. Drafts are read by a person before the language leaves `draft`.
- A PHP file with comments is not written anew, because the comments would be lost.
- Before the first texts with three plural forms (French, Italian) go live, vue-i18n needs `pluralRules` for them in `i18n/i18n.config.ts`.

## Check

`php artisan locale:check {code?} {--format=text|json}` in `backend/` compares every language with the source: backend, frontend, layers and the chapters of the manual. The rules are in `App\Core\Translation` (`LocaleChecker`, `KeyRules`, `MessageRules`); the tests and the CI call the same command.

| Rule | Worth |
|---|---|
| Same keys as the source, no more and no fewer | error |
| Same placeholders (`:name`, `{name}`, `{count, plural, …}`) | error |
| Plural forms of the language after CLDR: German and English two, French and Italian three; one more for a form of its own for zero | error |
| No empty text | error |
| Keys are English | error |
| No word under «Do not use» in `docs/glossary.md`; without a readable glossary the check is skipped and says so | error |
| Every chapter of the manual | error |
| A sentence that is the same as the source (names, numbers and single words may be) | warning |
| More than 150 % of the source and at least ten characters longer | warning |

In a `beta` an error counts as a warning, in a `draft` as a note. Exit code: 0 nothing, 1 errors, 2 warnings only. Warnings are counted; `-v` lists them.

**Keys are English:** a word counts as foreign when it stands in a text of a stable translation and in no English text. An English word that only the translations happen to use goes on the list `ENGLISH_WORDS` in `KeyRules`. Names in capitals (`role.MITGLIED`) are values of the API and keep their name.
