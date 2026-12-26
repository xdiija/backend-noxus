<?php

namespace App\Helpers;

use Carbon\Carbon;

class DateHelper
{
    /**
     * Convert a database date or timestamp to BR format (dd/mm/yyyy or dd/mm/yyyy HH:mm:ss).
     */
    public static function toBR(?string $date, bool $includeTime = false): ?string
    {
        if (! $date) {
            return null;
        }

        $format = $includeTime ? 'd/m/Y H:i:s' : 'd/m/Y';

        return Carbon::parse($date)->format($format);
    }
}
