<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

class AccountUser extends Pivot
{
    // Pivot models infer a singular table name (account_user); the actual
    // table is account_users, which direct AccountUser queries must use.
    protected $table = 'account_users';

    public $incrementing = false;

    // No $primaryKey property: the table's key is composite
    // (user_id, account_id), but Eloquent does not support an array
    // $primaryKey — it TypeErrors in pivot update/delete paths. The
    // Pivot trait instead keys save/delete queries by the foreign and
    // related key columns when the model has no single id column.
    protected $fillable = [
        'user_id',
        'account_id',
        'role_id',
        'accept_closure'
    ];

    protected function casts(): array
    {
        return [
            'accept_closure' => 'boolean',
        ];
    }

    // Relations
    public function role()
    {
        return $this->belongsTo(Role::class);
    }
    public function user()
    {
        return $this->belongsTo(User::class);
    }
    public function account()
    {
        return $this->belongsTo(Account::class);
    }

    // Role Helpers
    public function isOwner(): bool
    {
        return $this->role->name === Role::OWNER;
    }
    public function isGuardian(): bool
    {
        return $this->role->name === Role::GUARDIAN;
    }
}
