<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerRecord extends Model
{
    protected $primaryKey = 'record_id';
    public $timestamps = false;
    protected $guarded = [];
}
