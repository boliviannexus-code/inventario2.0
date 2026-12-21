<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'manufacturer_id' => $this->manufacturer_id,
            'manufacturer' => $this->whenLoaded('manufacturer', fn () => $this->manufacturer->only('id', 'name', 'country_id', 'website', 'active')),
            'brand_id' => $this->brand_id,
            'brand' => $this->whenLoaded('brand', fn () => $this->brand->only('id', 'name', 'description', 'logo_url', 'active')),
            'product_type_id' => $this->product_type_id,
            'product_type' => $this->whenLoaded('productType', fn () => $this->productType->only('id', 'name', 'code', 'tracks_inventory', 'requires_batch', 'requires_expiration', 'active')),
            'category_id' => $this->category_id,
            'subcategory_ids' => $this->whenLoaded('additionalCategories', fn () => $this->resource->subcategoryIds()),
            'category' => CategoryResource::make($this->whenLoaded('category')),
            'description' => $this->description,
            'image_url' => $this->image_url,
            'image' => $this->image,
            'active' => $this->active,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
