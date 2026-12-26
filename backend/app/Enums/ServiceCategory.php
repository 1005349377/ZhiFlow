<?php

namespace App\Enums;

enum ServiceCategory: string
{
    case Trademark = 'trademark';
    case Patent = 'patent';
    case Copyright = 'copyright';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Trademark => '商标',
            self::Patent => '专利',
            self::Copyright => '版权',
            self::Other => '其他',
        };
    }
}
