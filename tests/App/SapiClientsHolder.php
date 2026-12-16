<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel\Tests\App;

use Martive\EInvoice\Country\Sk\Sapi\SapiClient;
use Martive\EInvoiceLaravel\Attributes\Sapi;

/** Asks for the default client by type and for a named one by attribute, as an application would. */
final readonly class SapiClientsHolder
{
    public function __construct(
        public SapiClient $sapiClient,
        #[Sapi('acme')]
        public SapiClient $acmeSapiClient,
        #[Sapi]
        public SapiClient $defaultByAttribute,
    ) {}
}
