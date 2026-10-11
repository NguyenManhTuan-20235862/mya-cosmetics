<?php

namespace App\Support;

class ContactMask
{
    public static function phone(?string $value): string
    {
        if (blank($value)) { return '—'; }
        return str_repeat('•', max(4, mb_strlen($value) - 3)) . mb_substr($value, -3);
    }

    public static function email(?string $value): string
    {
        if (blank($value)) { return '—'; }
        return mb_substr($value, 0, 1) . '•••@•••';
    }
}
