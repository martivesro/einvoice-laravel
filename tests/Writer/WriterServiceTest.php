<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel\Tests\Writer;

use Martive\EInvoice\Exception\UnsupportedPdfException;
use Martive\EInvoice\Exception\UnwritableInvoiceException;
use Martive\EInvoice\Format;
use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Writer\Cii\CiiGuideline;
use Martive\EInvoice\Writer\Pdf\FacturXWriter;
use Martive\EInvoiceLaravel\Tests\App\MinimalPdf;
use Martive\EInvoiceLaravel\Tests\App\Services;
use Martive\EInvoiceLaravel\Tests\TestCase;

final class WriterServiceTest extends TestCase
{
    public function testWritesWhatTheReaderReadsBack(): void
    {
        $services = $this->services();
        $original = $services->reader->read(self::fixture('invoice.xml'))->invoice;

        $xml = $services->writer->write($original);
        $again = $services->reader->read($xml);

        self::assertSame(Format::UblInvoice, $again->format);
        self::assertSame($original->number, $again->invoice->number);
        self::assertSame((string) $original->totals->payable, (string) $again->invoice->totals->payable);
        self::assertSame($original->attachments[0]->content(), $again->invoice->attachments[0]->content());
        // The fixture wraps its base64 attachment over two lines, the writer
        // does not; from then on read -> write -> read is stable.
        self::assertEquals($again->invoice, $services->reader->read($services->writer->write($again->invoice))->invoice);
        self::assertStringNotContainsString("\n  <cbc:", $xml, 'Not indented by default.');
    }

    public function testConvertsACiiInvoiceToUbl(): void
    {
        $services = $this->services();
        $cii = $services->reader->read(self::fixture('invoice-cii.xml'));
        self::assertSame(Format::Cii, $cii->format);

        $ubl = $services->reader->read($services->writer->write($cii->invoice));

        self::assertSame(Format::UblInvoice, $ubl->format);
        self::assertSame($cii->invoice->number, $ubl->invoice->number);
        self::assertSame((string) $cii->invoice->totals->payable, (string) $ubl->invoice->totals->payable);
    }

    public function testAGrossPriceAloneGetsTheDiscountUblNeeds(): void
    {
        $services = $this->services();
        $cii = $services->reader->read(self::withGrossPrice('50.00'))->invoice;

        $ubl = $services->writer->write($cii);

        self::assertMatchesRegularExpression('~<cac:AllowanceCharge><cbc:ChargeIndicator>false</cbc:ChargeIndicator><cbc:Amount currencyID="EUR">0\.00</cbc:Amount><cbc:BaseAmount currencyID="EUR">50\.00</cbc:BaseAmount>~', $ubl);
        self::assertSame((string) $cii->totals->payable, (string) $services->reader->read($ubl)->invoice->totals->payable);
    }

    public function testAGrossPriceBelowTheNetPriceCannotBeWrittenAsUbl(): void
    {
        $services = $this->services();
        $cii = $services->reader->read(self::withGrossPrice('40.00'))->invoice;

        self::assertSame(Format::Cii, $services->reader->read($services->writer->write($cii, Format::Cii))->format, 'CII has a place for it.');
        $this->expectException(UnwritableInvoiceException::class);
        $services->writer->write($cii);
    }

    public function testWritesACreditNoteAsACreditNote(): void
    {
        $services = $this->services();
        $creditNote = $services->reader->read(self::fixture('credit-note.xml'))->invoice;

        $again = $services->reader->read($services->writer->write($creditNote));

        self::assertSame(Format::UblCreditNote, $again->format);
        self::assertTrue($again->invoice->isCreditNote);
        self::assertSame($creditNote->number, $again->invoice->number);
    }

    public function testPrettyPrintIsConfigurable(): void
    {
        $services = $this->services(['writer' => ['pretty_print' => true]]);
        $invoice = $services->reader->read(self::fixture('invoice.xml'))->invoice;

        $xml = $services->writer->write($invoice);

        self::assertStringContainsString("\n  <cbc:", $xml);
        self::assertSame($invoice->number, $services->reader->read($xml)->invoice->number);
    }

    public function testWritesCii(): void
    {
        $services = $this->services();
        $original = $services->reader->read(self::fixture('invoice.xml'))->invoice;

        $cii = $services->writer->write($original, Format::Cii);
        $again = $services->reader->read($cii);

        self::assertSame(Format::Cii, $again->format);
        self::assertSame($original->number, $again->invoice->number);
        self::assertSame((string) $original->totals->payable, (string) $again->invoice->totals->payable);
        self::assertStringNotContainsString("\n  <rsm:", $cii, 'Not indented by default.');
    }

    public function testTheCiiGuidelineIsConfigurable(): void
    {
        $services = $this->services(['writer' => ['cii_guideline_id' => 'urn:cen.eu:en16931:2017#compliant#urn:vzorova-firma.example:cius']]);
        $invoice = $services->reader->read(self::fixture('invoice.xml'))->invoice;

        $cii = $services->writer->write($invoice, Format::Cii);

        self::assertSame('urn:cen.eu:en16931:2017#compliant#urn:vzorova-firma.example:cius', $services->reader->read($cii)->invoice->customizationId);
        self::assertSame($invoice->customizationId, $services->reader->read($services->writer->write($invoice))->invoice->customizationId, 'UBL keeps the invoice\'s own.');
    }

    public function testWithoutAGuidelineCiiGetsTheInvoicesOwn(): void
    {
        $services = $this->services(['writer' => ['pretty_print' => true]]);
        $invoice = $services->reader->read(self::fixture('invoice.xml'))->invoice;

        $cii = $services->writer->write($invoice, Format::Cii);

        self::assertSame($invoice->customizationId ?? CiiGuideline::EN16931, $services->reader->read($cii)->invoice->customizationId);
        self::assertStringContainsString("\n  <rsm:", $cii, 'pretty_print applies to CII too.');
    }

    public function testFacturXWriterEmbedsTheInvoiceInAPdfA(): void
    {
        $reader = $this->service(InvoiceReader::class);
        $invoice = $reader->read(self::fixture('invoice.xml'))->invoice;

        $hybrid = $this->service(FacturXWriter::class)->fromInvoice(MinimalPdf::build(pdfA: true), $invoice);

        self::assertTrue($hybrid->claimsPdfA3());
        $again = $reader->read($hybrid->bytes);
        self::assertSame('factur-x.xml', $again->containerEntry);
        self::assertSame($invoice->number, $again->invoice->number);
    }

    public function testFacturXWriterRefusesAPdfThatIsNotPdfA(): void
    {
        $invoice = $this->service(InvoiceReader::class)->read(self::fixture('invoice.xml'))->invoice;

        $this->expectException(UnsupportedPdfException::class);
        $this->service(FacturXWriter::class)->fromInvoice(MinimalPdf::build(pdfA: false), $invoice);
    }

    public function testFacturXWriterCanBeAllowedNonPdfA(): void
    {
        $this->configure(['facturx' => ['allow_non_pdf_a' => true]]);
        $invoice = $this->service(InvoiceReader::class)->read(self::fixture('invoice.xml'))->invoice;

        $hybrid = $this->service(FacturXWriter::class)->fromInvoice(MinimalPdf::build(pdfA: false), $invoice);

        self::assertNull($hybrid->pdfA);
        self::assertSame($invoice->number, $this->service(InvoiceReader::class)->read($hybrid->bytes)->invoice->number);
    }

    /** The CII fixture with a gross price (BT-148) but no price discount (BT-147) on its first line, net price 50.00. */
    private static function withGrossPrice(string $gross): string
    {
        $xml = self::fixture('invoice-cii.xml');
        $net = "<ram:NetPriceProductTradePrice>\n          <ram:ChargeAmount>50.00</ram:ChargeAmount>";
        self::assertStringContainsString($net, $xml);

        return \str_replace($net, '<ram:GrossPriceProductTradePrice><ram:ChargeAmount>' . $gross . '</ram:ChargeAmount></ram:GrossPriceProductTradePrice>' . $net, $xml);
    }

    /** @param array<string, mixed> $config */
    private function services(array $config = []): Services
    {
        $this->configure($config);

        return $this->service(Services::class);
    }
}
