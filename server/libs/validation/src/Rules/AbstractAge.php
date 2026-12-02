<?php
/*
 * Copyright (c) Alexandre Gomes Gaigalas <alganet@gmail.com>
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace Respect\Validation\Rules;

use Carbon\CarbonImmutable;
use Respect\Validation\Helpers\CanValidateDateTime;
use function date_parse_from_format;
use function is_scalar;
use function vsprintf;

/**
 * Abstract class to validate ages.
 *
 * @author Henrique Moody <henriquemoody@gmail.com>
 */
abstract class AbstractAge extends AbstractRule
{
    use CanValidateDateTime;

    private int $age;

    private ?string $format;

    private int $baseDate;

    /**
     * Should compare the current base date with the given one.
     *
     * The dates are represented as integers in the format "Ymd".
     */
    abstract protected function compare(int $baseDate, int $givenDate): bool;

    /**
     * Initializes the rule.
     */
    public function __construct(int $age, ?string $format = null)
    {
        $this->age = $age;
        $this->format = $format;
        $this->baseDate = (int) CarbonImmutable::now()->format('Ymd') - $this->age * 10_000;
    }

    /**
     * {@inheritDoc}
     */
    public function validate($input): bool
    {
        if (!is_scalar($input)) {
            return false;
        }

        if ($this->format === null) {
            return $this->isValidWithoutFormat((string) $input);
        }

        return $this->isValidWithFormat($this->format, (string) $input);
    }

    private function isValidWithoutFormat(string $dateTime): bool
    {
        $timestamp = CarbonImmutable::parse($dateTime)->getTimestamp();
        if ($timestamp === false) {
            return false;
        }

        $timezone = date_default_timezone_get();
        $date = CarbonImmutable::createFromTimestamp($timestamp, $timezone);
        return $this->compare($this->baseDate, (int) $date->format('Ymd'));
    }

    private function isValidWithFormat(string $format, string $dateTime): bool
    {
        if (!$this->isDateTime($format, $dateTime)) {
            return false;
        }

        $parsed = date_parse_from_format($format, $dateTime);
        return $this->compare(
            $this->baseDate,
            (int) vsprintf('%d%02d%02d', [$parsed['year'], $parsed['month'], $parsed['day']]),
        );
    }
}
