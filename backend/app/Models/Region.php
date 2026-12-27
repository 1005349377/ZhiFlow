<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Region extends Model
{
    public const LEVEL_PROVINCE = 'province';

    public const LEVEL_CITY = 'city';

    public const LEVEL_DISTRICT = 'district';

    protected $fillable = [
        'code',
        'name',
        'parent_code',
        'level',
        'center_lng',
        'center_lat',
    ];
}
