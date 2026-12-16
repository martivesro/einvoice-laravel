<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel\Attributes;

use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Container\ContextualAttribute;
use Martive\EInvoice\Country\Sk\Sapi\SapiClient;
use Martive\EInvoiceLaravel\Sapi\SapiClients;

/**
 * Injects a configured SAPI-SK client by name, like Laravel's own
 * #[Cache('redis')] or #[Storage('s3')]:
 *
 *     public function __construct(#[Sapi('acme')] private SapiClient $acme) {}
 *
 * Without a name, the default client ("einvoice.sapi.default").
 */
#[\Attribute(\Attribute::TARGET_PARAMETER)]
final readonly class Sapi implements ContextualAttribute
{
    public function __construct(
        /** A key of "einvoice.sapi.clients"; the default client when null. */
        public ?string $client = null,
    ) {}

    public static function resolve(self $attribute, Container $container): SapiClient
    {
        return $container->make(SapiClients::class)->client($attribute->client);
    }
}
