<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Beneficiary extends Model
{
    protected $fillable = ['user_id', 'name', 'rib', 'bank_name'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** Local account matching this beneficiary's RIB, when one exists. */
    public function account()
    {
        return $this->belongsTo(Account::class, 'rib', 'RIB');
    }
}
