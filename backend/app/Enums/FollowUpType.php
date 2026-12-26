<?php

namespace App\Enums;

enum FollowUpType: string
{
    case Call = 'call';
    case Visit = 'visit';
    case Wechat = 'wechat';
    case Email = 'email';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Call => '电话沟通',
            self::Visit => '上门拜访',
            self::Wechat => '微信沟通',
            self::Email => '邮件沟通',
            self::Other => '其他',
        };
    }
}
