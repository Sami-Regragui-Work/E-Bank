<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Invitation extends Model
{
    // The table has created_at only; let Eloquent fill it on insert.
    public const CREATED_AT = 'created_at';
    public const UPDATED_AT = null;
    protected $fillable = [
        'sender_id',
        'account_id',
        'email',
        'token',
    ];

    protected function casts()
    {
        return [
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

    // Boot
    protected static function boot()
    {
        parent::boot();
        static::creating(function ($invitation) {
            $invitation->token ??= Str::random(60);
        });
    }
}
