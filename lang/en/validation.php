<?php

declare(strict_types=1);

/*
 * Messages of the EInvoice validation rule. Publish them with
 * "php artisan vendor:publish --tag=einvoice-lang" to change them.
 *
 * finding: also :term and :location (may be empty).
 */
return [
    'type' => 'The :attribute must be a file or a string.',
    'unreadable_file' => 'The :attribute could not be read.',
    'unsafe' => 'The :attribute was refused: it is too large or could be an attack.',
    'malformed' => 'The :attribute is not well-formed XML, and not a PDF or ISDOCX holding an e-invoice.',
    'unsupported' => 'The :attribute is not an e-invoice in a supported format.',
    'invalid_value' => 'The :attribute holds an amount or a date that cannot be read.',
    'finding' => 'The :attribute breaks rule :rule: :message',
    'more_findings' => 'The :attribute breaks :count more rule.|The :attribute breaks :count more rules.',
];
