<?php

namespace App\Enums;

enum IpCasePartyType: string
{
    case Applicant = 'applicant';
    case RightHolder = 'right_holder';
    case Agent = 'agent';
    case Inventor = 'inventor';
    case Author = 'author';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Applicant => '申请人',
            self::RightHolder => '权利人',
            self::Agent => '代理机构',
            self::Inventor => '发明人',
            self::Author => '作者',
            self::Other => '其他',
        };
    }
}
