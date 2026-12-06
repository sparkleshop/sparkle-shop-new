<?php

namespace App\Support;

use App\Models\Setting;

class PriceFormatter
{
    public static function format(string|int|float $amount, ?string $currency = null): string
    {
        $currency ??= Setting::current()->currency;

        return number_format((float) $amount, 2).' '.$currency;
    }
}
