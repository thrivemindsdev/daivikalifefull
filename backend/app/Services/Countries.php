<?php

namespace App\Services;

use App\Support\Text;

// Country normalization and domestic/international checks.
// Keeps empty / null / "India" / "IN" treated as India so legacy production orders are unaffected.
class Countries
{
    public const DEFAULT_COUNTRY = 'India';
    public const REST_OF_WORLD = 'Rest of World';

    public static function isIndia(mixed $country): bool
    {
        $c = Text::lc($country);
        return $c === '' || $c === 'india' || $c === 'in';
    }

    public static function normalize(mixed $country): string
    {
        if (self::isIndia($country)) {
            return self::DEFAULT_COUNTRY;
        }
        return Text::clean($country, 100);
    }
}
