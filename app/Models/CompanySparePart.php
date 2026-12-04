<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use MongoDB\Laravel\Eloquent\Model;

/**
 * A spare part sold for a boat model (a replacement/after-sales part, not a
 * factory option). Lives under a CompanyBoatModel, like an option, but kept a
 * separate thing so the "spare-parts quote" can list a model's parts on their
 * own. Reference is the part number the dealer orders by.
 *
 * Quotes keep a snapshot, so editing or deleting a part never changes a quote
 * already written.
 */
class CompanySparePart extends Model
{
    use BelongsToTenant;

    public const CURRENCIES = ['EUR', 'USD'];

    protected $connection = 'mongodb';
    protected $collection = 'company_spare_parts';

    protected $fillable = [
        'company_id',
        'company_model_id',
        'reference',   // part number / SKU — what the dealer orders by
        'label',       // part name
        'category',    // optional grouping (e.g. "Hull", "Electrical")
        'price',       // selling price HT
        'cost',        // purchase price HT
        'cost_mode',   // 'amount' (typed €) | 'pct' (% of price)
        'cost_pct',    // the % when cost_mode = pct; cost tracks price
        'vat_rate',
        'currency',    // EUR | USD
        'position',
        'is_archived',
    ];

    protected $casts = [
        'price'       => 'float',
        'cost'        => 'float',
        'cost_pct'    => 'float',
        'vat_rate'    => 'float',
        'position'    => 'integer',
        'is_archived' => 'boolean',
    ];

    public function model()
    {
        return $this->belongsTo(CompanyBoatModel::class, 'company_model_id');
    }
}
