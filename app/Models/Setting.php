<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    //
    protected $fillable = ['owner_whatsapp', 'currency', 'logo', 'sticker_price', 'low_stock_threshold', 'sheet_last_synced_at', 'sheet_last_error'];

    protected function casts(): array
    {
        return [
            'sticker_price' => 'decimal:2',
            'low_stock_threshold' => 'integer',
            'sheet_last_synced_at' => 'datetime',
        ];
    }

    public static function current(): self
    {
        return self::query()->firstOrCreate([], ['currency' => 'EGP']);
    }
}
