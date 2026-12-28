# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.3.0] - 2026-12-28

For `martive/einvoice` 0.3. Laravel 12 and 13, PHP 8.2 to 8.5.

To upgrade: `composer require martive/einvoice-laravel:^0.3` (it brings the core `^0.3`). Then check your catalogue and label directories (`messages.catalogues`, `render.translations`): every file named after a locale must be a plain `return [...]` array, see Changed. Nothing else is required; read Changed for what your users will see differently.

### Added

- The `EInvoice` rule's own messages in German (`lang/de`), Danish (`lang/da`) and Czech (`lang/cs`), beside English and Slovak, with a test that every language has the keys and placeholders of English. Published with the tag `einvoice-lang` as before; a translation you published yourself still wins.
- Tests for the core 0.3 behaviour through the container: findings in German, Danish and Czech without a catalogue of the application, a German view with translated findings, the application's catalogues in the view, catalogue and label files with code refused, and the UBL writer's handling of a gross price without a price discount.

### Changed

- Requires `martive/einvoice` `^0.3` (was `^0.2`); branch alias `0.3.x-dev`.
- The HTML view (`HtmlRendererFactory`, the `HtmlRenderer` binding and `<x-einvoice-invoice>`) shows the findings of a report in the view's language, through the bound `MessageTranslator`, so your `messages.catalogues` apply; before, they were English whatever the locale. A finding without a translation stays English. To do: nothing. The view's labels and its findings are always in the same language; for English findings, render the view with the locale `en`.
- `HtmlRendererFactory` takes the `MessageTranslator` as an optional third constructor argument and no longer catches `UnknownLocaleException`: the core's `Locale::load()` falls back by itself (`de_AT` → `de` → `en`). A label file in `render.translations` that is not a plain array now throws `UnknownLocaleException` when the renderer for its locale is made; the factory used to catch it and give English. Since the factory resolves the `MessageTranslator`, a wrong `messages.catalogues` directory now also fails when the factory is first resolved.
- `config/einvoice.php` comments and the README: the built-in languages are `cs`, `da`, `de`, `en` and `sk` for messages and labels, only plain-array `<locale>.php` files are read, findings in the view are translated, and what the writer does with incomplete models.
- From the core 0.3, which this release brings in (see its CHANGELOG):
  - Findings in German, Danish and Czech for every rule (before: German and Danish only for those countries' rules). With the application locale `de`, `da` or `cs`, the `EInvoice` rule's `:message` and `:location`, `einvoice:inspect` (text and the JSON `message` and `location`) and the view are now in that language where they were English. To do: nothing, unless you need English: pass `new EInvoice(locale: 'en')` or `--locale=en` (scripts should read `message_key`). With the new `lang/de`, `lang/da` and `lang/cs`, the rule's own wrapper messages follow too.
  - `Catalogue::fromDirectory()` reads only files named after a locale (`en.php`, `pt_BR.php`, `de-AT.php`), and each must be nothing but `return ['key' => 'template', …];` with constant strings (joined with `.` if you like), optionally after `declare(strict_types=1);` and comments. A file with any other code (a function call, a constant, `array()`, a variable) is never run and throws `MessageException` when the `MessageTranslator` is first resolved; the same for HTML view labels in `render.translations`, with `UnknownLocaleException`. Other `*.php` files in a catalogue directory are no longer loaded. To do: rewrite any such file in `messages.catalogues` or `render.translations` as a plain array.
  - The UBL writer gives a line with a gross price (BT-148) and no price discount (BT-147), as read from CII and Factur-X, the discount gross − net price (usually `0.00`), so the UBL is schema-valid; a gross price below the net price now throws `UnwritableInvoiceException` (one more case). To do: catch `UnwritableInvoiceException` where you convert to UBL, as for the other cases, or write such an invoice as CII.
  - An invoice without lines or a payment means without a code is written to UBL as it is, which is then not valid UBL (BR-16, BR-49). This was already so and is now documented; write such documents as CII.
  - Fewer false findings: an ISDOC alternate bank account now has payment means code 42 (no BR-49), and BR-CO-14 and BR-CO-15 no longer report a CII invoice that leaves out the VAT total (BT-110) because no VAT is due.

## [0.2.0] - 2026-12-17

For `martive/einvoice` 0.2. Laravel 12 and 13, PHP 8.2 to 8.5.

### Added

- `ParticipantLookup` singleton (Peppol SML/SMP lookup), configured under `peppol`: `network` (`production`, `test`), `dns` (`native` or `doh`, with `doh_endpoint` and `require_dnssec`), `trust_anchors` (PEM/DER file paths, read when the lookup is first used), `require_trusted_signature`, `cache` (`none`, `memory`, `cache` for a Laravel store, or a `LookupCache` binding) with `cache_store`, `cache_prefix` and `cache_ttl`, `max_response_bytes`, `sml_zone`, and the `http_client`, `request_factory` and `clock` bindings, found as for SAPI-SK. The Guzzle client made by default does not follow redirects (the lookup must see and refuse SMP redirects). Nothing touches the network until a lookup method is called.
- `Peppol\CacheLookupCache`: the core's `LookupCache` on a Laravel cache store.
- `MessageTranslator` singleton: the core's translator with the catalogue directories of `messages.catalogues` added on top.
- `InvoiceWriter` writes CII with `write($invoice, Format::Cii)`; option `writer.cii_guideline_id` (the BT-24 written into CII).
- `FacturXWriter` singleton (experimental in the core); option `facturx.allow_non_pdf_a`; the largest PDF is `reader.max_container_bytes`; a bound PSR-20 clock is used.
- `Render\HtmlRendererFactory` singleton (`forLocale(?string)`: the core's `HtmlRenderer` for a locale, the application's by default, English for a locale without labels; option `render.translations`), and `HtmlRenderer` bound, not shared, for the current locale.
- Blade component `<x-einvoice-invoice :invoice="..." :report="..." locale="..." />`, rendering the HTML fragment once escaped, without inline style or script. Registered only when Blade is resolved.
- `EInvoice` rule: optional `locale` argument (also on `EInvoice::valid()`).
- `einvoice:inspect`: `--locale` option; `message_key` in each finding of the JSON output.
- Tests that an XRechnung document gets the XRechnung rules, not the Peppol rules, from the bridge's validator, as from `Validator::default()`.

### Changed

- Requires `martive/einvoice` `^0.2` (was `^0.1`); branch alias `0.2.x-dev`.
- The `EInvoice` rule's `:message` and `:location` and the findings printed by `einvoice:inspect` (text and the JSON `message` and `location`) are now in the application's locale (`App::getLocale()`), through the `MessageTranslator`. With the locale `en`, or any locale without a catalogue, they are English and unchanged. To do: nothing, unless you need English whatever the locale: pass `new EInvoice(locale: 'en')`, or `--locale=en` to the command (scripts that read the JSON `message`; better, read `message_key`).
- From the core 0.2, which this release brings in (see its CHANGELOG):
  - Danish and German sellers now get their country's rules by default, as Slovak ones already did (DK-R-*, and DE-R-* when seller and buyer are both German); Belgian sellers get no new finding. To keep the previous behaviour, list in `validation.country_profiles` a `CountryProfile` of your own for `DK` and `DE` whose rule set yields nothing: it replaces the built-in one.
  - A document that claims XRechnung in BT-24 gets the XRechnung 3.0 rules instead of the Peppol BIS Billing rules, whatever the seller's country. The bridge's validator does this too; nothing to do.
  - A UBL note that starts with `#CODE#` is read as a subject code (`Invoice::noteSubjectCode()`) and the text after it. If you parsed the code out of `$notes`, read `noteSubjectCode()` instead.
  - The payment terms (BT-20) keep a trailing line break. Trim `$paymentTerms` before display if needed.
  - CII documents with an additional referenced document of type 50 now have a tender or lot reference (BT-17).

## [0.1.0] - 2026-12-16

First release, for Laravel 12 and 13, PHP 8.2 to 8.5. Requires `martive/einvoice` `^0.1` from Packagist.

### Added

- `EInvoiceServiceProvider`, registered by package discovery, with a publishable `config/einvoice.php` (tag `einvoice-config`) and translations (tag `einvoice-lang`).
- `InvoiceReader` singleton, reading UBL, CII, ISDOC 6.x, ISDOCX and PDFs with an embedded invoice; options `reader.max_bytes` and `reader.max_container_bytes`.
- `Validator` singleton: `Validator::default()` by default, `Validator::en16931()` with `validation.preset` `en16931`; `validation.sanity_rules` and `validation.sanity_max_days_ahead` add the library's sanity rules.
- `CountryProfiles` singleton: the library's profiles plus the classes in `validation.country_profiles` and the bindings tagged `einvoice.country_profile`.
- Rule sets from `validation.rule_sets` and the bindings tagged `einvoice.rule_set` are appended to the validator, except a country's rule set (`CountryRules::isCountryOnly()`, i.e. it implements `CountryRuleSet`), which only its profile runs.
- `InvoiceWriter` singleton; option `writer.pretty_print`.
- `SapiClientFactory`, around the core's `SapiClientFactory`, building SAPI-SK clients at runtime from a base URL, credentials and a participant (`create()`, `createWithSecret()`), for applications with one set of credentials per customer.
- SAPI-SK clients from configuration (`sapi.clients`): the default one injected as `SapiClient`, named ones through `SapiClients::client()` or the `#[Sapi('name')]` attribute, with every `SapiOptions` setting; credentials from the environment.
- PSR-18 client, PSR-17 factories and PSR-20 clock taken from configured bindings, else the interfaces' bindings, else Guzzle; a `ConfigurationException` names what to install or bind when nothing is usable.
- `TokenStore` singleton: in memory by default; `CacheTokenStore`, on a Laravel cache store, with `sapi.token_store` `cache`; or a binding of your own.
- `EInvoice` validation rule for strings and uploaded files: arguments `validate` and `maxFindings`; one translatable message per reader exception and per fatal finding, in English and Slovak.
- `einvoice:inspect` Artisan command, printing a summary of a file; `--validate` lists the findings and fails on a fatal one; `--format=json` prints a machine-readable summary.

[Unreleased]: https://github.com/martivesro/einvoice-laravel/compare/v0.3.0...HEAD
[0.3.0]: https://github.com/martivesro/einvoice-laravel/compare/v0.2.0...v0.3.0
[0.2.0]: https://github.com/martivesro/einvoice-laravel/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/martivesro/einvoice-laravel/releases/tag/v0.1.0
