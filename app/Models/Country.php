<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Country extends Model
{
    public $timestamps = false;

    public static function initialize(): void
    {
        $names = json_decode(file_get_contents(database_path('countries.json')), true, flags: JSON_THROW_ON_ERROR);
        $rows = [];
        foreach ($names as $code => $name) {
            $rows[] = compact('code', 'name');
        }
        self::insertOrIgnore($rows);
    }
}
