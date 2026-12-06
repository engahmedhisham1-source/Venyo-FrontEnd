<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Release B: a bundle of campaign credits a restaurant can buy (edited by Venyo). */
class CreditPackage extends Model
{
    protected $fillable = ['name', 'credits', 'price', 'is_active', 'sort_order'];

    protected $casts = ['is_active' => 'boolean', 'price' => 'float', 'credits' => 'integer'];
}
