<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel;

/**
 * The "einvoice" configuration is wrong, or a service it needs is missing.
 * The message says what to change.
 */
final class ConfigurationException extends \LogicException {}
