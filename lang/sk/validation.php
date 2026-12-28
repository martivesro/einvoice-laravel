<?php

declare(strict_types=1);

/*
 * Správy validačného pravidla EInvoice. Upraviť ich môžete po publikovaní:
 * "php artisan vendor:publish --tag=einvoice-lang".
 *
 * finding: aj :term a :location (môžu byť prázdne). Text pravidla
 * (:message) pochádza z MessageTranslatora, v jazyku aplikácie.
 */
return [
    'type' => 'Pole :attribute musí byť súbor alebo reťazec.',
    'unreadable_file' => 'Súbor :attribute sa nepodarilo prečítať.',
    'unsafe' => 'Súbor :attribute bol odmietnutý: je príliš veľký alebo by mohol byť útokom.',
    'malformed' => 'Súbor :attribute nie je správne utvorené XML ani PDF či ISDOCX s elektronickou faktúrou.',
    'unsupported' => 'Súbor :attribute nie je elektronická faktúra v podporovanom formáte.',
    'invalid_value' => 'Elektronická faktúra :attribute obsahuje sumu alebo dátum, ktoré sa nedajú prečítať.',
    'finding' => 'Elektronická faktúra :attribute porušuje pravidlo :rule: :message',
    'more_findings' => '{1} Elektronická faktúra :attribute porušuje ešte :count pravidlo.|[2,4] Elektronická faktúra :attribute porušuje ešte :count pravidlá.|[5,*] Elektronická faktúra :attribute porušuje ešte :count pravidiel.',
];
