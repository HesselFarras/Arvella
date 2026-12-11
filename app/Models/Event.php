<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Event extends Model
{
    protected $table = 'events';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];
}
