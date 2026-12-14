<?php
/*
 * Copyright (c) Alexandre Gomes Gaigalas <alganet@gmail.com>
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace Respect\Validation\Rules;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use function is_numeric;
use function is_scalar;

/**
 * Validates if a year is leap.
 *
 * @author Danilo Correa <danilosilva87@gmail.com>
 * @author Henrique Moody <henriquemoody@gmail.com>
 * @author Jayson Reis <santosdosreis@gmail.com>
 */
final class LeapYear extends AbstractRule
{
    /**
     * {@inheritDoc}
     */
    public function validate($input): bool
    {
        if (is_numeric($input)) {
            return CarbonImmutable::createFromDate((int) $input, 1, 1)->isLeapYear();
        }

        if (is_scalar($input)) {
            return CarbonImmutable::parse((string) $input)->isLeapYear();
        }

        if ($input instanceof DateTimeInterface) {
            return CarbonImmutable::instance($input)->isLeapYear();
        }

        return false;
    }
}
