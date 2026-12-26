<?php

namespace App\Enums;

enum RefundStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Paid = 'paid';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => '待审批',
            self::Approved => '已批准',
            self::Paid => '已退款',
            self::Rejected => '已驳回',
        };
    }

    /**
     * 占用可退余额的状态（待审批/已批准/已退款）
     *
     * @return list<string>
     */
    public static function reservedValues(): array
    {
        return [self::Pending->value, self::Approved->value, self::Paid->value];
    }
}
