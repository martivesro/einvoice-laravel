<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel\Tests\Messages;

use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Validation\Messages\MessageException;
use Martive\EInvoice\Validation\Messages\MessageTranslator;
use Martive\EInvoice\Validation\Validator;
use Martive\EInvoiceLaravel\Tests\TestCase;

final class MessageTranslatorTest extends TestCase
{
    public function testTheBuiltInCataloguesByDefault(): void
    {
        $finding = $this->finding();

        $translator = $this->service(MessageTranslator::class);

        self::assertSame($translator, $this->service(MessageTranslator::class));
        self::assertStringStartsWith('Celková suma faktúry s DPH (BT-112)', $translator->translate($finding, 'sk'));
        self::assertSame($finding->message, $translator->translate($finding, 'en'));
        self::assertSame($finding->message, $translator->translate($finding, 'fr'), 'No catalogue: English.');
    }

    public function testCataloguesFromTheConfigurationWin(): void
    {
        $this->configure(['messages.catalogues' => [__DIR__ . '/../Fixtures/messages']]);

        $translator = $this->service(MessageTranslator::class);

        self::assertSame('Súčet nesedí.', $translator->translate($this->finding(), 'sk'));
        self::assertNotNull($translator->catalogue()->template('sk', 'BR-02'), 'The built-in catalogue is still there.');
    }

    public function testADirectoryWithoutCataloguesFailsWhenTheTranslatorIsBuilt(): void
    {
        $this->configure(['messages.catalogues' => [__DIR__ . '/../Fixtures']]);

        $this->expectException(MessageException::class);
        $this->service(MessageTranslator::class);
    }

    private function finding(): \Martive\EInvoice\Validation\Finding
    {
        $invoice = $this->service(InvoiceReader::class)->read(self::fixture('invoice-wrong-total.xml'))->invoice;
        $findings = $this->service(Validator::class)->validate($invoice)->forRule('BR-CO-15');
        self::assertCount(1, $findings);

        return $findings[0];
    }
}
