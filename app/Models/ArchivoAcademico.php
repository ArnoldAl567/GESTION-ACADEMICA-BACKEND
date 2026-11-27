<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArchivoAcademico extends Model
{
    protected $table = 'academic_files';

    protected $fillable = [
        'title', 'folder', 'filename', 'path', 'mime', 'size', 'classroom_id',
        'student_document_id', 'uploaded_by', 'visible_to_families',
    ];

    protected $hidden = ['path', 'uploaded_by'];

    protected $casts = ['visible_to_families' => 'boolean'];

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }
}
