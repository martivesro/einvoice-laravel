# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.1.0] - unreleased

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

[Unreleased]: https://github.com/martivesro/einvoice-laravel/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/martivesro/einvoice-laravel/releases/tag/v0.1.0
