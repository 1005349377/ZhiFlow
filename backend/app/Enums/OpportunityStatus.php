<?php

namespace App\Enums;

enum OpportunityStatus: string
{
    case Open = 'open';
    case Won = 'won';
    case Lost = 'lost';

    public function label(): string
    {
        return match ($this) {
            self::Open => '进行中',
            self::Won => '赢单',
            self::Lost => '输单',
        };
    }
}
