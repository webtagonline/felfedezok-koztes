<?php

namespace App\Support;

final class Money
{
    public static function huf(int|float|null $amount): string
    {
        return number_format((float) ($amount ?? 0), 0, ',', ' ').' Ft';
    }
}
