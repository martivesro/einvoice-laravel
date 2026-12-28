<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel\Tests\Rules;

use Illuminate\Contracts\Validation\Factory;
use Illuminate\Http\UploadedFile;
use Martive\EInvoiceLaravel\Rules\EInvoice;
use Martive\EInvoiceLaravel\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class EInvoiceRuleTest extends TestCase
{
    /** @var list<string> */
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            @\unlink($file);
        }
        $this->tempFiles = [];
        parent::tearDown();
    }

    public function testAReadableInvoiceStringPasses(): void
    {
        self::assertSame([], $this->errors(self::fixture('invoice.xml'), new EInvoice()));
    }

    public function testWithoutValidateAnInvalidButReadableInvoicePasses(): void
    {
        self::assertSame([], $this->errors(self::fixture('invoice-wrong-total.xml'), new EInvoice()));
    }

    public function testNullAndTheEmptyStringPass(): void
    {
        self::assertSame([], $this->errors(null, new EInvoice(validate: true)));
        self::assertSame([], $this->errors('', new EInvoice(validate: true)));
    }

    public function testRequiredMakesAValueMandatory(): void
    {
        self::assertSame(['The invoice field is required.'], $this->errors(null, 'required', new EInvoice()));
    }

    /** @return iterable<string, array{string, string}> */
    public static function unreadable(): iterable
    {
        yield 'not XML' => ['just text', 'The invoice is not well-formed XML, and not a PDF or ISDOCX holding an e-invoice.'];
        yield 'a DOCTYPE' => ['<?xml version="1.0"?><!DOCTYPE x [<!ENTITY a "b">]><x>&a;</x>', 'The invoice was refused: it is too large or could be an attack.'];
        yield 'XML, not an invoice' => ['<Order xmlns="urn:oasis:names:specification:ubl:schema:xsd:Order-2"/>', 'The invoice is not an e-invoice in a supported format.'];
        yield 'an unreadable amount' => [
            \str_replace('<cbc:PayableAmount currencyID="EUR">765.50', '<cbc:PayableAmount currencyID="EUR">seven', self::fixture('invoice.xml')),
            'The invoice holds an amount or a date that cannot be read.',
        ];
    }

    #[DataProvider('unreadable')]
    public function testAnUnreadableStringGivesOneMessageForItsCause(string $bytes, string $message): void
    {
        self::assertSame([$message], $this->errors($bytes, new EInvoice(validate: true)));
    }

    public function testWithValidateEachFatalFindingIsAMessage(): void
    {
        $errors = $this->errors(self::fixture('invoice-wrong-total.xml'), new EInvoice(validate: true));

        // The order of findings is the core's business, not this package's.
        \sort($errors);
        self::assertCount(2, $errors);
        self::assertStringStartsWith('The invoice breaks rule BR-CO-15: The invoice total with VAT (BT-112) is 865.51', $errors[0]);
        self::assertStringStartsWith('The invoice breaks rule BR-CO-16: ', $errors[1]);
    }

    public function testValidIsTheShortForm(): void
    {
        $rule = EInvoice::valid(maxFindings: 5);

        self::assertTrue($rule->validate);
        self::assertSame(5, $rule->maxFindings);
        self::assertCount(2, $this->errors(self::fixture('invoice-wrong-total.xml'), $rule));
    }

    public function testWithValidateWarningsDoNotCount(): void
    {
        $this->configure(['validation.sanity_rules' => true]);

        self::assertSame([], $this->errors(self::fixture('invoice.xml'), new EInvoice(validate: true)));
    }

    public function testMaxFindingsCapsTheMessagesAndCountsTheRest(): void
    {
        // The ISDOC fixture is readable but far from EN 16931: many fatal findings.
        $errors = $this->errors(self::fixture('invoice.isdoc'), new EInvoice(validate: true, maxFindings: 3));

        self::assertCount(4, $errors);
        self::assertMatchesRegularExpression('/^The invoice breaks \d+ more rules\.$/', $errors[3]);
    }

    public function testOneMoreFindingIsSingular(): void
    {
        $errors = $this->errors(self::fixture('invoice-wrong-total.xml'), new EInvoice(validate: true, maxFindings: 1));

        self::assertCount(2, $errors);
        self::assertMatchesRegularExpression('/^The invoice breaks rule BR-CO-1[56]: /', $errors[0]);
        self::assertSame('The invoice breaks 1 more rule.', $errors[1]);
    }

    public function testAnUploadedFileIsReadWithoutItsPathEverAppearing(): void
    {
        $good = $this->upload(self::fixture('invoice.xml'));
        self::assertSame([], $this->errors($good, new EInvoice(validate: true)));

        $broken = $this->upload(self::fixture('invoice-wrong-total.xml'));
        self::assertSame([], $this->errors($broken, new EInvoice()));
        self::assertCount(2, $this->errors($broken, new EInvoice(validate: true)));

        $notXml = $this->upload('%PDF-1.7 but no invoice inside');
        self::assertCount(1, $this->errors($notXml, new EInvoice()));
        foreach ([$broken, $notXml] as $file) {
            foreach ($this->errors($file, new EInvoice(validate: true)) as $error) {
                self::assertStringNotContainsString($file->getPathname(), $error);
                self::assertStringNotContainsString(\basename($file->getPathname()), $error);
            }
        }
    }

    public function testWorksAfterLaravelsFileRules(): void
    {
        $upload = $this->upload(self::fixture('invoice.xml'));

        self::assertSame([], $this->errors($upload, 'required', 'file', 'max:1024', new EInvoice(validate: true)));
    }

    public function testAMissingFileIsUnreadable(): void
    {
        self::assertSame(['The invoice could not be read.'], $this->errors(new \SplFileInfo(__DIR__ . '/does-not-exist.xml'), new EInvoice()));
    }

    public function testAFileOverTheLimitIsRefusedBeforeReading(): void
    {
        $this->configure(['reader.max_bytes' => 1024, 'reader.max_container_bytes' => 1024]);
        $file = $this->upload(\str_repeat(' ', 2048) . self::fixture('invoice.xml'));

        self::assertSame(['The invoice was refused: it is too large or could be an attack.'], $this->errors($file, new EInvoice()));
    }

    public function testOtherTypesAreRejected(): void
    {
        self::assertSame(['The invoice must be a file or a string.'], $this->errors(42, new EInvoice()));
        self::assertSame(['The invoice must be a file or a string.'], $this->errors(['<Invoice/>'], new EInvoice()));
    }

    public function testMessagesAreTranslated(): void
    {
        \app()->setLocale('sk');

        self::assertSame(
            ['Súbor invoice nie je elektronická faktúra v podporovanom formáte.'],
            $this->errors('<Order xmlns="urn:oasis:names:specification:ubl:schema:xsd:Order-2"/>', new EInvoice()),
        );
        $errors = $this->errors(self::fixture('invoice.isdoc'), new EInvoice(validate: true, maxFindings: 1));
        self::assertMatchesRegularExpression('/^Elektronická faktúra invoice porušuje pravidlo [A-Z0-9-]+: /', $errors[0]);
        self::assertMatchesRegularExpression('/^Elektronická faktúra invoice porušuje ešte \d+ pravidi?(el|lá|lo)\.$/', $errors[1]);
    }

    public function testFindingsAreInTheApplicationLocale(): void
    {
        \app()->setLocale('sk');

        $errors = $this->errors(self::fixture('invoice-wrong-total.xml'), new EInvoice(validate: true));

        \sort($errors);
        self::assertStringStartsWith('Elektronická faktúra invoice porušuje pravidlo BR-CO-15: Celková suma faktúry s DPH (BT-112)', $errors[0]);
    }

    public function testFindingsInEnglishWhenTheLocaleHasNoCatalogue(): void
    {
        \app()->setLocale('fr');

        $errors = $this->errors(self::fixture('invoice-wrong-total.xml'), new EInvoice(validate: true));

        \sort($errors);
        // The rule's own wrapper is English too: there is no lang/fr.
        self::assertStringStartsWith('The invoice breaks rule BR-CO-15: The invoice total with VAT (BT-112) is 865.51', $errors[0]);
    }

    public function testTheLocaleArgumentOverridesTheApplicationLocale(): void
    {
        $errors = $this->errors(self::fixture('invoice-wrong-total.xml'), EInvoice::valid(locale: 'sk'));

        \sort($errors);
        self::assertStringStartsWith('The invoice breaks rule BR-CO-15: Celková suma faktúry s DPH (BT-112)', $errors[0]);
    }

    public function testCataloguesFromTheConfigurationAreUsed(): void
    {
        $this->configure(['messages.catalogues' => [__DIR__ . '/../Fixtures/messages']]);
        \app()->setLocale('sk');

        $errors = $this->errors(self::fixture('invoice-wrong-total.xml'), new EInvoice(validate: true));

        self::assertContains('Elektronická faktúra invoice porušuje pravidlo BR-CO-15: Súčet nesedí.', $errors);
    }

    public function testSlovakPluralForms(): void
    {
        \app()->setLocale('sk');
        $translator = $this->service(\Illuminate\Contracts\Translation\Translator::class);

        self::assertSame('Elektronická faktúra x porušuje ešte 1 pravidlo.', $translator->choice('einvoice::validation.more_findings', 1, ['attribute' => 'x', 'count' => '1']));
        self::assertSame('Elektronická faktúra x porušuje ešte 3 pravidlá.', $translator->choice('einvoice::validation.more_findings', 3, ['attribute' => 'x', 'count' => '3']));
        self::assertSame('Elektronická faktúra x porušuje ešte 12 pravidiel.', $translator->choice('einvoice::validation.more_findings', 12, ['attribute' => 'x', 'count' => '12']));
    }

    public function testTheBuiltInLanguages(): void
    {
        self::assertSame(['cs', 'da', 'de', 'en', 'sk'], \array_keys(self::languages()));
    }

    #[DataProvider('languageProvider')]
    public function testEveryLanguageHasTheKeysAndPlaceholdersOfEnglish(string $language): void
    {
        $english = self::languages()['en'];
        $messages = self::languages()[$language];

        self::assertSame(\array_keys($english), \array_keys($messages), $language . ': the same keys, in the same order.');
        foreach ($english as $key => $template) {
            self::assertSame(self::placeholders($template), self::placeholders($messages[$key]), \sprintf('%s: the placeholders of "%s".', $language, $key));
        }
    }

    #[DataProvider('languageProvider')]
    public function testEveryLanguageHasAPluralFormForEveryCount(string $language): void
    {
        \app()->setLocale($language);
        $translator = $this->service(\Illuminate\Contracts\Translation\Translator::class);

        foreach ([1, 2, 3, 5, 12, 21] as $count) {
            $message = $translator->choice('einvoice::validation.more_findings', $count, ['attribute' => 'x', 'count' => (string) $count]);
            self::assertStringContainsString(' ' . $count . ' ', $message, \sprintf('%s, %d', $language, $count));
            self::assertStringNotContainsString('|', $message);
            self::assertStringNotContainsString('{', $message);
            self::assertStringNotContainsString('[', $message);
            self::assertStringEndsWith('.', $message);
        }
    }

    public function testGermanFindingsWithoutACatalogueOfYourOwn(): void
    {
        \app()->setLocale('de');

        $errors = $this->errors(self::fixture('invoice-wrong-total.xml'), new EInvoice(validate: true));

        \sort($errors);
        self::assertStringStartsWith('Die elektronische Rechnung invoice verstößt gegen die Regel BR-CO-15: Der Rechnungsgesamtbetrag einschließlich Umsatzsteuer (BT-112) stimmt nicht', $errors[0]);
    }

    public function testDanishAndCzechWrappers(): void
    {
        $order = '<Order xmlns="urn:oasis:names:specification:ubl:schema:xsd:Order-2"/>';

        \app()->setLocale('da');
        self::assertSame(['Filen invoice er ikke en elektronisk faktura i et understøttet format.'], $this->errors($order, new EInvoice()));
        $errors = $this->errors(self::fixture('invoice-wrong-total.xml'), new EInvoice(validate: true));
        \sort($errors);
        self::assertStringStartsWith('Den elektroniske faktura invoice overtræder regel BR-CO-15: Fakturabeløbet med moms (BT-112) er 865.51', $errors[0]);

        \app()->setLocale('cs');
        self::assertSame(['Soubor invoice není elektronická faktura v podporovaném formátu.'], $this->errors($order, new EInvoice()));
    }

    /** @return iterable<string, array{string}> */
    public static function languageProvider(): iterable
    {
        foreach (\array_keys(self::languages()) as $language) {
            yield $language => [$language];
        }
    }

    /** @return array<string, array<string, string>> language => key => message, from lang/<language>/validation.php */
    private static function languages(): array
    {
        $languages = [];
        $files = \glob(__DIR__ . '/../../lang/*/validation.php');
        self::assertIsArray($files);
        foreach ($files as $file) {
            $messages = require $file;
            self::assertIsArray($messages);
            $strings = [];
            foreach ($messages as $key => $message) {
                self::assertIsString($key);
                self::assertIsString($message);
                $strings[$key] = $message;
            }
            $languages[\basename(\dirname($file))] = $strings;
        }
        \ksort($languages);

        return $languages;
    }

    /** @return list<string> the distinct :placeholders of a message, sorted */
    private static function placeholders(string $message): array
    {
        \preg_match_all('/:([a-z_]+)/', $message, $matches);
        $placeholders = \array_values(\array_unique($matches[1]));
        \sort($placeholders);

        return $placeholders;
    }

    public function testMaxFindingsMustBePositive(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new EInvoice(maxFindings: 0);
    }

    /** @return list<string> the messages for the attribute "invoice" */
    private function errors(mixed $value, mixed ...$rules): array
    {
        $validator = $this->service(Factory::class)->make(['invoice' => $value], ['invoice' => $rules]);
        $validator->fails();

        $messages = [];
        foreach ($validator->errors()->get('invoice') as $message) {
            self::assertIsString($message);
            $messages[] = $message;
        }

        return $messages;
    }

    private function upload(string $bytes): UploadedFile
    {
        $path = \tempnam(\sys_get_temp_dir(), 'einvoice-upload');
        self::assertIsString($path);
        \file_put_contents($path, $bytes);
        $this->tempFiles[] = $path;

        return new UploadedFile($path, 'invoice.xml', 'application/xml', null, true);
    }
}
