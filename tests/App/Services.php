<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel\Tests\App;

use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Writer\InvoiceWriter;

/** The reader and the writer, resolved by the container's autowiring. */
final readonly class Services
{
    public function __construct(
        public InvoiceReader $reader,
        public InvoiceWriter $writer,
    ) {}
}
