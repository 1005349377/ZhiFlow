<?php

namespace App\Enums;

enum DataScope: string
{
    case SelfOnly = 'self';
    case SelfAndSubordinates = 'self_and_subordinates';
    case Department = 'department';
    case Company = 'company';

    public function label(): string
    {
        return match ($this) {
            self::SelfOnly => '仅本人',
            self::SelfAndSubordinates => '本人及下属',
            self::Department => '所属部门',
            self::Company => '全公司',
        };
    }
}
