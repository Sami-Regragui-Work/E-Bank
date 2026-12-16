<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Deposit extends Model
{
    // The table has created_at only; let Eloquent fill it on insert.
    public const CREATED_AT = 'created_at';
    public const UPDATED_AT = null;
    protected $fillable = [
        'sender_id',
        'account_id',
        'amount',
        'is_interest',
    ];

    protected function casts()
    {
        return [
            'amount' => 'decimal:2',
            'is_interest' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    // Relations
    public function sender()
    {
        return $this->belongsTo(User::class, 'sender_id');
    }
    public function account()
    {
        return $this->belongsTo(Account::class);
    }
}
