<?php

namespace App\Subscriptions;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/** How long a period is, e.g. 1 year. Calendar units, so a year stays a year in leap years. */
final class Length
{
    public function __construct(public readonly int $count, public readonly string $unit)
    {
        if ($count < 1 || ! in_array($unit, ['day', 'month', 'year'], true)) {
            throw new InvalidArgumentException('A length is a number of days, months or years.');
        }
    }

    /** "1 year", "6 months", "14d" → Length; null when it is not a length. */
    public static function parse(string $text): ?self
    {
        if (! preg_match('/^\s*(\d{1,4})\s*(d|days?|m|months?|y|years?)\s*$/i', $text, $match) || (int) $match[1] < 1) {
            return null;
        }

        return new self((int) $match[1], ['d' => 'day', 'm' => 'month', 'y' => 'year'][strtolower($match[2][0])]);
    }

    /** The day this long after $day; 31 January + 1 month = the last day of February. */
    public function after(string $day): string
    {
        $date = CarbonImmutable::parse($day, 'UTC');

        $end = match ($this->unit) {
            'day' => $date->addDays($this->count),
            'month' => $date->addMonthsNoOverflow($this->count),
            'year' => $date->addYearsNoOverflow($this->count),
        };

        return $end->toDateString();
    }

    public function __toString(): string
    {
        return $this->count.' '.$this->unit.($this->count === 1 ? '' : 's');
    }
}
