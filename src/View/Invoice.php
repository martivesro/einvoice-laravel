<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel\View;

use Illuminate\Container\Container;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use Illuminate\View\Component;
use Martive\EInvoice\Model\Invoice as InvoiceModel;
use Martive\EInvoice\Validation\ValidationReport;
use Martive\EInvoiceLaravel\Render\HtmlRendererFactory;

/**
 * The invoice as the library's HTML view, in the current locale:
 *
 *     <x-einvoice-invoice :invoice="$invoice" />
 *     <x-einvoice-invoice :invoice="$invoice" :report="$report" locale="sk" />
 *
 * The labels and the findings of the report are in the locale (the
 * findings through the container's MessageTranslator, with the
 * application's catalogues; a finding without a translation stays English).
 *
 * It renders HtmlRenderer::renderFragment(), which escapes every value
 * itself; the fragment is returned as HTML, so Blade does not escape it a
 * second time. The fragment has no inline styles or scripts: add
 * HtmlRenderer::stylesheet() to your page's CSS (see the README), or style
 * the classes yourself.
 */
final class Invoice extends Component
{
    public function __construct(
        public InvoiceModel $invoice,
        public ?ValidationReport $report = null,
        public ?string $locale = null,
    ) {}

    public function render(): Htmlable
    {
        $factory = Container::getInstance()->make(HtmlRendererFactory::class);

        return new HtmlString($factory->forLocale($this->locale)->renderFragment($this->invoice, $this->report));
    }
}
