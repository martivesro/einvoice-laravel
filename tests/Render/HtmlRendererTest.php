<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel\Tests\Render;

use Illuminate\Support\Facades\Blade;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Render\HtmlRenderer;
use Martive\EInvoice\Validation\Validator;
use Martive\EInvoiceLaravel\Render\HtmlRendererFactory;
use Martive\EInvoiceLaravel\Tests\TestCase;

final class HtmlRendererTest extends TestCase
{
    private const SK_FOOTER = 'Zobrazenie údajov elektronickej faktúry na čítanie.';
    private const EN_FOOTER = 'A view of the data in the electronic invoice, made for reading.';

    public function testTheRendererSpeaksTheApplicationLocale(): void
    {
        $this->app?->setLocale('sk');

        $html = $this->service(HtmlRenderer::class)->renderFragment($this->invoice());

        self::assertStringContainsString('lang="sk"', $html);
        self::assertStringContainsString(self::SK_FOOTER, $html);
    }

    public function testTheRendererIsNotSharedSoTheLocaleCanChange(): void
    {
        $this->app?->setLocale('sk');
        $this->service(HtmlRenderer::class);
        $this->app?->setLocale('en');

        self::assertStringContainsString(self::EN_FOOTER, $this->service(HtmlRenderer::class)->renderFragment($this->invoice()));
    }

    public function testALocaleWithoutLabelsFallsBackToEnglish(): void
    {
        $this->app?->setLocale('fr');

        self::assertStringContainsString(self::EN_FOOTER, $this->service(HtmlRenderer::class)->render($this->invoice()));
        self::assertStringContainsString(self::EN_FOOTER, $this->service(HtmlRendererFactory::class)->forLocale('../../etc/passwd')->renderFragment($this->invoice()));
    }

    public function testAnExplicitLocaleAndLabelsOfYourOwn(): void
    {
        $this->configure(['render.translations' => __DIR__ . '/../Fixtures/render']);
        $factory = $this->service(HtmlRendererFactory::class);

        self::assertStringContainsString(self::SK_FOOTER, $factory->forLocale('sk_SK')->renderFragment($this->invoice()));
        $german = $factory->forLocale('de')->renderFragment($this->invoice());
        self::assertStringContainsString('Testfußzeile', $german);
        self::assertStringContainsString('lang="de"', $german);
    }

    public function testTheBladeComponentRendersTheFragmentOnce(): void
    {
        $invoice = $this->invoice(\str_replace('Vzorový dodávateľ s.r.o.', 'Dodávateľ &amp; syn &lt;b&gt;', self::fixture('invoice.xml')));

        $html = Blade::render('<main><x-einvoice-invoice :invoice="$invoice" /></main>', ['invoice' => $invoice]);

        self::assertStringStartsWith('<main><article class="einvoice"', $html);
        self::assertStringContainsString('Dodávateľ &amp; syn &lt;b&gt;', $html, 'Escaped by the renderer, once.');
        self::assertStringNotContainsString('&amp;amp;', $html);
        self::assertStringNotContainsString('<b>', $html);
        self::assertStringNotContainsString('<style', $html, 'No inline style: the fragment fits a strict CSP.');
        self::assertStringNotContainsString('<script', $html);
    }

    public function testTheBladeComponentTakesAReportAndALocale(): void
    {
        $invoice = $this->invoice(self::fixture('invoice-wrong-total.xml'));
        $report = $this->service(Validator::class)->validate($invoice);

        $html = Blade::render('<x-einvoice-invoice :invoice="$invoice" :report="$report" locale="sk" />', ['invoice' => $invoice, 'report' => $report]);

        self::assertStringContainsString(self::SK_FOOTER, $html);
        self::assertStringContainsString('BR-CO-15', $html);
    }

    private function invoice(?string $xml = null): Invoice
    {
        return $this->service(InvoiceReader::class)->read($xml ?? self::fixture('invoice.xml'))->invoice;
    }
}
