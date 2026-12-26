<?php

namespace App\Enums;

enum OrderStatus: string
{
    case Pending = 'pending';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => '待处理',
            self::InProgress => '进行中',
            self::Completed => '已完成',
            self::Cancelled => '已取消',
        };
    }
}
