<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BlockedAccount extends Model
{
    // The table has blocked_at only; let Eloquent fill it on insert.
    public const CREATED_AT = 'blocked_at';
    public const UPDATED_AT = null;
    public $incrementing = false;
    // Single-column primary key: Eloquent expects the column name as a
    // string here; an array breaks fresh()/key lookups with a TypeError.
    protected $primaryKey = 'account_id';
    protected $fillable = [
        'account_id',
        'admin_id',
        'blocked_at',
        'reason',
        'fee_failed',
    ];

    protected function casts(): array
    {
        return [
            'blocked_at' => 'datetime',
            'fee_failed' => 'boolean',
        ];
    }

    // Relations
    public function account()
    {
        return $this->belongsTo(Account::class);
    }
    public function admin()
    {
        return $this->belongsTo(User::class, 'admin_id');
    }
}
