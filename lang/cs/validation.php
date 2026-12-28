<?php

declare(strict_types=1);

/*
 * Zprávy validačního pravidla EInvoice. Upravit je můžete po publikování:
 * "php artisan vendor:publish --tag=einvoice-lang".
 *
 * finding: také :term a :location (mohou být prázdné). Text pravidla
 * (:message) pochází z MessageTranslatoru, v jazyce aplikace.
 */
return [
    'type' => 'Pole :attribute musí být soubor nebo řetězec.',
    'unreadable_file' => 'Soubor :attribute se nepodařilo přečíst.',
    'unsafe' => 'Soubor :attribute byl odmítnut: je příliš velký nebo by mohl být útokem.',
    'malformed' => 'Soubor :attribute není správně utvořené XML ani PDF či ISDOCX s elektronickou fakturou.',
    'unsupported' => 'Soubor :attribute není elektronická faktura v podporovaném formátu.',
    'invalid_value' => 'Elektronická faktura :attribute obsahuje částku nebo datum, které nelze přečíst.',
    'finding' => 'Elektronická faktura :attribute porušuje pravidlo :rule: :message',
    'more_findings' => '{1} Elektronická faktura :attribute porušuje ještě :count pravidlo.|[2,4] Elektronická faktura :attribute porušuje ještě :count pravidla.|[5,*] Elektronická faktura :attribute porušuje ještě :count pravidel.',
];
