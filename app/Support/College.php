<?php

namespace App\Support;

class College
{
    public static function codes(): array
    {
        return array_keys(config('clinic.colleges', []));
    }

    public static function display($value): string
    {
        if (! $value) return 'Not specified';
        $colleges = config('clinic.colleges', []);
        if (isset($colleges[$value])) return $colleges[$value].' ('.$value.')';

        $needle = strtoupper(trim($value));
        foreach ($colleges as $code => $name) {
            if ($needle === strtoupper($name) || $needle === strtoupper($name.' ('.$code.')')) {
                return $name.' ('.$code.')';
            }
        }
        return $value; // Preserve unknown legacy units for manual review.
    }
}
