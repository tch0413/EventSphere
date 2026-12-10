# International languages

The shared selector now supports English, Malay, Simplified and Traditional Chinese, Indonesian, French, German, Spanish, Arabic, Japanese and Korean. The original four language catalogs are unchanged. Seven additional JSON catalogs cover common navigation, public homepage, authentication and account labels. These are starter packs, not a claim that the entire application has been translated. Missing messages fall back to English; users see this disclosure in the language menu. Event titles and descriptions retain their original-language fallback and approved translations; customer-entered content is not translated automatically. Arabic receives RTL document direction; a full RTL visual and accessibility review is still needed before release.

## Expand without word-by-word edits

All new locales use `app/international_i18n.php` and `app/locales/<code>.json`. Use full UI messages/sentences as keys, with meaningful translations as values. Continue routing display messages through `tr()` and existing scoped display helpers; do not translate internal identifiers, payment amounts, QR codes, validation values, personal records or passwords. Add new locale names once in `esLocaleNames()` and the corresponding JSON pack.

Run `php scripts/build_locale_catalog.php coverage fr` to inspect approximate coverage of statically extractable messages. `php scripts/build_locale_catalog.php export` exports a JSON map of source strings, suitable for a translation workflow. The extractor is intentionally conservative; dynamically composed copy and raw HTML may need to be refactored to `tr()` with full messages. Existing legacy helpers and approved database text may have separate coverage.

Optional automatic batch translation: a separately installed, team-authorised local LibreTranslate service listening on 127.0.0.1:5000 can generate a draft for an additional language. Model availability depends on that service. Example PowerShell (PHP CLI):

```
& "C:\xampp\php\php.exe" scripts/build_locale_catalog.php translate fr | Set-Content -Encoding utf8 french-draft.json
```

On Windows PowerShell 5.1, `Set-Content -Encoding utf8` adds a BOM; use PowerShell 7 or save the reviewed draft as UTF-8 without BOM. The script translates static messages in batches, retains existing translations, validates placeholders/numbers/brand tokens, and never overwrites the catalog itself. Review the draft, especially financial, refund and security text; then replace `app/locales/fr.json` with the reviewed file. No translation service is required for normal web requests. No Google OAuth credentials, cloud billing or database migration are involved. Local machine translation has not been exercised in the patch-building environment.

The homepage no longer renders the source/capacity note under its statistics. The capacity qualification remains on the public venue directory. Existing SICC facts and event cards are unchanged.

Original homepage fact references retained here for documentation: https://siccsabah.com/ ; https://kepkas.sabah.gov.my/in_the_news/sabah-ready-for-business-events/ ; https://www.meetings-conventions-asia.com/News/Convention-Bureau/Sabahs-first-dedicated-convention-centre-opens .
