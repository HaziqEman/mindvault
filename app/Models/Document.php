<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Document extends Model
{
    protected $fillable = [
        'original_name',
        'file_path',
        'mime_type',
        'file_size',
        'extracted_text',
    ];
}