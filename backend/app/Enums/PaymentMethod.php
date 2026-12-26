<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case Bank = 'bank';
    case Online = 'online';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Cash => '现金',
            self::Bank => '银行转账',
            self::Online => '在线支付',
            self::Other => '其他',
        };
    }
}
