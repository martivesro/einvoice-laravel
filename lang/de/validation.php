<?php

declare(strict_types=1);

/*
 * Meldungen der Validierungsregel EInvoice. Nach
 * "php artisan vendor:publish --tag=einvoice-lang" lassen sie sich ändern.
 *
 * finding: auch :term und :location (können leer sein). Der Text der Regel
 * (:message) kommt aus dem MessageTranslator, in der Sprache der Anwendung.
 */
return [
    'type' => 'Das Feld :attribute muss eine Datei oder eine Zeichenkette sein.',
    'unreadable_file' => 'Die Datei :attribute konnte nicht gelesen werden.',
    'unsafe' => 'Die Datei :attribute wurde abgelehnt: Sie ist zu groß oder könnte ein Angriff sein.',
    'malformed' => 'Die Datei :attribute ist kein wohlgeformtes XML und auch kein PDF oder ISDOCX mit einer elektronischen Rechnung.',
    'unsupported' => 'Die Datei :attribute ist keine elektronische Rechnung in einem unterstützten Format.',
    'invalid_value' => 'In der elektronischen Rechnung :attribute lässt sich ein Betrag oder ein Datum nicht lesen.',
    'finding' => 'Die elektronische Rechnung :attribute verstößt gegen die Regel :rule: :message',
    'more_findings' => 'Die elektronische Rechnung :attribute verstößt gegen :count weitere Regel.|Die elektronische Rechnung :attribute verstößt gegen :count weitere Regeln.',
];
