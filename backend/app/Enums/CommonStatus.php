<?php

namespace App\Enums;

enum CommonStatus: string
{
    case Active = 'active';
    case Disabled = 'disabled';

    public function label(): string
    {
        return match ($this) {
            self::Active => '启用',
            self::Disabled => '停用',
        };
    }
}
