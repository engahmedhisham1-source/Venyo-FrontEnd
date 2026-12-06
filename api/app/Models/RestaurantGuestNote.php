<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RestaurantGuestNote extends Model
{
    protected $fillable = ['restaurant_guest_id', 'restaurant_id', 'body'];
}
