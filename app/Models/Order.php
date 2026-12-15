<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    public const STATUSES = [
        'accepted' => 'Đã nhận',
        'rejected' => 'Bị từ chối',
        'cancelled' => 'Đã huỷ',
        'returned' => 'Đã hoàn',
    ];

    public const CHANNELS = [
        'shopee' => 'Shopee',
        'tiktok' => 'TikTok Shop',
        'web' => 'Website',
    ];

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'ordered_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'shortages' => 'array',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }
}
