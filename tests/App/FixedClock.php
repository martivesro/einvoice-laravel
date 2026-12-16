<?php

declare(strict_types=1);

namespace Martive\EInvoiceLaravel\Tests\App;

use Psr\Clock\ClockInterface;

/** A PSR-20 clock that only moves when told to. */
final class FixedClock implements ClockInterface
{
    public function __construct(
        private \DateTimeImmutable $now = new \DateTimeImmutable('2027-01-15 09:00:00'),
    ) {}

    public function now(): \DateTimeImmutable
    {
        return $this->now;
    }

    public function sleep(int $seconds): void
    {
        $this->now = $this->now->modify(\sprintf('+%d seconds', $seconds));
    }
}
