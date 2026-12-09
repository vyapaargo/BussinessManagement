<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RestaurantStockMovement extends Model
{
    use \App\Traits\BelongsToOrganization;
    use \App\Traits\BelongsToLocation;

    protected $guarded = ['id'];

    protected $casts = [
        'quantity' => 'decimal:3',
        'balance_after' => 'decimal:3',
    ];

    public function ingredient()
    {
        return $this->belongsTo(RestaurantIngredient::class, 'restaurant_ingredient_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function order()
    {
        return $this->belongsTo(RestaurantOrder::class, 'restaurant_order_id');
    }
}
