<?php

namespace App\Enums;

enum LeadAssignmentAction: string
{
    case Assign = 'assign';
    case Transfer = 'transfer';
    case Return = 'return';

    public function label(): string
    {
        return match ($this) {
            self::Assign => '分配',
            self::Transfer => '转派',
            self::Return => '退回',
        };
    }
}
