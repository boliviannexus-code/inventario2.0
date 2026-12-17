<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductBatch extends Model
{
    protected $guarded = ['id'];

    public function expiryLabel(): ?string
    {
        return $this->month_only ? substr($this->expires_on, 0, 7) : $this->expires_on;
    }
}
