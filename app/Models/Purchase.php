<?php

namespace App\Models;

use App\Models\Concerns\AuditsCompanyChanges;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

class Purchase extends Model implements Auditable
{
    use AuditsCompanyChanges, HasFactory, SoftDeletes;

    protected $fillable = [
        'entry_type', 'entry_key', 'document', 'confirmed_at', 'confirmed_by', 'voided_at', 'voided_by', 'void_reason',
        'supplier_id', 'manufacturer_id',
        'warehouse_id',
        'user_id',
        'reference',
        'sequence_number',
        'purchase_date',
        'subtotal',
        'tax',
        'total',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'purchase_date' => 'date',
            'sequence_number' => 'integer',
            'subtotal' => 'decimal:2',
            'tax' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    public function entryLabel(): string
    {
        return match ($this->entry_type) {
            'initial' => 'Inventario inicial',
            'adjustment' => 'Ajuste positivo',
            default => 'Compra',
        };
    }

    public function manufacturer(): BelongsTo
    {
        return $this->belongsTo(Manufacturer::class)->withTrashed();
    }

    public function originKey(): ?string
    {
        return $this->manufacturer_id ? 'manufacturer:'.$this->manufacturer_id
            : ($this->supplier_id ? 'supplier:'.$this->supplier_id : null);
    }

    public function originLabel(): string
    {
        if ($this->manufacturer_id) {
            return 'Laboratorio · '.$this->manufacturer?->name;
        }

        return $this->supplier ? 'Distribuidor · '.$this->supplier->name : '—';
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function details(): HasMany
    {
        return $this->hasMany(PurchaseDetail::class);
    }
}
