<?php

namespace App\Actions;

use DateTimeImmutable;

/** Calendar dates at midnight UTC. Filter with date >= start and date < endExclusive. */
final readonly class ReportingDateRange
{
    public function __construct(public DateTimeImmutable $start, public DateTimeImmutable $endExclusive) {}

    public function lastDay(): DateTimeImmutable
    {
        return $this->endExclusive->modify('-1 day');
    }
}
