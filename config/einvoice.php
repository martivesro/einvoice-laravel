<?php

declare(strict_types=1);

/*
 * Configuration of martive/einvoice-laravel. Every key is optional: a
 * missing key takes the default shown here.
 */
return [

    /*
     * The InvoiceReader. Larger input is refused before it is parsed.
     */
    'reader' => [
        // Largest XML document, in bytes (20 MiB).
        'max_bytes' => 20 * 1024 * 1024,
        // Largest PDF or ISDOCX file, in bytes (50 MiB). The XML inside is held to max_bytes.
        'max_container_bytes' => 50 * 1024 * 1024,
    ],

    /*
     * The InvoiceWriter.
     */
    'writer' => [
        // Indent the XML it produces.
        'pretty_print' => false,
        // The specification identifier (BT-24) written into CII
        // (InvoiceWriter::write($invoice, Format::Cii)) in place of the
        // invoice's own, e.g. a CIUS or Factur-X profile. null: the
        // invoice's own, else EN 16931 ("urn:cen.eu:en16931:2017"). UBL is
        // not affected.
        'cii_guideline_id' => null,
    ],

    /*
     * The FacturXWriter (experimental in the library: its API may change in
     * a minor release). It turns a PDF/A into a Factur-X / ZUGFeRD hybrid.
     * The largest PDF it accepts is reader.max_container_bytes.
     */
    'facturx' => [
        // Write a hybrid from a PDF that is not PDF/A. The result is not a
        // conformant Factur-X file.
        'allow_non_pdf_a' => false,
    ],

    /*
     * The MessageTranslator, which puts validation findings into the
     * application's locale (the EInvoice rule, einvoice:inspect and the HTML
     * view use it). Built in for every rule: cs, da, de, en, sk. A regional
     * locale falls back to its language ("de_AT" -> "de"), anything without
     * a translation stays English.
     */
    'messages' => [
        // Directories of your own catalogues (one <locale>.php per language),
        // added on top of the built-in ones; where both have a key, yours
        // wins. Only files named after a locale are read, and each must be
        // nothing but `return ['rule key' => 'template', ...];` with constant
        // strings: a file with any other code is never run and throws a
        // MessageException when the translator is first used.
        'catalogues' => [
            // resource_path('einvoice/messages'),
        ],
    ],

    /*
     * The HTML view of an invoice (HtmlRendererFactory, HtmlRenderer and the
     * <x-einvoice-invoice> Blade component). Built-in labels: cs, da, de,
     * en, sk; a regional locale falls back to its language, any other locale
     * to English. The findings of a report are translated by the
     * MessageTranslator above.
     */
    'render' => [
        // A directory of label files of your own (<locale>.php), searched
        // before the built-in ones: a file of yours replaces the built-in one
        // of its language, and the keys it lacks come from English. Like a
        // catalogue, it must be a plain array of constant strings; one with
        // other code is never run and throws an UnknownLocaleException.
        // null: the built-in ones only.
        'translations' => null,
    ],

    /*
     * The Validator.
     */
    'validation' => [
        // "peppol": Validator::default() (EN 16931, Peppol BIS Billing 3.0 and
        // the seller country's rules). "en16931": Validator::en16931()
        // (EN 16931 only, no Peppol and no country rules).
        'preset' => 'peppol',

        // Add the library's own plausibility checks (Extra\SanityRules, rule
        // ids MRT-…, all warnings).
        'sanity_rules' => false,
        // With sanity_rules: how many days in the future an issue date may
        // lie before MRT-001 warns.
        'sanity_max_days_ahead' => 7,

        // Your own rule sets (classes implementing Martive\EInvoice\Validation\RuleSet),
        // run for every invoice. Resolved from the container. A country's
        // rule set (Martive\EInvoice\Country\CountryRuleSet) is skipped here:
        // its profile runs it.
        'rule_sets' => [
            // App\EInvoice\OurRules::class,
        ],

        // Your own country profiles (classes implementing
        // Martive\EInvoice\Country\CountryProfile), registered after the
        // library's: one for a country that already has a profile replaces it.
        // Resolved from the container.
        'country_profiles' => [
            // App\EInvoice\CzechProfile::class,
        ],
    ],

    /*
     * The Peppol participant lookup (ParticipantLookup): SML over DNS, then
     * the participant's SMP over HTTPS. Nothing is looked up until you call
     * it.
     */
    'peppol' => [
        // "production" or "test".
        'network' => env('EINVOICE_PEPPOL_NETWORK', 'production'),

        // "native": PHP's dns_get_record(). "doh": DNS over HTTPS through the
        // HTTP client below (the resolver learns which participants you look up).
        'dns' => env('EINVOICE_PEPPOL_DNS', 'native'),
        // With "doh": the JSON endpoint, e.g. "https://dns.google/resolve".
        'doh_endpoint' => 'https://cloudflare-dns.com/dns-query',
        // With "doh": refuse answers without the DNSSEC "AD" flag.
        'require_dnssec' => false,

        // Paths of the PEM (or DER) files the SMP signing certificate must
        // chain to: the Peppol root CA and the SMP CA of the network, from
        // OpenPeppol. The library does not ship them. Empty: the signature
        // is checked, but not who made it.
        'trust_anchors' => [
            // storage_path('peppol/root-g3.pem'),
            // storage_path('peppol/smp-ca-g3.pem'),
        ],
        // Throw unless the signature chains to the trust anchors. Set it
        // (with trust_anchors) when you act on the endpoint.
        'require_trusted_signature' => false,

        // Where answers are kept: "none", "memory" (per PHP process),
        // "cache" (a Laravel cache store) or the name of a container binding
        // implementing Martive\EInvoice\Peppol\Lookup\LookupCache.
        'cache' => env('EINVOICE_PEPPOL_CACHE', 'none'),
        // With "cache": a store from config/cache.php; null for the default store.
        'cache_store' => env('EINVOICE_PEPPOL_CACHE_STORE'),
        'cache_prefix' => 'einvoice.peppol.',
        // How long answers are kept, in seconds.
        'cache_ttl' => 3600,

        // The largest SMP answer read, in bytes.
        'max_response_bytes' => 5 * 1024 * 1024,
        // A DNS zone of your own instead of the network's (a private test SML).
        'sml_zone' => null,

        // Container bindings, as for SAPI-SK below. null: the interface's
        // binding, else Guzzle with redirects off and a 10-second timeout.
        // A client of your own must not follow redirects: the lookup refuses
        // SMP redirects, as the specification says.
        'http_client' => null,      // Psr\Http\Client\ClientInterface
        'request_factory' => null,  // Psr\Http\Message\RequestFactoryInterface
        'clock' => null,            // Psr\Clock\ClockInterface
    ],

    /*
     * SAPI-SK, the API of Slovak Peppol providers.
     */
    'sapi' => [
        // The client injected as Martive\EInvoice\Country\Sk\Sapi\SapiClient:
        // one of the names under "clients".
        'default' => env('EINVOICE_SAPI_CLIENT', 'default'),

        // Container bindings for the HTTP services, used by SapiClientFactory
        // and by every client below unless a client sets its own. null: the
        // interface's binding if there is one, else Guzzle (a PSR-18 client
        // and, for the factories, GuzzleHttp\Psr7\HttpFactory). The clock
        // falls back to the system clock.
        'http_client' => null,      // Psr\Http\Client\ClientInterface
        'request_factory' => null,  // Psr\Http\Message\RequestFactoryInterface
        'stream_factory' => null,   // Psr\Http\Message\StreamFactoryInterface
        'clock' => null,            // Psr\Clock\ClockInterface

        // Where access tokens are kept: "memory" (per PHP process), "cache"
        // (a Laravel cache store, shared between processes) or the name of a
        // container binding implementing Martive\EInvoice\Country\Sk\Sapi\TokenStore.
        // Access tokens are credentials: use a store only this application reads.
        'token_store' => env('EINVOICE_SAPI_TOKEN_STORE', 'memory'),
        'token_cache' => [
            // A store from config/cache.php; null for the default store.
            'store' => env('EINVOICE_SAPI_TOKEN_CACHE_STORE'),
            'prefix' => 'einvoice.sapi_token.',
        ],

        // The clients. Each needs base_url, client_id, client_secret and
        // participant_id; a client whose four keys are all empty is not
        // configured, and resolving it throws. Every other key is optional.
        // Credentials come from the environment, never from this file.
        'clients' => [
            'default' => [
                // The provider's SAPI root including the "/sapi" prefix, e.g. "https://provider.example/sapi".
                'base_url' => env('EINVOICE_SAPI_BASE_URL'),
                'client_id' => env('EINVOICE_SAPI_CLIENT_ID'),
                'client_secret' => env('EINVOICE_SAPI_CLIENT_SECRET'),
                // The company the client acts for: "0245:<DIČ>" or a bare 10-digit DIČ.
                'participant_id' => env('EINVOICE_SAPI_PARTICIPANT_ID'),

                // SapiOptions, all optional:
                // 'token_endpoint' => '/auth/token',      // a path below base_url, or an absolute https URL
                // 'scope' => null,                         // e.g. "document:send document:receive"
                // 'extra_headers' => [],                   // e.g. ['X-Tenant' => 'acme']
                // 'token_refresh_margin_seconds' => 60,
                // 'max_document_bytes' => 20 * 1024 * 1024,
                // 'max_response_bytes' => 64 * 1024 * 1024,
                // 'allow_insecure_http' => false,          // only for a local mock server

                // Services of its own, overriding the ones above:
                // 'http_client' => null, 'request_factory' => null,
                // 'stream_factory' => null, 'clock' => null, 'token_store' => null,
            ],
        ],
    ],
];
