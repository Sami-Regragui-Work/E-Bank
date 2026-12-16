<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'username',
        'first_name',
        'last_name',
        'email',
        'password',
        'birthdate',
        'is_admin',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'birthdate' => 'date',
            'is_admin' => 'boolean',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    // Relations
    public function accounts()
    {
        return $this->belongsToMany(Account::class, 'account_users')->using(AccountUser::class)
            ->withPivot('role_id', 'accept_closure')->withTimestamps();
    }
    public function beneficiaries()
    {
        return $this->hasMany(Beneficiary::class);
    }
    public function blockedAccountActions()
    {
        return $this->hasMany(BlockedAccount::class, 'admin_id');
    }
    public function sentTransfers()
    {
        return $this->hasMany(Transfer::class, 'sender_id');
    }
    public function deposits()
    {
        return $this->hasMany(Deposit::class, 'sender_id');
    }
    public function withdrawals()
    {
        return $this->hasMany(Withdrawal::class, 'user_id');
    }
    public function sentInvitations()
    {
        return $this->hasMany(Invitation::class, 'sender_id');
    }

    // Age Helpers
    public function age(): int
    {
        return $this->birthdate?->age ?? 0;
    }

    public function isMinor(): bool
    {
        return $this->age() < 18;
    }
}
