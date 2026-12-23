<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MedicineFormulation extends Model
{
    protected $guarded = ['id'];

    public function group()
    {
        return $this->belongsTo(MedicineGroup::class, 'medicine_group_id');
    }
}
