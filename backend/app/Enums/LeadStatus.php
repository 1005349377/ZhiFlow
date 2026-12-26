<?php

namespace App\Enums;

enum LeadStatus: string
{
    case New = 'new';
    case Assigned = 'assigned';
    case Following = 'following';
    case Converted = 'converted';
    case Invalid = 'invalid';

    public function label(): string
    {
        return match ($this) {
            self::New => '待分配',
            self::Assigned => '已分配',
            self::Following => '跟进中',
            self::Converted => '已转化',
            self::Invalid => '无效',
        };
    }
}
