<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GuestImport extends Model
{
    protected $fillable = [
        'restaurant_id', 'kind', 'file_name', 'rows_total', 'rows_added', 'rows_skipped',
        'consent_text', 'consent_at',
    ];

    protected $casts = ['consent_at' => 'datetime'];
}
