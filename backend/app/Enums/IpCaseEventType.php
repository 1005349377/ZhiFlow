<?php

namespace App\Enums;

enum IpCaseEventType: string
{
    case Submission = 'submission';
    case Acceptance = 'acceptance';
    case OfficeAction = 'office_action';
    case Publication = 'publication';
    case Registration = 'registration';
    case Rejection = 'rejection';
    case Withdrawal = 'withdrawal';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Submission => '提交申请',
            self::Acceptance => '受理',
            self::OfficeAction => '审查意见',
            self::Publication => '公告',
            self::Registration => '核准/登记',
            self::Rejection => '驳回',
            self::Withdrawal => '撤回',
            self::Other => '其他',
        };
    }
}
