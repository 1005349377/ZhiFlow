<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Confirmed = 'confirmed';
    case Voided = 'voided';

    public function label(): string
    {
        return match ($this) {
            self::Confirmed => '已确认',
            self::Voided => '已作废',
        };
    }
}
