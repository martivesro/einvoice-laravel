<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel\Rules;

use Illuminate\Container\Container;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;
use Martive\EInvoice\Exception\EInvoiceException;
use Martive\EInvoice\Exception\InvalidValueException;
use Martive\EInvoice\Exception\MalformedXmlException;
use Martive\EInvoice\Exception\UnsafeXmlException;
use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Validation\Validator;
use Martive\EInvoiceLaravel\Support\ReaderLimits;

/**
 * The value must be an e-invoice the library can read: a string of bytes,
 * or a file (\SplFileInfo, so also an uploaded file).
 *
 * With validate: true, the invoice must also pass the container's
 * Validator: every fatal finding becomes one message, up to maxFindings,
 * then one message that counts the rest. Warnings never fail.
 *
 *     $request->validate([
 *         'invoice' => ['required', 'file', new EInvoice(validate: true)],
 *     ]);
 *
 * null and "" pass: add "required" to require a value. The messages are translatable (einvoice::validation.*)
 * and never contain a file path or a library exception message.
 */
final readonly class EInvoice implements ValidationRule
{
    public function __construct(
        /** Also run the Validator; every fatal finding is an error. */
        public bool $validate = false,
        /** At most this many finding messages, then one that counts the rest. */
        public int $maxFindings = 20,
    ) {
        if ($maxFindings < 1) {
            throw new \InvalidArgumentException(\sprintf('The "maxFindings" argument of %s must be at least 1, %d given.', self::class, $maxFindings));
        }
    }

    /** Shorthand for new EInvoice(validate: true, ...). */
    public static function valid(int $maxFindings = 20): self
    {
        return new self(true, $maxFindings);
    }

    /**
     * @param \Closure(string, ?string=): PotentiallyTranslatedString $fail
     */
    public function validate(string $attribute, mixed $value, \Closure $fail): void
    {
        // Laravel already skips "" (unless the rule is implicit), but runs
        // rules on a null that is present: skip it too.
        if ($value === null || $value === '') {
            return;
        }
        $container = Container::getInstance();

        $bytes = match (true) {
            $value instanceof \SplFileInfo => self::readFile($value, self::service($container, ReaderLimits::class)->maxFileBytes(), $fail),
            \is_string($value) => $value,
            $value instanceof \Stringable => (string) $value,
            default => null,
        };
        if ($bytes === null) {
            if (!$value instanceof \SplFileInfo) {
                $fail('einvoice::validation.type')->translate();
            }

            return;
        }

        try {
            $invoice = self::service($container, InvoiceReader::class)->read($bytes)->invoice;
        } catch (EInvoiceException $e) {
            $fail(match (true) {
                $e instanceof UnsafeXmlException => 'einvoice::validation.unsafe',
                $e instanceof MalformedXmlException => 'einvoice::validation.malformed',
                $e instanceof InvalidValueException => 'einvoice::validation.invalid_value',
                // UnsupportedDocumentException, and anything a later library version adds.
                default => 'einvoice::validation.unsupported',
            })->translate();

            return;
        }

        if (!$this->validate) {
            return;
        }

        $fatals = self::service($container, Validator::class)->validate($invoice)->fatals();
        foreach (\array_slice($fatals, 0, $this->maxFindings) as $finding) {
            $fail('einvoice::validation.finding')->translate([
                'rule' => $finding->ruleId,
                'message' => $finding->message,
                'term' => $finding->term ?? '',
                'location' => $finding->location ?? '',
            ]);
        }
        $more = \count($fatals) - $this->maxFindings;
        if ($more > 0) {
            $fail('einvoice::validation.more_findings')->translateChoice($more, ['count' => (string) $more]);
        }
    }

    /**
     * @param \Closure(string, ?string=): PotentiallyTranslatedString $fail
     *
     * @return string|null the bytes, or null after failing
     */
    private static function readFile(\SplFileInfo $file, int $maxBytes, \Closure $fail): ?string
    {
        $path = $file->getPathname();
        if ($path === '' || !\is_file($path) || !\is_readable($path)) {
            $fail('einvoice::validation.unreadable_file')->translate();

            return null;
        }
        $size = \filesize($path);
        if ($size !== false && $size > $maxBytes) {
            $fail('einvoice::validation.unsafe')->translate();

            return null;
        }
        $bytes = \file_get_contents($path);
        if ($bytes === false) {
            $fail('einvoice::validation.unreadable_file')->translate();

            return null;
        }

        return $bytes;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private static function service(Container $container, string $class): object
    {
        $service = $container->make($class);
        if (!$service instanceof $class) {
            throw new \LogicException(\sprintf('The container gave %s for %s.', \get_debug_type($service), $class));
        }

        return $service;
    }
}
