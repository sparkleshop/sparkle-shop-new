<?php

namespace App\Models;

use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    protected $fillable = ['name', 'price', 'category', 'image', 'image_path', 'source', 'sheet_code', 'stock_quantity', 'pending_sheet_delta', 'image_url', 'is_active', 'sheet_synced_at'];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'stock_quantity' => 'integer',
            'pending_sheet_delta' => 'integer',
            'is_active' => 'boolean',
            'sheet_synced_at' => 'datetime',
        ];
    }

    public function availableQuantity(): int
    {
        return max(0, (int) $this->stock_quantity - (int) $this->pending_sheet_delta);
    }

    public function stockStatus(int $lowStockThreshold): string
    {
        if ($this->availableQuantity() === 0) {
            return 'out_of_stock';
        }

        return $this->availableQuantity() <= $lowStockThreshold ? 'low_stock' : 'in_stock';
    }
}
