<?php

namespace App\Support;

enum ShippingMethod: string
{
    case Express = 'express';
    case InnerCity = 'inner_city';
    case Province = 'province';

    public function label(): string
    {
        return match ($this) {
            self::Express => 'Giao hỏa tốc',
            self::InnerCity => 'Giao nội thành',
            self::Province => 'Giao tỉnh',
        };
    }
}
