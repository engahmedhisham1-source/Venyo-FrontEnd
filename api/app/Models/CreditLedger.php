<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Release B: every change of a restaurant's credit balance, one line each. */
class CreditLedger extends Model
{
    protected $table = 'credit_ledger';

    protected $fillable = ['restaurant_id', 'delta', 'balance_after', 'reason', 'campaign_id', 'invoice_id', 'admin_id', 'note'];
}
