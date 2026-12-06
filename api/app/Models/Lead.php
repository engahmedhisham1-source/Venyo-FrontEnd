<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Release B: a restaurant Venyo has pitched (admin only). */
class Lead extends Model
{
    public const STAGES = ['new', 'contacted', 'demo_done', 'negotiating', 'signed', 'lost'];

    protected $fillable = ['restaurant_name', 'contact_name', 'phone', 'area', 'rep_name', 'stage', 'pitched_at', 'signed_at', 'notes'];

    protected $casts = ['pitched_at' => 'date', 'signed_at' => 'date'];
}
