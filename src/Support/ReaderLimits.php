<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel\Support;

/**
 * The reader's size limits from the configuration, shared by the reader
 * binding and the EInvoice validation rule.
 *
 * @internal
 */
final readonly class ReaderLimits
{
    public function __construct(
        public int $maxBytes,
        public int $maxContainerBytes,
    ) {}

    /** Files larger than this are refused without reading them into memory. */
    public function maxFileBytes(): int
    {
        return \max($this->maxBytes, $this->maxContainerBytes);
    }
}
