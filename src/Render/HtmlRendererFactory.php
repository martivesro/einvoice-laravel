<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel\Render;

use Martive\EInvoice\Render\HtmlRenderer;
use Martive\EInvoice\Render\Locale;
use Martive\EInvoice\Render\UnknownLocaleException;

/**
 * Gives the library's HtmlRenderer for a locale, by default the
 * application's current one (App::getLocale()). A locale without labels
 * (neither built in nor in the configured directory) falls back to English
 * instead of throwing, so a view never fails because of the user's language.
 *
 *     $html = app(HtmlRendererFactory::class)->forLocale()->renderFragment($invoice);
 */
final class HtmlRendererFactory
{
    /** @var array<string, HtmlRenderer> by requested locale */
    private array $renderers = [];

    public function __construct(
        /** @var \Closure(): string the current locale */
        private readonly \Closure $currentLocale,
        /** A directory of label files of your own (<locale>.php), searched before the built-in ones. */
        private readonly ?string $directory = null,
    ) {}

    /** The renderer for the locale ("sk", "sk_SK", "sk-SK"); the current locale when null. */
    public function forLocale(?string $locale = null): HtmlRenderer
    {
        $locale ??= ($this->currentLocale)();

        return $this->renderers[$locale] ??= new HtmlRenderer($this->locale($locale));
    }

    private function locale(string $code): Locale
    {
        try {
            return Locale::load($code, $this->directory);
        } catch (UnknownLocaleException) {
            return Locale::load(Locale::DEFAULT, $this->directory);
        }
    }
}
