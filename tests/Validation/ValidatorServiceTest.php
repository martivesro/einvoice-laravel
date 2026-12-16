<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel\Tests\Validation;

use Martive\EInvoice\Country\CountryProfiles;
use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Validation\RuleSet;
use Martive\EInvoice\Validation\Validator;
use Martive\EInvoiceLaravel\ConfigurationException;
use Martive\EInvoiceLaravel\EInvoiceServiceProvider;
use Martive\EInvoiceLaravel\Tests\App\ExtraRules;
use Martive\EInvoiceLaravel\Tests\App\TestCzechProfile;
use Martive\EInvoiceLaravel\Tests\App\TestCzechRules;
use Martive\EInvoiceLaravel\Tests\App\TestSlovakProfile;
use Martive\EInvoiceLaravel\Tests\App\TestSlovakRules;
use Martive\EInvoiceLaravel\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class ValidatorServiceTest extends TestCase
{
    public function testTheDefaultValidatorRunsTheLibraryDefault(): void
    {
        $report = $this->validator()->validate($this->invoice('invoice.xml'));

        self::assertTrue($report->isValid());
        self::assertSame(self::ids(Validator::default()), self::ids($this->validator()));
        self::assertSame(CountryProfiles::builtIn()->countryCodes(), $this->service(CountryProfiles::class)->countryCodes());
    }

    public function testFatalFindingsMakeTheReportInvalid(): void
    {
        $report = $this->validator()->validate($this->invoice('invoice-wrong-total.xml'));

        self::assertFalse($report->isValid());
        self::assertTrue($report->hasRule('BR-CO-15'));
    }

    public function testSanityRulesAreOffByDefault(): void
    {
        self::assertFalse($this->validator()->validate($this->invoice('invoice.xml'))->hasRule('MRT-003'));
    }

    public function testSanityRulesAreAddedWhenEnabled(): void
    {
        $this->configure(['validation.sanity_rules' => true]);

        $report = $this->validator()->validate($this->invoice('invoice.xml'));

        // The fixture's IBAN has wrong check digits on purpose.
        self::assertTrue($report->hasRule('MRT-003'));
        self::assertTrue($report->isValid(), 'Sanity rules only warn.');
    }

    public function testSanityMaxDaysAheadIsPassedOn(): void
    {
        $this->configure(['validation.sanity_rules' => true, 'validation.sanity_max_days_ahead' => 100_000]);

        self::assertFalse($this->validator()->validate($this->invoice('invoice.xml'))->hasRule('MRT-001'));
    }

    public function testTheEn16931PresetLeavesOutPeppolAndCountryRules(): void
    {
        $this->configure(['validation.preset' => 'en16931']);

        self::assertSame(self::ids(Validator::en16931()), self::ids($this->validator()));
    }

    public function testAnUnknownPresetIsRejected(): void
    {
        $this->configure(['validation.preset' => 'schematron']);

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('The option "einvoice.validation.preset" must be "peppol" or "en16931", "schematron" given.');
        $this->validator();
    }

    public function testRuleSetsAndProfilesFromTheConfigurationArePickedUp(): void
    {
        $this->configure([
            'validation.rule_sets' => [ExtraRules::class],
            'validation.country_profiles' => [TestCzechProfile::class],
        ]);

        $report = $this->validator()->validate($this->invoice('invoice.xml'));

        self::assertCount(1, $report->forRule('APP-002'));
        self::assertSame([...CountryProfiles::builtIn()->countryCodes(), 'CZ'], $this->service(CountryProfiles::class)->countryCodes());
        self::assertFalse($report->hasRule('APP-CZ-001'), 'Czech rules run for Czech sellers only.');
    }

    public function testTaggedBindingsArePickedUp(): void
    {
        $app = $this->app ?? throw new \LogicException('No application.');
        $app->tag([ExtraRules::class], EInvoiceServiceProvider::RULE_SET_TAG);
        $app->tag([TestCzechProfile::class], EInvoiceServiceProvider::COUNTRY_PROFILE_TAG);

        self::assertTrue($this->validator()->validate($this->invoice('invoice.xml'))->hasRule('APP-002'));
        self::assertNotNull($this->service(CountryProfiles::class)->for('cz'));
    }

    public function testAProfileReplacesTheBuiltInOneForItsCountry(): void
    {
        $this->configure(['validation.country_profiles' => [TestSlovakProfile::class]]);

        $report = $this->validator()->validate($this->invoice('invoice.xml'));

        self::assertInstanceOf(TestSlovakProfile::class, $this->service(CountryProfiles::class)->for('SK'));
        self::assertCount(1, $report->forRule('APP-SK-001'));
        self::assertNotContains(TestSlovakRules::class, \array_map(static fn(RuleSet $set): string => $set::class, $this->validator()->ruleSets()));
    }

    public static function presets(): \Generator
    {
        yield 'peppol' => ['peppol'];
        yield 'en16931' => ['en16931'];
    }

    #[DataProvider('presets')]
    public function testACountryRuleSetIsNeverAppendedOnItsOwn(string $preset): void
    {
        // Listed or tagged by mistake: appended, it would run for every invoice.
        $this->configure(['validation.preset' => $preset, 'validation.rule_sets' => [TestSlovakRules::class, ExtraRules::class]]);
        $app = $this->app ?? throw new \LogicException('No application.');
        $app->tag([TestCzechRules::class], EInvoiceServiceProvider::RULE_SET_TAG);

        $report = $this->validator()->validate($this->invoice('invoice.xml'));

        self::assertFalse($report->hasRule('APP-SK-001'));
        self::assertFalse($report->hasRule('APP-CZ-001'));
        self::assertTrue($report->hasRule('APP-002'));
    }

    public function testAClassThatIsNoRuleSetIsRejected(): void
    {
        $this->configure(['validation.rule_sets' => [TestCzechProfile::class]]);

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('A rule set must implement Martive\EInvoice\Validation\RuleSet, ' . TestCzechProfile::class . ' given.');
        $this->validator();
    }

    public function testAClassThatIsNoProfileIsRejected(): void
    {
        $this->configure(['validation.country_profiles' => [ExtraRules::class]]);

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('A country profile must implement Martive\EInvoice\Country\CountryProfile, ' . ExtraRules::class . ' given.');
        $this->validator();
    }

    private function validator(): Validator
    {
        return $this->service(Validator::class);
    }

    private function invoice(string $fixture): \Martive\EInvoice\Model\Invoice
    {
        return $this->service(InvoiceReader::class)->read(self::fixture($fixture))->invoice;
    }

    /** @return list<string> */
    private static function ids(Validator $validator): array
    {
        return \array_map(static fn(RuleSet $set): string => $set->id(), $validator->ruleSets());
    }
}
