<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReservationSlot extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'reservation_id',
        'reservation_item_id',
        'category',
        'date',
        'time',
    ];

    protected $casts = [
        'date' => 'date:Y-m-d',
    ];

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ReservationItem::class, 'reservation_item_id');
    }
}
