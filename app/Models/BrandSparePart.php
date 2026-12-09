<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBrand;
use App\Models\Concerns\HasLevelPrices;
use MongoDB\Laravel\Eloquent\Model;

/**
 * A spare part (after-sales replacement part) on a brand's boat model. Priced
 * like a BrandOption — a public price HT and optional exact purchase prices
 * per level (null = the level's %) — plus a `reference`, the part number the
 * dealer orders by. The dealer's purchase price falls in the "options"
 * discount category.
 *
 * BrandSync copies each live part into every connected dealer as a
 * CompanySparePart (brand_spare_part_id pointing back here) so the dealer can
 * put it on a spare-parts quote. Quotes keep a snapshot, so editing or
 * archiving a part never changes a quote already written.
 */
class BrandSparePart extends Model
{
    use BelongsToBrand, HasLevelPrices;

    protected $connection = 'mongodb';
    protected $table = 'brand_spare_parts';

    protected $fillable = [
        'brand_account_id',
        'managed_brand_id',
        'brand_model_id',
        'reference',   // part number / SKU — what the dealer orders by
        'label',       // part name
        'category',    // optional grouping (e.g. "Propulsion", "Engine")
        'price',       // public selling price HT
        'vat_rate',
        'currency',    // EUR | USD
        'level_prices',  // [L1, L2, L3] exact purchase prices; null = level %
        'position',
        'is_archived',
    ];

    protected $casts = [
        'price'       => 'float',
        'vat_rate'    => 'float',
        'is_archived' => 'boolean',
        'position'    => 'integer',
    ];
}
