<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel\Tests\Validation;

use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Validation\Finding;
use Martive\EInvoice\Validation\ValidationReport;
use Martive\EInvoice\Validation\Validator;
use Martive\EInvoiceLaravel\Tests\App\ExtraRules;
use Martive\EInvoiceLaravel\Tests\App\TestSlovakProfile;
use Martive\EInvoiceLaravel\Tests\TestCase;

/**
 * A document that claims XRechnung in BT-24 gets the XRechnung rules instead
 * of the Peppol rules, as with Validator::default(): the bridge's validator
 * hands its CountryProfiles to the Peppol rules too.
 */
final class XRechnungRoutingTest extends TestCase
{
    public function testAValidXRechnungIsValidAsWithTheLibraryDefault(): void
    {
        $invoice = $this->invoice(self::fixture('de-xrechnung.xml'));

        $report = $this->service(Validator::class)->validate($invoice);

        self::assertSame(self::findings(Validator::default()->validate($invoice)), self::findings($report));
        self::assertSame([], $report->ruleIds());
        // What the Peppol rules would say about it, run on their own.
        self::assertFalse($report->hasRule('PEPPOL-EN16931-R004'));
    }

    public function testTheXRechnungRulesRun(): void
    {
        $invoice = $this->invoice((string) \preg_replace('#<cbc:BuyerReference>.*?</cbc:BuyerReference>#', '', self::fixture('de-xrechnung.xml')));

        $report = $this->service(Validator::class)->validate($invoice);

        self::assertSame(self::findings(Validator::default()->validate($invoice)), self::findings($report));
        self::assertTrue($report->hasRule('BR-DE-15'));
        self::assertFalse($report->hasRule('PEPPOL-EN16931-R004'));
    }

    public function testTheRoutingHoldsWithProfilesAndRuleSetsOfYourOwn(): void
    {
        $this->configure([
            'validation.country_profiles' => [TestSlovakProfile::class],
            'validation.rule_sets' => [ExtraRules::class],
        ]);
        $invoice = $this->invoice(self::fixture('de-xrechnung.xml'));

        $report = $this->service(Validator::class)->validate($invoice);

        self::assertFalse($report->hasRule('PEPPOL-EN16931-R004'));
        self::assertSame([], \array_values(\array_filter($report->ruleIds(), static fn(string $id): bool => !\str_starts_with($id, 'APP-'))));
    }

    private function invoice(string $xml): Invoice
    {
        return $this->service(InvoiceReader::class)->read($xml)->invoice;
    }

    /** @return list<string> */
    private static function findings(ValidationReport $report): array
    {
        return \array_map(static fn(Finding $finding): string => (string) $finding, $report->findings);
    }
}
