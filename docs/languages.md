# Languages

## Source language

English is the source of all texts of the interface; every other language is a translation of it (Auftrag 132). New texts are written in English first.

| Where | Source | Translation |
|---|---|---|
| Backend | `backend/lang/en/*.php` | `backend/lang/de/*.php` |
| Frontend | `frontend/i18n/locales/en.json` | `frontend/i18n/locales/de.json` |
| Layers of the frontend | `frontend/layers/<layer>/i18n/locales/en.json` | `…/de.json` |

`backend/lang/de.json` translates sentences of packages. Its keys are the English sentences, so there is no `en.json` next to it.

## Rules for keys

The rules are in `App\Core\Translation\KeyRules`, the test `tests/Unit/Core/TranslationKeysTest.php` applies them:

- Every language has the keys of the source, no more and no fewer.
- Keys are English. A word counts as foreign when it stands in a text of a translation and in no English text. An English word that only the translations happen to use goes on the list `ENGLISH_WORDS`.
- Names in capitals (`role.MITGLIED`) are values of the API and keep their name.
