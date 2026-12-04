<?php

namespace App\Services;

use App\Models\Company;

/**
 * Central quote math per spec §8.3 (Live financial summary), §9 (discount
 * cascade: item → category → global), §10 (trade-in deduction), §15 (currency).
 *
 * Returns the full totals object used by the builder summary, the persisted
 * Quote.totals snapshot, and the PDF templates (§12, §13).
 */
class QuoteCalculator
{
    /**
     * @param array $input {
     *     base_price: float,
     *     base_cost: float|null,
     *     variant_currency: string,  // EUR | USD
     *     exchange_rate: float|null, // USD->EUR; required if any USD cost
     *     options: [ { category, unit_price, quantity, unit_cost, discount_pct, currency } ],
     *     custom_items: [ { category, amount, cost, discount_pct } ],
     *     category_discounts: [ 'CC Configuration' => 5.0 ],
     *     global_discount_pct: float,
     *     trade_in_value: float,
     *     vat_rate: float,
     * }
     */
    public function compute(array $input, Company $company): array
    {
        $vatRate         = (float) ($input['vat_rate'] ?? $company->default_vat_rate ?? 20);
        $variantCurrency = $input['variant_currency'] ?? 'EUR';
        $rate            = $input['exchange_rate'] ?? null;

        // Convert base PRICE (not just cost) so a USD variant doesn't
        // flow through as if it were EUR. toEur returns the original
        // value when currency is EUR or when no rate is available, so
        // the EUR path is a no-op.
        $basePriceOriginal = (float) ($input['base_price'] ?? 0);
        $basePrice         = (float) ($this->toEur($basePriceOriginal, $variantCurrency, $rate) ?? $basePriceOriginal);
        $baseCost          = $this->toEur($input['base_cost'] ?? null, $variantCurrency, $rate);
        $categoryDiscounts  = $input['category_discounts'] ?? [];
        $tradeIn            = (float) ($input['trade_in_value'] ?? 0);

        // Each of the three quote-level discounts can be entered either as a
        // percentage or as a flat euro amount ("5000 EUR off" is how a dealer
        // actually negotiates). The whole cascade below is percentage-based,
        // so a euro entry is converted to the equivalent percentage of the
        // base it applies to and everything downstream — including the
        // per-line VAT scaling — keeps working unchanged.
        //
        // A euro amount comes straight off the price and VAT is then worked out
        // on what's left — no basis juggling. Typing "500 EUR off" removes 500
        // from the line, and the VAT below is charged on the discounted figure.
        $asPct = function (string $key, float $base) use ($input): float {
            $mode = $input[$key . '_discount_mode'] ?? 'pct';
            if ($mode === 'eur') {
                $amount = (float) ($input[$key . '_discount_amount'] ?? 0);
                if ($base <= 0) {
                    return 0.0;
                }
                // Never let a euro discount exceed what it is discounting.
                return min(100.0, max(0.0, $amount / $base * 100));
            }

            // Clamped like the euro path above: max="100" on the input is a
            // browser hint only, and a percentage typed past it (a dealer
            // meaning "500 EUR" in the % field) would drive the line negative.
            return min(100.0, max(0.0, (float) ($input[$key . '_discount_pct'] ?? 0)));
        };

        $boatDiscountPct = $asPct('boat', $basePrice);

        // Hull line (the base boat) — apply boat-level discount
        $hullLine            = $basePrice * (1 - $boatDiscountPct / 100);
        $boatDiscountAmount  = $basePrice - $hullLine;

        // Options
        $optionsRows = [];
        foreach (($input['options'] ?? []) as $opt) {
            $qty             = max(1, (int) ($opt['quantity'] ?? 1));
            $optCurrency     = $opt['currency'] ?? 'EUR';
            // Convert PRICE to EUR same way as base_price above.
            $unitOriginal    = (float) ($opt['unit_price'] ?? 0);
            $unit            = (float) ($this->toEur($unitOriginal, $optCurrency, $rate) ?? $unitOriginal);
            $unitCost        = $this->toEur($opt['unit_cost'] ?? null, $optCurrency, $rate);
            $lineGross       = $unit * $qty;
            $lineCost    = $unitCost !== null ? $unitCost * $qty : null;
            $itemDiscPct = (float) ($opt['discount_pct'] ?? 0);
            $afterItem   = $lineGross * (1 - $itemDiscPct / 100);

            $catPct      = (float) ($categoryDiscounts[$opt['category'] ?? ''] ?? 0);
            $afterCat    = $afterItem * (1 - $catPct / 100);

            // Per-option VAT — only honoured when the quote has the
            // "Apply per-option VAT separately" flag turned on. Default
            // behaviour applies the quote-wide rate to every line so
            // imported TVA columns don't silently change historical
            // quote math.
            $lineVatRate = (! empty($input['per_option_vat']) && isset($opt['vat_rate']) && $opt['vat_rate'] !== null && $opt['vat_rate'] !== '')
                ? (float) $opt['vat_rate']
                : (float) ($input['vat_rate'] ?? $company->default_vat_rate ?? 20);

            $optionsRows[] = [
                // Identity is carried through so the caller can persist the
                // snapshot without re-deriving which input produced which row
                // (engines live in this list too and must stay identifiable).
                'option_id'          => $opt['option_id'] ?? null,
                'source'             => $opt['source'] ?? null,
                // For an accessory: the engine line it was added under, so a
                // reopened quote puts it back beneath the same engine.
                'parent_id'          => $opt['parent_id'] ?? null,
                // Brand portal: which brand account's managed product this is.
                'brand_account_id'   => $opt['brand_account_id'] ?? null,
                // Accessory maker (e.g. Garmin), shown on the quote/PDF. Null for
                // boat options and engines, which carry no accessory brand.
                'brand'              => $opt['brand'] ?? null,
                // Spare-part reference / part number, shown on the quote/PDF.
                'reference'          => $opt['reference'] ?? null,
                'category'           => $opt['category'] ?? 'Options',
                'label'              => $opt['label'] ?? '',
                'description'        => $opt['description'] ?? null,
                'quantity'           => $qty,
                'unit_price'         => $unit,
                'unit_price_original'=> $unitOriginal,
                'currency_original'  => $optCurrency,
                'line_gross'         => round($lineGross, 2),
                'item_discount_pct'  => $itemDiscPct,
                'cat_discount_pct'   => $catPct,
                'line_after_cat'     => round($afterCat, 2),
                'line_vat_rate'      => $lineVatRate,
                'line_cost'          => $lineCost !== null ? round($lineCost, 2) : null,
                'has_real_cost'      => $unitCost !== null,
            ];
        }

        // Custom items (§8.1 step 5)
        $customRows = [];
        foreach (($input['custom_items'] ?? []) as $ci) {
            $amount      = (float) ($ci['amount'] ?? 0);
            // Older quote snapshots may not carry a `cost` key on custom
            // items — coalesce so editing them doesn't 500 on a missing key.
            $rawCost     = $ci['cost'] ?? null;
            $cost        = ($rawCost !== null && $rawCost !== '') ? (float) $rawCost : null;
            $itemDiscPct = (float) ($ci['discount_pct'] ?? 0);
            $afterItem   = $amount * (1 - $itemDiscPct / 100);
            // Custom items are their own category ("custom_items" for margin preset).
            $catPct      = (float) ($categoryDiscounts[$ci['category'] ?? 'custom_items'] ?? 0);
            $afterCat    = $afterItem * (1 - $catPct / 100);

            $customRows[] = [
                'category'          => $ci['category'] ?? 'custom_items',
                'label'             => $ci['label'] ?? '',
                'amount'            => $amount,
                'item_discount_pct' => $itemDiscPct,
                'cat_discount_pct'  => $catPct,
                'line_after_cat'    => round($afterCat, 2),
                'line_cost'         => $cost,
                'has_real_cost'     => $cost !== null,
            ];
        }

        // Engines live in $optionsRows for pricing, but the dealer negotiates
        // them separately from equipment options, so each block carries its own
        // discount and neither touches the other's rows.
        // A kit or propeller added under an engine belongs to the engine block:
        // the engine discount covers it and the engine margin preset prices it.
        $isEngine   = fn (array $r) => in_array($r['source'] ?? null, ['engine', 'accessory'], true);
        // Accessories from the dealer's accessories catalogue (GPS, audio…)
        // are a block of their own: neither block discount reaches them, only
        // their line discount and the quote-wide one.
        $isExtra    = fn (array $r) => ($r['source'] ?? null) === 'extra';
        $optionOnly = array_filter($optionsRows, fn ($r) => ! $isEngine($r) && ! $isExtra($r));
        $engineOnly = array_filter($optionsRows, $isEngine);
        $extraOnly  = array_filter($optionsRows, $isExtra);

        $optionsBeforeBlock = array_sum(array_column($optionOnly, 'line_after_cat'));
        $enginesBeforeBlock = array_sum(array_column($engineOnly, 'line_after_cat'));
        // Resolved here, not at the top: a euro-entered block discount is a
        // percentage of its block, which only exists once the rows are priced.
        $optionsDiscountPct   = $asPct('options', $optionsBeforeBlock);
        $enginesDiscountPct   = $asPct('engines', $enginesBeforeBlock);
        $optionsBlockDiscount = $optionsBeforeBlock * ($optionsDiscountPct / 100);
        $enginesBlockDiscount = $enginesBeforeBlock * ($enginesDiscountPct / 100);
        // Downstream (subtotal, margin, VAT) still works on one combined
        // options figure — only the discounting is split.
        $optionsSubtotal         = ($optionsBeforeBlock - $optionsBlockDiscount)
                                 + ($enginesBeforeBlock - $enginesBlockDiscount);
        $extrasSubtotal          = array_sum(array_column($extraOnly, 'line_after_cat'));
        $customSubtotal          = array_sum(array_column($customRows,  'line_after_cat'));
        $baseSubtotal            = $hullLine;

        $subtotalBeforeGlobal = $baseSubtotal + $optionsSubtotal + $extrasSubtotal + $customSubtotal;
        // Likewise: the global discount's base is everything above it.
        $globalDiscountPct    = $asPct('global', $subtotalBeforeGlobal);
        $globalDiscountAmount = $subtotalBeforeGlobal * ($globalDiscountPct / 100);
        $totalHt              = $subtotalBeforeGlobal - $globalDiscountAmount;

        // VAT is computed per line so an option imported with TVA = 10%
        // is taxed at 10% even when the quote default is 20%. Options
        // also absorb their share of the options-block + global discount
        // before being taxed, hence the two scale factors below. Lines
        // without their own rate (base price, custom items) use $vatRate.
        $optionsBlockScale = $optionsBeforeBlock > 0
            ? ($optionsBeforeBlock - $optionsBlockDiscount) / $optionsBeforeBlock : 1.0;
        $enginesBlockScale = $enginesBeforeBlock > 0
            ? ($enginesBeforeBlock - $enginesBlockDiscount) / $enginesBeforeBlock : 1.0;
        $globalScale       = $subtotalBeforeGlobal > 0 ? $totalHt / $subtotalBeforeGlobal : 1.0;
        $blockScaleOf      = fn (array $r): float => $isExtra($r) ? 1.0
            : ($isEngine($r) ? $enginesBlockScale : $optionsBlockScale);
        $vatAmount         = 0.0;
        $vatBreakdown      = [];   // [rate => taxable_amount]
        $addVat = function (float $ht, float $rate) use (&$vatAmount, &$vatBreakdown) {
            $vatAmount += $ht * ($rate / 100);
            $key = (string) $rate;
            $vatBreakdown[$key] = ($vatBreakdown[$key] ?? 0) + $ht;
        };
        $addVat($baseSubtotal * $globalScale, $vatRate);
        foreach ($optionsRows as $r) {
            $addVat($r['line_after_cat'] * $blockScaleOf($r) * $globalScale, $r['line_vat_rate']);
        }
        foreach ($customRows as $r) {
            $addVat($r['line_after_cat'] * $globalScale, $vatRate);
        }

        $totalTtc   = $totalHt + $vatAmount;
        $netPayable = $totalTtc - $tradeIn;

        // Margin (§3 cascade + §8.3), resolved line by line.
        //
        // Two things used to go wrong here.
        //
        // A cost of zero counted as a real cost. The field starts at zero and
        // stays there until somebody types a purchase price, so a 63 621 €
        // boat with nothing in the cost box was reported as 100% margin —
        // which is the one number on this panel nobody should ever believe.
        // Zero is the field left alone; type 0 and it still reads as unknown,
        // which for a boat is the right reading.
        //
        // And a quote that mixed priced-up and costless lines subtracted only
        // the known costs from the whole total, so every line without a cost
        // was counted as pure profit. A 100 000 € boat bought at 82 000 with
        // 20 000 € of costless options read as 38 000 € of margin instead of
        // 18 000 €.
        //
        // So each line answers for itself: it uses its purchase price if it
        // has one, and otherwise its category's preset. Engines answer to the
        // engine preset even though they ride in the options rows. Every net
        // is taken after its own discounts and after the quote-wide one,
        // because a discount comes out of the margin — that is what a discount
        // is.
        $realCost = 0.0;
        $estCost  = 0.0;
        $anyReal  = false;
        $anyEst   = false;

        $impliedCost = fn (float $net, string $category): float
            => $net * (1 - $company->marginForCategory($category) / 100);

        if ($baseCost !== null && $baseCost > 0) {
            $realCost += $baseCost;
            $anyReal   = true;
        } else {
            $estCost += $impliedCost($baseSubtotal * $globalScale, 'hull');
            $anyEst   = true;
        }

        foreach ($optionsRows as $r) {
            if ($r['has_real_cost'] && (float) $r['line_cost'] > 0) {
                $realCost += (float) $r['line_cost'];
                $anyReal   = true;
            } else {
                $scale   = $blockScaleOf($r) * $globalScale;
                $estCost += $impliedCost($r['line_after_cat'] * $scale, $isEngine($r) ? 'engine' : 'options');
                $anyEst   = true;
            }
        }

        foreach ($customRows as $r) {
            if ($r['has_real_cost'] && (float) $r['line_cost'] > 0) {
                $realCost += (float) $r['line_cost'];
                $anyReal   = true;
            } else {
                $estCost += $impliedCost($r['line_after_cat'] * $globalScale, 'custom_items');
                $anyEst   = true;
            }
        }

        $totalCost    = $realCost + $estCost;
        $marginAmount = $totalHt - $totalCost;
        $marginPct    = $totalHt > 0 ? ($marginAmount / $totalHt) * 100 : 0;
        $marginType   = $anyReal && $anyEst ? 'mixed' : ($anyReal ? 'real' : 'estimated');

        return [
            'base_price_gross'         => round($basePrice, 2),
            'base_price_original'      => $basePriceOriginal,
            'base_price_currency'      => $variantCurrency,
            'fx_rate_used'             => $rate,
            'boat_discount_mode'       => $input['boat_discount_mode'] ?? 'pct',
            'options_discount_mode'    => $input['options_discount_mode'] ?? 'pct',
            'global_discount_mode'     => $input['global_discount_mode'] ?? 'pct',
            'engines_discount_mode'    => $input['engines_discount_mode'] ?? 'pct',
            'boat_discount_pct'        => $boatDiscountPct,
            'boat_discount_amount'     => round($boatDiscountAmount, 2),
            'base_ht'                  => round($baseSubtotal, 2),

            'options_gross'           => round($optionsBeforeBlock, 2),
            'options_discount_pct'    => $optionsDiscountPct,
            'options_discount_amount' => round($optionsBlockDiscount, 2),
            'options_ht'              => round($optionsSubtotal, 2),

            'engines_gross'           => round($enginesBeforeBlock, 2),
            'engines_discount_pct'    => $enginesDiscountPct,
            'engines_discount_amount' => round($enginesBlockDiscount, 2),

            'accessories_ht'          => round($extrasSubtotal, 2),
            'custom_items_ht'         => round($customSubtotal, 2),
            'subtotal_ht'             => round($subtotalBeforeGlobal, 2),

            'global_discount_pct'     => $globalDiscountPct,
            'global_discount_amount'  => round($globalDiscountAmount, 2),

            'total_ht'                => round($totalHt, 2),
            'vat_rate'                => $vatRate,
            'vat_amount'              => round($vatAmount, 2),
            // Breakdown when option lines carry their own TVA. Maps rate
            // (string) → cumulative taxable amount at that rate. Lets the
            // view show "VAT (mixed)" with a tooltip listing each band.
            'vat_breakdown'           => array_map(fn ($v) => round($v, 2), $vatBreakdown),
            'total_ttc'               => round($totalTtc, 2),
            'trade_in_deduction'      => round($tradeIn, 2),
            'net_payable'             => round($netPayable, 2),
            'total_cost'              => round($totalCost, 2),
            'margin_amount'           => round($marginAmount, 2),
            'margin_pct'              => round($marginPct, 2),
            'margin_type'             => $marginType,
            'options_rows'            => $optionsRows,
            'custom_items_rows'       => $customRows,
        ];
    }

    private function toEur(mixed $amount, string $currency, ?float $rate): ?float
    {
        if ($amount === null || $amount === '') {
            return null;
        }
        $amount = (float) $amount;
        if (strtoupper($currency) === 'EUR') {
            return $amount;
        }
        if (strtoupper($currency) === 'USD' && $rate) {
            return $amount * $rate;
        }
        return $amount; // fallback — treat unknown currencies as already in EUR
    }

    private function applyItemDiscount(float $amount, float $pct): float
    {
        return $amount * (1 - $pct / 100);
    }
}
