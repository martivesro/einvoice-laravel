<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel\Render;

use Martive\EInvoice\Render\HtmlRenderer;
use Martive\EInvoice\Render\Locale;
use Martive\EInvoice\Validation\Messages\MessageTranslator;

/**
 * Gives the library's HtmlRenderer for a locale, by default the
 * application's current one (App::getLocale()). The labels come from
 * Locale::load(), which falls back from the locale to its language to
 * English ("de_AT" → "de" → "en"), so a view never fails because of the
 * user's language. The findings of a report are put into the same language
 * by the MessageTranslator given here (the container's, with the
 * application's catalogues).
 *
 *     $html = app(HtmlRendererFactory::class)->forLocale()->renderFragment($invoice, $report);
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
        /** Translates the findings of a report; null: the library's built-in catalogues. */
        private readonly ?MessageTranslator $translator = null,
    ) {}

    /**
     * The renderer for the locale ("sk", "sk_SK", "sk-SK"); the current locale when null.
     *
     * @throws \Martive\EInvoice\Render\UnknownLocaleException a label file for the locale is not a plain array of strings
     */
    public function forLocale(?string $locale = null): HtmlRenderer
    {
        $locale ??= ($this->currentLocale)();

        return $this->renderers[$locale] ??= new HtmlRenderer(Locale::load($locale, $this->directory), $this->translator);
    }
}
