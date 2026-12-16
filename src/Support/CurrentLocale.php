<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel\Support;

use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Foundation\Application;

/**
 * The application's current locale (App::getLocale()), or "en" outside a
 * Laravel application or when none is set.
 *
 * @internal
 */
final class CurrentLocale
{
    public const FALLBACK = 'en';

    public static function of(Container $container): string
    {
        $locale = $container instanceof Application ? $container->getLocale() : '';

        return $locale !== '' ? $locale : self::FALLBACK;
    }
}
