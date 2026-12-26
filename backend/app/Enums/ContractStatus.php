<?php

namespace App\Enums;

enum ContractStatus: string
{
    case Draft = 'draft';
    case Pending = 'pending';
    case Signed = 'signed';
    case Terminated = 'terminated';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Draft => '草稿',
            self::Pending => '待签署',
            self::Signed => '已签署',
            self::Terminated => '已终止',
            self::Expired => '已到期',
        };
    }
}
