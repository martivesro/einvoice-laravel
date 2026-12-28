# einvoice-laravel

[![CI](https://github.com/martivesro/einvoice-laravel/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/martivesro/einvoice-laravel/actions/workflows/ci.yml)
[![Latest version](https://img.shields.io/packagist/v/martive/einvoice-laravel)](https://packagist.org/packages/martive/einvoice-laravel)
[![PHP version](https://img.shields.io/packagist/dependency-v/martive/einvoice-laravel/php)](https://packagist.org/packages/martive/einvoice-laravel)
[![Downloads](https://img.shields.io/packagist/dt/martive/einvoice-laravel)](https://packagist.org/packages/martive/einvoice-laravel)

Laravel bridge for [martive/einvoice](https://github.com/martivesro/einvoice): read, validate and write European e-invoices (EN 16931 / Peppol BIS Billing 3.0, UBL and CII, Factur-X / ZUGFeRD) through the service container, show findings in your users' language, check uploads with a validation rule, render an invoice as HTML in a Blade view, inspect files with Artisan, ask the Peppol network whether a participant can receive an invoice, and exchange documents with Slovak Peppol providers through SAPI-SK.

> **Status: early.** The core library is pre-1.0 and its API can still change; this package follows it. Everything below is tested, with the limits stated in each section: validation is the library's own implementation of the published rules (not the official Schematron), Factur-X writing is experimental, and the SAPI-SK client has **never been run against a real provider**.

Symfony users have [martive/einvoice-symfony](https://github.com/martivesro/einvoice-symfony), with the same features.

**Missing something? Just ask.** A country or a format is added to the core library: use its [country request](https://github.com/martivesro/einvoice/issues/new?template=country_request.yml) form or [open an issue there](https://github.com/martivesro/einvoice/issues/new). For anything about Laravel (a binding, an option, a Laravel version), [open an issue here](https://github.com/martivesro/einvoice-laravel/issues/new). Never attach a real invoice: issues are public.

## Install

```bash
composer require martive/einvoice-laravel
```

It installs the core library, [martive/einvoice](https://packagist.org/packages/martive/einvoice) `^0.3`, with it. Laravel 12 or 13, PHP 8.2 to 8.5 ([Supported versions](#supported-versions)). Upgrading from 0.2: see [CHANGELOG.md](CHANGELOG.md#030---2026-12-28).

Package discovery registers `Martive\EInvoiceLaravel\EInvoiceServiceProvider`. Publish the configuration and, to change the messages, the translations:

```bash
php artisan vendor:publish --tag=einvoice-config   # config/einvoice.php
php artisan vendor:publish --tag=einvoice-lang     # lang/vendor/einvoice/{cs,da,de,en,sk}
```

Nothing else is needed: the SAPI-SK client and the Peppol lookup talk HTTP through Guzzle, which `laravel/framework` already requires.

Try it on a file:

```console
$ php artisan einvoice:inspect invoice.xml --validate
```

Or in your code:

```php
use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Validation\Validator;

final class InvoiceCheck
{
    public function __construct(
        private readonly InvoiceReader $reader,
        private readonly Validator $validator,
    ) {}

    /** @return list<string> one line per finding, e.g. "[BR-CO-15] The invoice total with VAT (BT-112) is 865.51, but …" */
    public function findings(string $bytes): array
    {
        $invoice = $this->reader->read($bytes)->invoice;

        return $this->validator->validate($invoice)->describe(app()->getLocale());
    }
}
```

## Services

Every binding is a singleton (except `HtmlRenderer`, which follows the current locale), built when first used. Type-hint the class and the container does the rest. Resolving a binding never touches the network.

| Class | What it is |
|---|---|
| `Martive\EInvoice\Reader\InvoiceReader` | Reads UBL, CII, ISDOC 6.x, ISDOCX, and PDFs with an embedded invoice (Factur-X, ZUGFeRD 2, XRechnung, ISDOC.PDF). Limits from `reader.max_bytes` and `reader.max_container_bytes` |
| `Martive\EInvoice\Validation\Validator` | `Validator::default()` (or `en16931()`), plus the sanity rules if enabled, your rule sets and your country profiles |
| `Martive\EInvoice\Country\CountryProfiles` | The registry the validator uses: the library's profiles plus yours |
| `Martive\EInvoice\Validation\Messages\MessageTranslator` | Puts findings into another language: the built-in catalogues plus the directories in `messages.catalogues` |
| `Martive\EInvoice\Writer\InvoiceWriter` | Writes UBL 2.1 Invoice / CreditNote, or CII D16B with `Format::Cii`. Options `writer.pretty_print`, `writer.cii_guideline_id` |
| `Martive\EInvoice\Writer\Pdf\FacturXWriter` | Turns a PDF/A into a Factur-X / ZUGFeRD hybrid (**experimental** in the core). Option `facturx.allow_non_pdf_a` |
| `Martive\EInvoiceLaravel\Render\HtmlRendererFactory` | Gives the core's `HtmlRenderer` for a locale, by default the application's, with the bound `MessageTranslator` for the findings |
| `Martive\EInvoice\Render\HtmlRenderer` | The HTML view of an invoice in the current locale (not shared) |
| `Martive\EInvoice\Peppol\Lookup\ParticipantLookup` | Peppol SML/SMP lookup: is a participant registered, can it receive an invoice, through which access point. Options under `peppol` |
| `Martive\EInvoiceLaravel\Sapi\SapiClientFactory` | Builds SAPI-SK clients at runtime (multi-tenant) |
| `Martive\EInvoiceLaravel\Sapi\SapiClients` | The SAPI-SK clients of the configuration, by name |
| `Martive\EInvoice\Country\Sk\Sapi\SapiClient` | The default configured client |
| `Martive\EInvoice\Country\Sk\Sapi\TokenStore` | Where SAPI-SK access tokens are kept (in memory, or in a cache store) |

`InvoiceBuilder` and `FormatSniffer` are static entry points of the core library and need no binding: use them directly. There is no facade; inject the classes.

### Read

```php
use Martive\EInvoice\Exception\EInvoiceException;
use Martive\EInvoice\Reader\InvoiceReader;

final class ReceivedInvoiceImporter
{
    public function __construct(
        private readonly InvoiceReader $reader,
    ) {}

    public function import(string $bytes): void
    {
        try {
            $result = $this->reader->read($bytes);
        } catch (EInvoiceException $e) {
            // UnsafeXmlException, MalformedXmlException,
            // UnsupportedDocumentException or InvalidValueException.
            return;
        }

        $result->format;                   // Format::UblInvoice, Cii, Isdoc, ...
        $result->container;                // Container::Pdf or Isdocx when the XML came out of one, else null
        $result->invoice->number;          // "FV-2026/000123"
        $result->invoice->totals->payable; // Brick\Math\BigDecimal, never a float
    }
}
```

To decide cheaply whether an upload is worth reading, `Martive\EInvoice\Reader\FormatSniffer::sniff($firstBytes)` and `::container($firstBytes)` look at the first bytes only.

### Validate

```php
use Martive\EInvoice\Validation\Validator;

$report = app(Validator::class)->validate($invoice);
$report->isValid();   // false when any finding is fatal
$report->fatals();    // list<Finding>: ruleId, severity, message, term, location
$report->warnings();
```

By default this is the library's `Validator::default()`: the EN 16931 rules, the Peppol BIS Billing 3.0 rules, and the rules of the seller's country (BT-40) when a profile exists for it. The core has profiles for Belgium, Denmark, Germany and Slovakia built in; nothing needs registering. A document that claims XRechnung in BT-24 gets the XRechnung 3.0 rules instead of the Peppol rules, whatever the seller's country, exactly as with `Validator::default()`, also when you add profiles or rule sets of your own. With `validation.preset` set to `en16931` it is `Validator::en16931()`: EN 16931 only, no Peppol and no country rules. `validation.sanity_rules` adds the library's own plausibility checks (`MRT-…`, warnings only).

**Your own rules.** List classes implementing `Martive\EInvoice\Validation\RuleSet` in `validation.rule_sets`. They are resolved from the container (so they can have dependencies) and run for every invoice:

```php
// config/einvoice.php
'validation' => [
    'rule_sets' => [App\EInvoice\OurRules::class],
],
```

```php
namespace App\EInvoice;

use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Validation\{Finding, RuleSet};

final readonly class OurRules implements RuleSet
{
    public function id(): string
    {
        return 'our-rules';
    }

    public function validate(Invoice $invoice): iterable
    {
        if ($invoice->buyerReference === null) {
            yield Finding::warning('OUR-001', 'Our customers always send a buyer reference (BT-10).', 'BT-10');
        }
    }
}
```

**Your own country.** List classes implementing `Martive\EInvoice\Country\CountryProfile` in `validation.country_profiles`. They are registered in `CountryProfiles` with `CountryProfiles::withAll()`, after the library's built-in profiles: a profile's rules run for invoices whose seller is in its country, and a profile for a country that already has one (e.g. `SK`) replaces it. A profile's rule set implements `Martive\EInvoice\Country\CountryRuleSet` (a `RuleSet` that marks it as belonging to a profile) and needs no entry in `rule_sets`: a rule set for which the core's `CountryRules::isCountryOnly()` is true is never appended to the validator, from `rule_sets` or from a tag, because it would run for every invoice. A country rule set that implements plain `RuleSet` is not recognised: do not list it in `rule_sets`. How to write a profile is in the [core README](https://github.com/martivesro/einvoice#how-to-add-a-country).

**From another package.** A package can add rule sets and profiles without touching the application's configuration, by tagging its bindings in a service provider. Tagged ones come after the configured ones:

```php
use Martive\EInvoiceLaravel\EInvoiceServiceProvider;

$this->app->tag([OurRules::class], EInvoiceServiceProvider::RULE_SET_TAG);          // "einvoice.rule_set"
$this->app->tag([CzechProfile::class], EInvoiceServiceProvider::COUNTRY_PROFILE_TAG); // "einvoice.country_profile"
```

### Write

```php
use Martive\EInvoice\Format;
use Martive\EInvoice\Writer\InvoiceWriter;

$writer = app(InvoiceWriter::class);
$xml = $writer->write($invoice);              // UBL Invoice, or CreditNote for a credit note
$cii = $writer->write($invoice, Format::Cii); // UN/CEFACT CII D16B, invoice or credit note
```

Validate before writing: the writer writes the model as it is and throws `UnwritableInvoiceException` instead of dropping a term the format has no place for. An incomplete model is not completed either: an invoice without lines (Factur-X MINIMUM and BASIC WL) or a payment means without a code is written to UBL without them, which is then not valid UBL (the validator reports BR-16 or BR-49); write such documents as CII. A line with a gross price (BT-148) but no price discount (BT-147), as read from CII and Factur-X, gets the discount gross − net price in UBL; a gross price below the net price cannot be written as UBL and throws `UnwritableInvoiceException`. Build invoices with the core's `Martive\EInvoice\Builder\InvoiceBuilder` (see the [core README](https://github.com/martivesro/einvoice#build-an-invoice)). `writer.pretty_print` indents the output. CII gets the invoice's own specification identifier (BT-24), else EN 16931; `writer.cii_guideline_id` writes another one (a CIUS or profile) into CII only.

**Factur-X / ZUGFeRD (experimental).** `FacturXWriter` embeds the invoice as `factur-x.xml` in a PDF that is already PDF/A (part 1, 2 or 3) and returns a hybrid that claims PDF/A-3. The core marks it experimental: its API may change in a minor release.

```php
use Martive\EInvoice\Writer\Pdf\FacturXWriter;

$hybrid = app(FacturXWriter::class)->fromInvoice($pdfABytes, $invoice); // EN 16931 profile
$hybrid->bytes;  // the new PDF
$hybrid->pdfA;   // "3B", ...
```

It does not make a PDF into PDF/A. A PDF that is not PDF/A, an encrypted or a signed one is refused with `UnsupportedPdfException`; `facturx.allow_non_pdf_a` accepts a non-PDF/A input, but the result is then not a conformant Factur-X file. The largest PDF it accepts is `reader.max_container_bytes`. A PSR-20 clock bound as `Psr\Clock\ClockInterface` sets the embedded file's date.

> Written documents are checked by the library's own validator, in the core's test suite against the UBL 2.1 and CII D16B schemas, and by the core's `bin/oracle` with the official Schematron ([details](https://github.com/martivesro/einvoice#build-an-invoice)). They have not been sent through a real provider yet.

## Messages in other languages

Every finding has an English message (`$finding->message`). The core's `MessageTranslator` says the same in another language: Czech (`cs`), Danish (`da`), German (`de`), English (`en`) and Slovak (`sk`) are built in for every rule (EN 16931, Peppol, the `MRT-` checks and the country rules). A regional locale falls back to its language (`de_AT` → `de`), and anything without a translation stays English. The bound translator also knows the catalogue directories in `messages.catalogues`, where yours win over the built-in ones:

```php
use Martive\EInvoice\Validation\Messages\MessageTranslator;

$translator = app(MessageTranslator::class);
$translator->translate($finding, app()->getLocale());          // the message
$translator->describe($finding, 'sk');                         // "[BR-CO-15] …", like (string) $finding
$report->describe(app()->getLocale(), $translator);           // every finding
```

```php
// config/einvoice.php
'messages' => [
    'catalogues' => [resource_path('einvoice/messages')], // de.php, sk.php, …: rule key => template
],
```

Only the files named after a locale are read (`de.php`, `pt_BR.php`, `de-AT.php`); other `*.php` files in the directory are ignored. Each must be nothing but `return ['key' => 'template', …];` with constant strings (optionally after `declare(strict_types=1);` and comments): it is checked before it is included, and a file named after a locale with any other code (a function call, a constant, `array()`, a variable) is never run and throws the core's `MessageException` when the translator is first resolved.

The validation rule, `einvoice:inspect` and the HTML view use it with the application's locale (`App::getLocale()`). `$finding->messageKey` and `$finding->parameters` carry the message as data, for a translation of your own. The catalogue format is in the core's [docs/messages.md](https://github.com/martivesro/einvoice/blob/main/docs/messages.md).

## HTML view

The core's `HtmlRenderer` shows an invoice as readable HTML: every value escaped, no scripts, no external resources, only http(s) links. The `<x-einvoice-invoice>` Blade component renders it as a fragment, in the current locale:

```blade
<x-einvoice-invoice :invoice="$invoice" />
<x-einvoice-invoice :invoice="$invoice" :report="$report" locale="sk" />
```

With a report, its findings are shown at the top, in the view's language, through the bound `MessageTranslator` (so your `messages.catalogues` apply); a finding without a translation stays English. The fragment is already escaped and is output as HTML, not escaped twice. It has no inline style, so a strict Content-Security-Policy keeps working; add the core's stylesheet to your CSS build, or inline it with a nonce:

```blade
<style nonce="{{ $cspNonce }}">{!! \Martive\EInvoice\Render\HtmlRenderer::stylesheet() !!}</style>
```

Without Blade, or for a whole page (with its own CSP meta tag):

```php
use Martive\EInvoiceLaravel\Render\HtmlRendererFactory;

$fragment = app(HtmlRendererFactory::class)->forLocale()->renderFragment($invoice, $report);
$page = app(HtmlRendererFactory::class)->forLocale('sk')->render($invoice);
```

Labels are built in for `cs`, `da`, `de`, `en` and `sk`. A regional locale falls back to its language, and a locale without labels to English, instead of failing (`de_AT` → `de` → `en`). `render.translations` names a directory with label files of your own (`<locale>.php`, see the core's `src/Render/translations/en.php` for the keys), searched first: a file of yours replaces the built-in file of that language, and the keys it lacks come from English. A label file must be a plain array like a message catalogue; one with any other code is never run and throws the core's `Martive\EInvoice\Render\UnknownLocaleException` when the renderer for its locale is made.

## Peppol participant lookup

`ParticipantLookup` asks the Peppol network what a sending access point asks before it sends: the SML over DNS, then the participant's SMP over HTTPS, with the SMP's XML signature checked. Nothing is looked up until you call it.

```php
use Martive\EInvoice\Peppol\Lookup\ParticipantLookup;

$peppol = app(ParticipantLookup::class);
$peppol->isRegistered('0245:2020798351');   // DNS only
$peppol->canReceive('0245:2020798351');     // BIS Billing 3.0 invoice, active AS4 endpoint
$peppol->endpoint('0245:2020798351')?->address;
```

```php
// config/einvoice.php
'peppol' => [
    'network' => 'production',            // or "test"
    'dns' => 'native',                    // dns_get_record(); "doh": DNS over HTTPS (doh_endpoint, require_dnssec)
    'trust_anchors' => [
        storage_path('peppol/root-g3.pem'),
        storage_path('peppol/smp-ca-g3.pem'),
    ],
    'require_trusted_signature' => true,
    'cache' => 'cache',                   // "none", "memory", "cache" (a Laravel store) or a LookupCache binding
    'cache_store' => 'redis',
],
```

- **Trust anchors.** Without them a signature is checked against the certificate in the answer only (`SignatureStatus::SignerNotChecked`): anyone could have made it. The Peppol G3 root and SMP CA are not shipped (by the core or here); get them from OpenPeppol, check their fingerprints and give the root and the SMP CA of the network you query, never the access point CA. Set `require_trusted_signature` when you act on the endpoint. The files are read when the lookup is first resolved from the container. Signature checks need `ext-openssl`.
- **HTTP.** The `http_client`, `request_factory` and `clock` bindings are found as for SAPI-SK; the Guzzle client made by default has redirects off and a 10-second timeout. A client of your own must not follow redirects either: the lookup refuses SMP redirects, as the specification says. With `dns` `doh` the DNS queries go through the same client.
- **Cache.** `cache` `cache` keeps answers in a Laravel store (`Martive\EInvoiceLaravel\Peppol\CacheLookupCache`) for `cache_ttl` seconds. Signatures are checked again on every read, so the store need not be trusted with integrity. After a failed delivery, look up again without the cache.

What the lookup checks and what it does not (revocation, PINT wildcards) is in the core's [docs/peppol-lookup.md](https://github.com/martivesro/einvoice/blob/main/docs/peppol-lookup.md).

## Validation rule

`Martive\EInvoiceLaravel\Rules\EInvoice` checks that a value is an e-invoice the library can read. It works on an uploaded file (any `\SplFileInfo`) and on a string of bytes:

```php
use Martive\EInvoiceLaravel\Rules\EInvoice;

$request->validate([
    'invoice' => ['required', 'file', 'max:20480', new EInvoice()],            // readable
    'xml'     => ['nullable', 'string', new EInvoice(validate: true)],          // readable and no fatal finding
    'upload'  => ['required', 'file', EInvoice::valid(maxFindings: 10)],       // the same, shorter
]);
```

| Argument | Default | |
|---|---|---|
| `validate` | `false` | `false`: the value must be a readable e-invoice. `true`: also run the container's `Validator`; every fatal finding is one error message (warnings never are) |
| `maxFindings` | `20` | At most this many finding messages, then one that counts the rest |
| `locale` | `null` | The language of the findings' text (`:message`, `:location`); `null`: the application's locale |

One message per problem, each a translation key under `einvoice::validation`:

| Key | English message |
|---|---|
| `unreadable_file` | The :attribute could not be read. |
| `unsafe` | The :attribute was refused: it is too large or could be an attack. (`UnsafeXmlException`, or a file over the reader's limits, refused before reading it) |
| `malformed` | The :attribute is not well-formed XML, and not a PDF or ISDOCX holding an e-invoice. (`MalformedXmlException`) |
| `unsupported` | The :attribute is not an e-invoice in a supported format. (`UnsupportedDocumentException`) |
| `invalid_value` | The :attribute holds an amount or a date that cannot be read. (`InvalidValueException`) |
| `finding` | The :attribute breaks rule :rule: :message (also `:term`, `:location`) |
| `more_findings` | The :attribute breaks :count more rules. (pluralised) |
| `type` | The :attribute must be a file or a string. |

Czech, Danish, German, English and Slovak are included; publish the translations to change them or add a language. These messages are Laravel translations, looked up for the application's locale as Laravel does (`de` for `de`; a regional `de_AT` gets the fallback locale unless you add `lang/vendor/einvoice/de_AT`). The finding text (`:message`) and its location (`:location`) come from the bound `MessageTranslator`, in the application's locale (or the rule's `locale`); a locale without a catalogue gets English. `null` and `''` pass (add `required`). Messages never contain a file path or a library exception message: an uploaded file's path is the server's temporary file.

## Artisan

```console
$ php artisan einvoice:inspect storage/invoices/FV-2026-000123.xml
 ------------------- --------------------------
  Format              ubl_invoice
  Number              FV-2026/000123
  Type code           380
  Issue date          2027-01-15
  Due date            2027-01-29
  Seller              Vzorový dodávateľ s.r.o.
  Buyer               Vzorový odberateľ a.s.
  Currency            EUR
  Total without VAT   730.00
  VAT                 135.50
  Total with VAT      865.50
  Amount due          765.50
  Lines               2
  Attachments         1
 ------------------- --------------------------
```

For a PDF or ISDOCX a `Container` row follows `Format`. `--validate` adds the findings of the container's `Validator`, grouped by severity:

```console
$ php artisan einvoice:inspect invoice.xml --validate
 ...
Fatal (2)
---------

 * [BR-CO-16] The amount due for payment (BT-115) is 765.50, but total with VAT (BT-112) 865.51 - paid (BT-113) 100.00 + rounding (BT-114) 0 does not give it.
 * [BR-CO-15] The invoice total with VAT (BT-112) is 865.51, but total without VAT (BT-109) 730.00 + VAT (BT-110) 135.50 = 865.50.

 [ERROR] Invalid: 2 fatal finding(s).
```

`--format=json` prints the same as JSON (snake_case keys, amounts as exact decimal strings, `validation` with `valid`, `fatal_count`, `warning_count` and `findings` when `--validate` is given; `{"error": "..."}` when the file cannot be read). Each finding has `rule_id`, `severity`, `message`, `term`, `location` and `message_key` (the catalogue key, e.g. `BR-CO-15`, the same in every language; `null` for a plain-text finding of a third-party rule set).

Findings are written in the application's locale; `--locale=sk` (or `en`, `sk_SK`, …) chooses another. Pass `--locale=en` in scripts that read the English message.

Exit code 1 when the file cannot be read, or with `--validate` when any finding is fatal; warnings alone exit 0. An unknown `--format` exits 2. (The core's `vendor/bin/einvoice` exits 2 for an unreadable file.)

## SAPI-SK (Slovak Peppol providers)

> **Status: built from the public specification only.** The core's client implements SAPI-SK 1.0.0 as published in the official OpenAPI document. It is tested against fakes: in-process and over HTTP against a fake provider in the core, with a fake HTTP client in this package. **It has not been run against any real provider.** Reports from real use are welcome.

SAPI-SK is the Slovak standard API between business software and a Peppol provider.

### Many companies, credentials in your database: `SapiClientFactory`

This is the main way to use SAPI-SK in an application that serves several customers, each with its own provider credentials. Configuration cannot hold those, so build a client when you need one:

```php
use App\Models\Company;
use Illuminate\Contracts\Queue\ShouldQueue;
use Martive\EInvoice\Country\Sk\Sapi\{ClientCredentials, ReceivedDocumentStatus, SapiOptions};
use Martive\EInvoiceLaravel\Sapi\SapiClientFactory;

final class PollInbox implements ShouldQueue
{
    public function __construct(private readonly Company $company) {}

    public function handle(SapiClientFactory $sapi): void
    {
        $client = $sapi->create(
            $this->company->sapi_base_url,                    // e.g. "https://provider.example/sapi"
            new ClientCredentials($this->company->sapi_client_id, $this->company->sapi_client_secret), // an encrypted cast
            $this->company->dic,                              // "2021234567", "0245:2021234567" or a ParticipantId
            new SapiOptions(extraHeaders: ['X-Tenant' => $this->company->sapi_tenant]), // optional
        );

        foreach ($client->listReceived(ReceivedDocumentStatus::Received) as $summary) {
            $document = $client->fetchDocument($summary->documentId);
            // ... store $document->payload safely, then:
            $client->acknowledge($summary->documentId);
        }
    }
}
```

Keep the client secret encrypted at rest, for example with the `encrypted` Eloquent cast. The package's `SapiClientFactory` is a container binding around the core's `Martive\EInvoice\Country\Sk\Sapi\SapiClientFactory`, with the same `create()`, `createWithSecret()` and `tokenStore()`. It takes the HTTP client, the factories, the clock and the token store from the container (see below). Every client it builds shares one token store, so clients for the same provider account reuse one access token. `ClientCredentials` hides the secret from `var_dump()` and exceptions never contain it.

**Reading does not acknowledge.** Listing and fetching leave a document untouched; only `acknowledge()` tells the provider it was handed over. Acknowledge after storing it. Sending, errors and the rest of the client are described in the [core README](https://github.com/martivesro/einvoice#send-and-receive-through-a-slovak-provider-sapi-sk).

### One company, credentials in the environment

The published `config/einvoice.php` reads the default client from the environment:

```dotenv
EINVOICE_SAPI_BASE_URL=https://provider.example/sapi
EINVOICE_SAPI_CLIENT_ID=...
EINVOICE_SAPI_CLIENT_SECRET=...
EINVOICE_SAPI_PARTICIPANT_ID=0245:2021234567
```

```php
use Martive\EInvoice\Country\Sk\Sapi\SapiClient;

final class InboxReader
{
    public function __construct(private readonly SapiClient $sapi) {}
}
```

Never write the secret into `config/einvoice.php` or commit it in `.env`. Note that `php artisan config:cache` writes the resolved configuration, secret included, into `bootstrap/cache/config.php`: that file must be as private as `.env`.

Several fixed companies get named clients under `sapi.clients`. Inject one with the `#[Sapi]` attribute, like Laravel's own `#[Cache('redis')]`, or ask `SapiClients` for it:

```php
// config/einvoice.php
'sapi' => [
    'clients' => [
        'default' => [/* as published */],
        'acme' => [
            'base_url' => env('ACME_SAPI_BASE_URL'),
            'client_id' => env('ACME_SAPI_CLIENT_ID'),
            'client_secret' => env('ACME_SAPI_CLIENT_SECRET'),
            'participant_id' => '2029876541',
            'extra_headers' => ['X-Tenant' => 'acme'],
        ],
    ],
],
```

```php
use Martive\EInvoice\Country\Sk\Sapi\SapiClient;
use Martive\EInvoiceLaravel\Attributes\Sapi;
use Martive\EInvoiceLaravel\Sapi\SapiClients;

final class AcmeInboxReader
{
    public function __construct(#[Sapi('acme')] private readonly SapiClient $acme) {}
}

$client = app(SapiClients::class)->client('acme');
```

`sapi.default` names the client injected as `SapiClient` (`default` unless `EINVOICE_SAPI_CLIENT` says otherwise). A client is built when first used and then reused. It needs all of `base_url`, `client_id`, `client_secret` and `participant_id`; with some missing it throws a `ConfigurationException` naming them, and a wrong `participant_id` throws the core's `InvalidArgumentException`. Every other key is optional: `token_endpoint`, `scope`, `extra_headers`, `token_refresh_margin_seconds`, `max_document_bytes`, `max_response_bytes` and `allow_insecure_http` are the `SapiOptions` of the core.

### HTTP services and token store

The client speaks PSR-18 and PSR-17. For each service, in this order:

1. the container binding named in `sapi.http_client`, `sapi.request_factory`, `sapi.stream_factory` or `sapi.clock`;
2. the binding of `Psr\Http\Client\ClientInterface`, `Psr\Http\Message\RequestFactoryInterface`, `StreamFactoryInterface` or `Psr\Clock\ClockInterface`, if the application or a package bound one;
3. Guzzle: `GuzzleHttp\Client` (with a 30 second timeout) and `GuzzleHttp\Psr7\HttpFactory`; for the factories also the PSR-18 client itself when it is one. The clock falls back to the system clock.

If none is usable, using a client or the factory throws a `ConfigurationException` that says what to install or bind. An application that uses neither needs no HTTP client at all. A named client can set any of these keys, and `token_store`, for itself.

**Sharing tokens between processes.** By default (`sapi.token_store` = `memory`) tokens live in memory, per PHP process, so every queue worker and every web request fetches its own; providers rate-limit the token endpoint. Set it to `cache` to keep them in a Laravel cache store instead:

```php
// config/cache.php: a store only this application reads
'stores' => [
    'sapi_tokens' => ['driver' => 'redis', 'connection' => 'cache'],
],

// config/einvoice.php
'sapi' => [
    'token_store' => 'cache',
    'token_cache' => ['store' => 'sapi_tokens', 'prefix' => 'einvoice.sapi_token.'],
],
```

`Martive\EInvoiceLaravel\Sapi\CacheTokenStore` does the work; `sapi.token_store` also takes the name of your own binding implementing `TokenStore`.

**An access token is a credential.** Whoever reads it can act as your company at the provider until it expires. Use a cache store only your application reads, not a Redis or Memcached shared with other applications, and do not use the `file` store where others can read the files. Each entry expires with its token; the keys come from the token URL, client id and scope, never from the secret.

## Configuration reference

All optional. `config/einvoice.php` as published, comments shortened:

```php
return [
    'reader' => [
        'max_bytes' => 20 * 1024 * 1024,           // largest XML document the reader accepts
        'max_container_bytes' => 50 * 1024 * 1024, // largest PDF or ISDOCX; the XML inside is held to max_bytes
    ],
    'writer' => [
        'pretty_print' => false,
        'cii_guideline_id' => null,      // BT-24 written into CII; null: the invoice's own, else EN 16931
    ],
    'facturx' => [
        'allow_non_pdf_a' => false,      // FacturXWriter (experimental): accept a PDF that is not PDF/A
    ],
    'messages' => [
        'catalogues' => [],              // directories of your own <locale>.php catalogues (plain arrays), over the built-in cs, da, de, en, sk
    ],
    'render' => [
        'translations' => null,          // a directory of HTML view labels (<locale>.php, plain arrays), over the built-in cs, da, de, en, sk
    ],
    'validation' => [
        'preset' => 'peppol',            // "peppol": Validator::default(); "en16931": Validator::en16931()
        'sanity_rules' => false,         // add Extra\SanityRules (MRT-…, warnings)
        'sanity_max_days_ahead' => 7,    // MRT-001: how far in the future an issue date may lie
        'rule_sets' => [],               // RuleSet classes, run for every invoice
        'country_profiles' => [],        // CountryProfile classes
    ],
    'peppol' => [
        'network' => env('EINVOICE_PEPPOL_NETWORK', 'production'), // or "test"
        'dns' => env('EINVOICE_PEPPOL_DNS', 'native'),             // or "doh"
        'doh_endpoint' => 'https://cloudflare-dns.com/dns-query',  // with "doh"
        'require_dnssec' => false,                                 // with "doh"
        'trust_anchors' => [],                                     // PEM/DER file paths: Peppol root + SMP CA
        'require_trusted_signature' => false,
        'cache' => env('EINVOICE_PEPPOL_CACHE', 'none'),           // "none", "memory", "cache" or a binding
        'cache_store' => env('EINVOICE_PEPPOL_CACHE_STORE'),       // with "cache"; null: the default store
        'cache_prefix' => 'einvoice.peppol.',
        'cache_ttl' => 3600,
        'max_response_bytes' => 5 * 1024 * 1024,
        'sml_zone' => null,                                        // a private SML zone
        'http_client' => null,                                     // bindings; null: the interface's, else Guzzle
        'request_factory' => null,
        'clock' => null,
    ],
    'sapi' => [
        'default' => env('EINVOICE_SAPI_CLIENT', 'default'),
        'http_client' => null,           // binding names; null: the interface's binding, else Guzzle
        'request_factory' => null,
        'stream_factory' => null,
        'clock' => null,                 // null: the interface's binding, else the system clock
        'token_store' => env('EINVOICE_SAPI_TOKEN_STORE', 'memory'), // "memory", "cache" or a binding
        'token_cache' => [
            'store' => env('EINVOICE_SAPI_TOKEN_CACHE_STORE'),        // null: the default cache store
            'prefix' => 'einvoice.sapi_token.',
        ],
        'clients' => [
            'default' => [
                'base_url' => env('EINVOICE_SAPI_BASE_URL'),
                'client_id' => env('EINVOICE_SAPI_CLIENT_ID'),
                'client_secret' => env('EINVOICE_SAPI_CLIENT_SECRET'),
                'participant_id' => env('EINVOICE_SAPI_PARTICIPANT_ID'),
                // optional: token_endpoint ('/auth/token'), scope, extra_headers,
                // token_refresh_margin_seconds (60), max_document_bytes,
                // max_response_bytes, allow_insecure_http (false, only for a local mock),
                // and http_client, request_factory, stream_factory, clock, token_store
            ],
        ],
    ],
];
```

Laravel merges a published file with the package's at the top level only, so the package itself gives any nested key you delete the default shown here. A value of the wrong type throws a `ConfigurationException` naming the key.

## Supported versions

| | Versions |
|---|---|
| PHP | 8.2 to 8.5 |
| Laravel | 12.x, 13.x (13.x needs PHP 8.3 or newer) |
| martive/einvoice | 0.3.x |

Laravel 11 is not supported: its security support ended in March 2026.

CI runs the tests on every supported PHP and Laravel combination, plus a run with the lowest allowed dependencies.

## Licence

MIT. See [LICENSE](LICENSE).

---

Built by [Martive](https://martive.sk), the team behind Filetica.
