<?php

namespace App\Models;

use App\Traits\HasHashedId;
use Illuminate\Database\Eloquent\Model;

/**
 * A saved audience is a set of RULES, not a list of people. The people are
 * worked out again each time it is opened or used (see CrmService::audienceQuery).
 */
class SavedAudience extends Model
{
    use HasHashedId;

    protected $fillable = ['restaurant_id', 'name', 'description', 'conditions'];

    protected $casts = ['conditions' => 'array'];
}
