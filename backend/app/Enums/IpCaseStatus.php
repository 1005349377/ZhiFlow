<?php

namespace App\Enums;

enum IpCaseStatus: string
{
    case Draft = 'draft';
    case Preparing = 'preparing';
    case Submitted = 'submitted';
    case InReview = 'in_review';
    case Completed = 'completed';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Draft => '草稿',
            self::Preparing => '准备中',
            self::Submitted => '已提交',
            self::InReview => '审查中',
            self::Completed => '已完成',
            self::Rejected => '已驳回',
            self::Withdrawn => '已撤回',
        };
    }
}
