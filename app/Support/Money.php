<?php

namespace App\Support;

final class Money
{
    public const MICROS_PER_DOLLAR = 1_000_000;

    /** Parse a decimal dollar string into integer microdollars. */
    public static function fromDollars(string $dollars): int
    {
        return (int) bcmul($dollars, (string) self::MICROS_PER_DOLLAR, 0);
    }

    /** Format microdollars as a dollar string with 6 decimal places. */
    public static function toDollars(int $micros): string
    {
        return bcdiv((string) $micros, (string) self::MICROS_PER_DOLLAR, 6);
    }

    /**
     * Apply a percentage markup to a microdollar amount.
     * Rounds UP to the next micro (always in our favor).
     * E.g. withMarkup(7, 25) => ceil(7 * 1.25) = 9
     */
    public static function applyMarkup(int $micros, int $markupPercent): int
    {
        if ($micros <= 0) {
            return 0;
        }
        // ceil(micros * (100 + markup) / 100)
        $numerator = $micros * (100 + $markupPercent);

        return intdiv($numerator + 99, 100);
    }

    /**
     * Compute microdollars for a token count at a per-1k rate.
     * Rounds UP to the micro.
     */
    public static function fromTokens(int $tokens, string $dollarsPer1k): int
    {
        if ($tokens <= 0) {
            return 0;
        }
        // micros = tokens * rate_per_1k * 1_000_000 / 1000
        //        = tokens * rate_per_1k * 1000
        $rateMicros = self::fromDollars($dollarsPer1k); // dollars->micros
        // tokens * rateMicros / 1000, rounded up
        $numerator = $tokens * $rateMicros;

        return intdiv($numerator + 999, 1000);
    }
}
