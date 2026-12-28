<?php

declare(strict_types=1);

// Not a plain array: the library refuses a catalogue or label file with code
// in it, and never includes it. If it did, the constant would be defined.
define('EINVOICE_LARAVEL_CODE_FIXTURE_RAN', true);

return ['footer' => 'Nie ausgeführt'];
