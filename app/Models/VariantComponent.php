<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VariantComponent extends Model
{
    public function concentration()
    {
        return $this->belongsTo(Concentration::class);
    }

    public $timestamps = false;

    protected $guarded = ['id'];
}
