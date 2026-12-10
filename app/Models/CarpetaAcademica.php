<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CarpetaAcademica extends Model
{
    protected $table = 'academic_folders';

    protected $fillable = ['name', 'classroom_id', 'created_by'];

    protected $hidden = ['created_by'];
}
