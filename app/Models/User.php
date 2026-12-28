<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Models\Concerns\AuditsCompanyChanges;
use App\Support\CashCode;
use Illuminate\Support\Facades\Hash;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['company_id', 'name', 'email', 'password', 'is_active', 'cash_code'])]
#[Hidden(['password', 'remember_token', 'cash_code_hash', 'cash_code_fingerprint'])]
class User extends Authenticatable implements Auditable
{
    /** @use HasFactory<UserFactory> */
    use AuditsCompanyChanges, HasApiTokens, HasFactory, HasRoles, Notifiable, SoftDeletes;

    protected $auditExclude = [
        'password',
        'remember_token',
        'cash_code',
        'cash_code_hash',
        'cash_code_fingerprint',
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
            'is_active' => 'boolean',
            'password' => 'hashed',
        ];
    }

    public function setCashCodeAttribute(?string $code): void
    {
        if (blank($code)) return;
        $this->attributes['cash_code_hash'] = Hash::make(CashCode::normalize($code));
        $this->attributes['cash_code_fingerprint'] = CashCode::fingerprint($code);
    }

    public function pointOfSales(): BelongsToMany
    {
        return $this->belongsToMany(PointOfSale::class)->withTimestamps();
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function cashRegisters(): HasMany
    {
        return $this->hasMany(CashRegister::class);
    }
}
