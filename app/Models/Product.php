<?php

namespace App\Models;

use App\Models\Concerns\AuditsCompanyChanges;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class Product extends Model implements Auditable, HasMedia
{
    public const IMAGE_COLLECTION = 'images';

    public const IMAGE_CONVERSION = 'optimized';

    /** @use HasFactory<ProductFactory> */
    use AuditsCompanyChanges, HasFactory, InteractsWithMedia, SoftDeletes;

    protected $fillable = [
        'company_id', 'product_type_id', 'category_id', 'brand_id', 'manufacturer_id',
        'name', 'description', 'image', 'active',
    ];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function packs(): HasMany
    {
        return $this->hasMany(ProductPresentation::class);
    }

    public function legacyDetail(): HasOne
    {
        return $this->hasOne(LegacyProductDetail::class);
    }

    public function getDisplayNameAttribute(): string
    {
        return implode(' · ', array_filter([$this->name, $this->brand?->name,
            $this->legacyDetail?->pharmaceuticalForm?->name, $this->legacyDetail?->concentration?->name,
            $this->manufacturer?->name], fn ($value) => $value !== null));
    }

    public function manufacturer(): BelongsTo
    {
        return $this->belongsTo(Manufacturer::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function productType(): BelongsTo
    {
        return $this->belongsTo(ProductType::class);
    }

    public function additionalCategories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'product_additional_categories');
    }

    public function categoryIds(): array
    {
        return array_values(array_filter([$this->category_id, ...$this->additionalCategories->modelKeys()]));
    }

    public function subcategoryIds(): array
    {
        return $this->category?->parent_id ? $this->categoryIds() : [];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function inventoryMovements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class);
    }

    public function getImageUrlAttribute(): ?string
    {
        $mediaUrl = $this->getFirstMediaUrl(self::IMAGE_COLLECTION, self::IMAGE_CONVERSION);

        if ($mediaUrl !== '') {
            return $mediaUrl;
        }

        return $this->image ? Storage::disk('public')->url($this->image) : null;
    }

    public function registerMediaCollections(): void
    {
        $this
            ->addMediaCollection(self::IMAGE_COLLECTION)
            ->singleFile()
            ->useDisk('public')
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this
            ->addMediaConversion(self::IMAGE_CONVERSION)
            ->performOnCollections(self::IMAGE_COLLECTION)
            ->fit(Fit::Crop, 600, 600)
            ->format('webp')
            ->nonQueued();
    }
}
