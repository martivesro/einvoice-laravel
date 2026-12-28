<?php

declare(strict_types=1);

/*
 * Meddelelser fra valideringsreglen EInvoice. De kan ændres efter
 * "php artisan vendor:publish --tag=einvoice-lang".
 *
 * finding: også :term og :location (kan være tomme). Reglens tekst
 * (:message) kommer fra MessageTranslator, på applikationens sprog.
 */
return [
    'type' => 'Feltet :attribute skal være en fil eller en tekststreng.',
    'unreadable_file' => 'Filen :attribute kunne ikke læses.',
    'unsafe' => 'Filen :attribute blev afvist: den er for stor eller kan være et angreb.',
    'malformed' => 'Filen :attribute er ikke velformet XML og heller ikke en PDF- eller ISDOCX-fil med en elektronisk faktura.',
    'unsupported' => 'Filen :attribute er ikke en elektronisk faktura i et understøttet format.',
    'invalid_value' => 'Den elektroniske faktura :attribute indeholder et beløb eller en dato, der ikke kan læses.',
    'finding' => 'Den elektroniske faktura :attribute overtræder regel :rule: :message',
    'more_findings' => 'Den elektroniske faktura :attribute overtræder yderligere :count regel.|Den elektroniske faktura :attribute overtræder yderligere :count regler.',
];
