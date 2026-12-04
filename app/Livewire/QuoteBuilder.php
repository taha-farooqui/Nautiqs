<?php

namespace App\Livewire;

use App\Models\Client;
use App\Models\CompanyBoatModel;
use App\Models\CompanyBoatVariant;
use App\Models\CompanyBrand;
use App\Models\CompanyOption;
use App\Models\Engine;
use App\Models\EngineAccessory;
use App\Models\Accessory;
use App\Models\Quote;
use App\Models\QuoteCounter;
use App\Services\QuoteCalculator;
use App\Support\Pii\Search;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Spec §8 Quote Builder — two-column reactive builder with live totals
 * under 100ms per §18.2. All calculations delegated to QuoteCalculator
 * so the builder summary, the persisted Quote.totals snapshot, and the
 * PDF totals all agree bit-for-bit.
 */
class QuoteBuilder extends Component
{
    // Mode
    public ?string $quoteId = null;              // edit mode when set
    public bool $isEdit = false;

    // Quote type (§ new): 'boat' is the full flow; 'engine' is engines only
    // (no boat); 'spare_parts' picks a model then its spare parts. The builder
    // shows only the sections a type needs; 'boat' behaves exactly as before.
    public string $type = 'boat';

    // Spare-parts quote: the model's spare parts chosen, id => qty, + per-line %.
    public array $selectedSpareParts = [];
    public array $sparePartDiscounts = [];

    // §8.1 Step 1 — Client
    public string $client_mode = 'existing'; // 'existing' | 'guest'
    public ?string $client_id = null;

    // Inline "quick add client" drawer — lets the dealer create a client
    // mid-quote without losing in-progress builder state.
    public bool   $quickClientOpen      = false;
    public string $quickClientFirstName = '';
    public string $quickClientLastName  = '';
    public string $quickClientEmail     = '';
    public string $quickClientPhone     = '';
    public string $quickClientCompany   = '';

    // §8.1 Step 2 — Model
    public ?string $brand_id = null;
    public ?string $model_id = null;

    // §8.1 Step 3 — Variant
    public ?string $variant_id = null;

    // §8.1 Step 4 — Options: selected[option_id] = qty
    public array $selectedOptions = [];
    public array $optionDiscounts = [];  // [option_id => pct]

    // Global engines (§ matches old software's "Options Globales"). Engines
    // live in their own per-company library and can be attached to any quote
    // independent of the chosen boat. Map: [engine_id => qty].
    public array $selectedEngines = [];

    // Per-engine discount %, keyed by the same namespaced engine id.
    public array $engineDiscounts = [];

    // Kits and propellers added under an engine: "{engineId}|{accessoryId}"
    // => qty. Keyed by both, so one propeller under two engines is two lines.
    public array $selectedAccessories = [];
    public array $accessoryDiscounts = [];

    // Accessories from the dealer's accessories catalogue (GPS, audio, fishing
    // gear), tied to no boat or engine: accessory id => qty. Called "extras"
    // in the code because "accessory" already means the engine kits above.
    public array $selectedExtras = [];
    public array $extraDiscounts = [];

    // §8.1 Step 5 — Custom line items
    public array $custom_items = [];

    // §8.1 Step 6 — Discounts (§9) — three explicit levels per client mockup.
    // Untyped (not float) so a cleared field holds "" instead of crashing
    // Livewire hydration; the calculator + save() coerce "" → 0.
    public array $category_discounts = [];
    public $boat_discount_pct = 0;
    public $options_discount_pct = 0;
    public $global_discount_pct = 0;

    // Each level can be entered as a percentage or as a flat euro amount —
    // dealers negotiate in both ("10% off" vs "5000 EUR off"). The mode picks
    // which of the two values above/below is live; the calculator converts a
    // euro entry into the equivalent percentage of whatever it discounts.
    public string $boat_discount_mode    = 'pct'; // pct | eur
    public string $options_discount_mode = 'pct';
    public string $global_discount_mode  = 'pct';
    // Engines are negotiated separately from equipment options, so they get
    // their own block discount rather than riding on the options one.
    public string $engines_discount_mode = 'pct';
    public $boat_discount_amount    = 0;
    public $options_discount_amount = 0;
    public $global_discount_amount  = 0;
    public $engines_discount_pct    = 0;
    public $engines_discount_amount = 0;

    // Summary view mode (vendor sees margin, client doesn't)
    public string $view_mode = 'client'; // 'client' | 'vendor'

    // §8.1 Step 7 — Trade-in (§10) — simplified: value only, deducted from total
    public bool $hasTradeIn = false;
    public $trade_in_value = 0; // untyped so a cleared field doesn't crash hydration
    public string $trade_in_label = ''; // optional name (e.g. the traded-in boat) — shown on the quote

    // §15 Multi-currency
    public ?float $exchange_rate = null;

    // VAT + display mode. Intentionally UNtyped: a typed float can't hold the
    // empty string Livewire sends when the field is cleared (it 500s, and a
    // nullable float silently keeps the old value). As a plain property it
    // holds "" on clear, and vatRateValue() coerces a blank/null rate to 0
    // so an empty VAT field means 0%, not the 20% default.
    public $vat_rate = 20.0;
    public string $display_mode = 'HT';
    // Off by default — when on, each option's individual VAT rate (from
    // the TVA column at import) is applied per line instead of the
    // quote-wide rate. Old quotes stay unchanged.
    public bool $per_option_vat = false;

    // Internal notes (§11.4)
    public string $internal_notes = '';

    // §12 Terms & conditions — printed on the PDF. Blank → falls back to the
    // hardcoded defaults in the PDF template.
    public string $terms_payment   = '';
    public string $terms_delivery  = '';
    public string $terms_warranty  = '';
    public string $terms_notes     = '';

    // Validity, printed on the PDF. 'default' = 30 days from today (how
    // quotes are dated in France); 'custom' = the date picked in $valid_until (never in the past).
    public string $validity_mode = 'default';
    public string $valid_until   = '';

    public function mount(?string $quoteId = null, ?string $preselectedClientId = null)
    {
        if ($quoteId) {
            $this->quoteId = $quoteId;
            $this->isEdit = true;
            $this->loadFromQuote();
        } else {
            $this->valid_until  = $this->thirtyDaysFromToday();
            $this->vat_rate     = (float) (auth()->user()->company?->default_vat_rate ?? 20);
            $this->display_mode = auth()->user()->company?->default_display_mode ?? 'HT';
            if ($preselectedClientId) {
                $this->client_id = $preselectedClientId;
            }
        }
    }

    private function loadFromQuote(): void
    {
        $quote = Quote::findOrFail($this->quoteId);
        if (! $quote->isEditable()) {
            abort(403, 'Only draft quotes are editable.');
        }

        $this->client_id   = $quote->client_id;
        $this->client_mode = $quote->client_id ? 'existing' : 'guest';
        $this->model_id    = $quote->model_id;
        // Quotes store the company-tier model id, not the global one.
        $model = CompanyBoatModel::find($this->model_id);
        $this->brand_id   = $model?->company_brand_id;
        $this->variant_id = $quote->variant_id;
        $this->type       = $quote->type ?? 'boat';

        $this->selectedOptions = [];
        $this->optionDiscounts = [];
        $this->selectedEngines = [];
        $this->engineDiscounts = [];
        $this->selectedAccessories = [];
        $this->accessoryDiscounts = [];
        $this->selectedExtras = [];
        $this->extraDiscounts = [];
        $this->selectedSpareParts = [];
        $this->sparePartDiscounts = [];
        foreach (($quote->options ?? []) as $row) {
            if (empty($row['option_id'])) continue;
            if (($row['source'] ?? null) === 'spare') {
                if (str_starts_with($row['option_id'], 'spare:')) {
                    $id = substr($row['option_id'], 6);
                    $this->selectedSpareParts[$id] = $row['quantity'] ?? 1;
                    $this->sparePartDiscounts[$id] = $row['item_discount_pct'] ?? $row['discount_pct'] ?? 0;
                }
                continue;
            }
            if (($row['source'] ?? null) === 'extra') {
                if (str_starts_with($row['option_id'], 'extra:')) {
                    $id = substr($row['option_id'], 6);
                    $this->selectedExtras[$id] = $row['quantity'] ?? 1;
                    $this->extraDiscounts[$id] = $row['item_discount_pct'] ?? $row['discount_pct'] ?? 0;
                }
                continue;
            }
            // An accessory goes back under the engine it was added to. Checked
            // first: falling through would re-load it as an equipment option.
            if (($row['source'] ?? null) === 'accessory') {
                if (! empty($row['parent_id']) && str_starts_with($row['option_id'], 'acc:')) {
                    $key = $row['parent_id'] . '|' . substr($row['option_id'], 4);
                    $this->selectedAccessories[$key] = $row['quantity'] ?? 1;
                    $this->accessoryDiscounts[$key]  = $row['item_discount_pct'] ?? $row['discount_pct'] ?? 0;
                }
                continue;
            }
            // Distinguish engines from regular options when re-loading.
            if (($row['source'] ?? null) === 'engine') {
                $this->selectedEngines[$row['option_id']] = $row['quantity'] ?? 1;
                $this->engineDiscounts[$row['option_id']] = $row['item_discount_pct'] ?? $row['discount_pct'] ?? 0;
            } else {
                $this->selectedOptions[$row['option_id']] = $row['quantity'] ?? 1;
                $this->optionDiscounts[$row['option_id']] = $row['discount_pct'] ?? 0;
            }
        }

        $this->custom_items        = $quote->custom_items ?? [];
        $this->category_discounts  = $quote->category_discounts ?? [];
        $this->boat_discount_pct    = (float) ($quote->boat_discount_pct ?? 0);
        $this->options_discount_pct = (float) ($quote->options_discount_pct ?? 0);
        $this->global_discount_pct = (float) ($quote->global_discount_pct ?? 0);
        // Quotes saved before euro discounts existed have no mode — they were
        // all percentages, so 'pct' is the correct default for them.
        $this->boat_discount_mode      = $quote->boat_discount_mode    ?? 'pct';
        $this->options_discount_mode   = $quote->options_discount_mode ?? 'pct';
        $this->global_discount_mode    = $quote->global_discount_mode  ?? 'pct';
        $this->engines_discount_mode   = $quote->engines_discount_mode ?? 'pct';
        $this->engines_discount_pct    = (float) ($quote->engines_discount_pct ?? 0);
        $this->engines_discount_amount = (float) ($quote->engines_discount_amount ?? 0);
        $this->boat_discount_amount    = (float) ($quote->boat_discount_amount ?? 0);
        $this->options_discount_amount = (float) ($quote->options_discount_amount ?? 0);
        $this->global_discount_amount  = (float) ($quote->global_discount_amount ?? 0);
        $this->exchange_rate       = $quote->exchange_rate;
        $this->vat_rate            = (float) ($quote->vat_rate ?? 20);
        $this->per_option_vat      = (bool) ($quote->per_option_vat ?? false);
        $this->display_mode        = $quote->display_mode ?? 'HT';
        $this->internal_notes      = $quote->internal_notes ?? '';
        $this->terms_payment       = $quote->terms['payment']  ?? '';
        $this->terms_delivery      = $quote->terms['delivery'] ?? '';
        $this->terms_warranty      = $quote->terms['warranty'] ?? '';
        $this->terms_notes         = $quote->terms['notes']    ?? '';
        // A saved date is kept as the dealer's choice; quotes from before
        // validity existed start at the 30-day default.
        if ($quote->expires_at) {
            $this->validity_mode = 'custom';
            $this->valid_until   = $quote->expires_at->format('Y-m-d');
        } else {
            $this->valid_until   = $this->thirtyDaysFromToday();
        }

        if (is_array($quote->trade_in) && (($quote->trade_in['value'] ?? 0) > 0)) {
            $this->hasTradeIn = true;
            $this->trade_in_value = (float) ($quote->trade_in['value'] ?? 0);
            $this->trade_in_label = (string) ($quote->trade_in['description'] ?? '');
        }
    }

    #[Computed]
    public function clients()
    {
        // Surnames are encrypted, so the database cannot order them.
        return Client::whereNull('archived_at')->get()
            ->sortBy(fn (Client $c) => Search::nameKey($c->last_name, $c->first_name))
            ->values();
    }

    #[Computed]
    public function brands()
    {
        // Spec §6 — only show brands the dealership has activated. Includes
        // both global-sourced (copied) and private brands.
        //
        // A brand with nothing sellable under it is a dead end: picking it
        // leaves the model list empty and the dealer wondering what they did
        // wrong. Brands arrive here automatically — the platform fans every
        // new global brand out to every dealership — so an empty one is
        // normal, not a mistake, and it simply has no place in the builder.
        // Same sellability test as models() below, run once for all brands.
        $brands = CompanyBrand::where('is_active', true)->orderBy('name')->get();

        $liveModels = CompanyBoatModel::whereIn(
                'company_brand_id',
                $brands->pluck('_id')->map(fn ($i) => (string) $i)->all()
            )
            ->where('is_archived', false)
            ->get(['_id', 'company_brand_id']);

        $sellableModelIds = CompanyBoatVariant::whereIn(
                'company_model_id',
                $liveModels->pluck('_id')->map(fn ($i) => (string) $i)->all()
            )
            ->where('is_active', true)
            ->where('is_archived', false)
            ->pluck('company_model_id')->map(fn ($i) => (string) $i)->unique()->all();

        $brandsWithBoats = $liveModels
            ->filter(fn ($m) => in_array((string) $m->_id, $sellableModelIds, true))
            ->pluck('company_brand_id')->map(fn ($i) => (string) $i)->unique()->all();

        return $brands
            // Never drop the brand this quote is already on, or reopening an
            // older draft would silently blank the selection.
            ->filter(fn ($b) => in_array((string) $b->_id, $brandsWithBoats, true)
                || (string) $b->_id === (string) $this->brand_id)
            ->values();
    }

    #[Computed]
    public function models()
    {
        if (! $this->brand_id) return collect();

        $models = CompanyBoatModel::where('company_brand_id', $this->brand_id)
            ->where('is_archived', false)
            ->orderBy('name')
            ->get();

        // Only "Active" boats are sellable: a boat with no selectable version
        // is a Draft and must not appear in the quote builder. (Status is
        // derived from whether the model has any active, non-archived variant.)
        $sellableModelIds = CompanyBoatVariant::whereIn(
                'company_model_id',
                $models->pluck('_id')->map(fn ($i) => (string) $i)->all()
            )
            ->where('is_active', true)
            ->where('is_archived', false)
            ->pluck('company_model_id')->map(fn ($i) => (string) $i)->unique()->all();

        return $models
            ->filter(fn ($m) => in_array((string) $m->_id, $sellableModelIds, true))
            ->values();
    }

    #[Computed]
    public function variants()
    {
        if (! $this->model_id) return collect();
        // is_active=false hides cherry-picked-out variants from the builder
        // without losing the snapshot.
        return CompanyBoatVariant::where('company_model_id', $this->model_id)
            ->where('is_active', true)
            ->where('is_archived', false)
            ->get();
    }

    #[Computed]
    public function variant()
    {
        return $this->variant_id ? CompanyBoatVariant::find($this->variant_id) : null;
    }

    #[Computed]
    public function options()
    {
        if (! $this->model_id) return collect();
        return CompanyOption::where('company_model_id', $this->model_id)
            ->where('is_archived', false)
            ->orderBy('position')
            ->get()
            ->groupBy('category');
    }

    public function updatedBrandId()      { $this->model_id = null; $this->variant_id = null; $this->selectedOptions = []; $this->selectedSpareParts = []; $this->sparePartDiscounts = []; }
    public function updatedModelId()      { $this->variant_id = null; $this->selectedOptions = []; $this->selectedSpareParts = []; $this->sparePartDiscounts = []; }

    /** Switch the quote type, clearing selections that don't belong to it. */
    public function setType(string $type): void
    {
        if (! in_array($type, ['boat', 'engine', 'spare_parts'], true)) return;
        $this->type = $type;

        if ($type !== 'boat') {
            $this->variant_id = null;
            $this->selectedOptions = [];
            $this->optionDiscounts = [];
            $this->boat_discount_pct = 0;    $this->boat_discount_amount = 0;
            $this->options_discount_pct = 0; $this->options_discount_amount = 0;
        }
        if ($type !== 'spare_parts') {
            $this->selectedSpareParts = [];
            $this->sparePartDiscounts = [];
        }
        if ($type === 'engine') {
            $this->brand_id = null; $this->model_id = null;
        }
        if ($type === 'spare_parts') {
            // A spare-parts quote carries no engines, accessories or trade-in.
            $this->selectedEngines = [];     $this->engineDiscounts = [];
            $this->selectedAccessories = []; $this->accessoryDiscounts = [];
            $this->selectedExtras = [];      $this->extraDiscounts = [];
            $this->hasTradeIn = false;
        }
    }

    /**
     * Open the inline quick-add-client drawer with a clean form.
     */
    public function openQuickClient(): void
    {
        $this->quickClientFirstName = '';
        $this->quickClientLastName  = '';
        $this->quickClientEmail     = '';
        $this->quickClientPhone     = '';
        $this->quickClientCompany   = '';
        $this->resetErrorBag(['quickClientFirstName', 'quickClientLastName', 'quickClientEmail', 'quickClientPhone', 'quickClientCompany']);
        $this->quickClientOpen      = true;
    }

    public function closeQuickClient(): void
    {
        $this->quickClientOpen = false;
    }

    /**
     * Persist a client from the inline drawer and select them as the
     * quote's client. The clients computed property is invalidated so the
     * select repopulates with the new entry.
     */
    public function saveQuickClient(): void
    {
        $data = $this->validate([
            'quickClientFirstName' => 'required|string|max:100',
            'quickClientLastName'  => 'required|string|max:100',
            'quickClientEmail'     => 'nullable|email|max:200',
            'quickClientPhone'     => 'nullable|string|max:50',
            'quickClientCompany'   => 'nullable|string|max:200',
        ], [], [
            'quickClientFirstName' => 'first name',
            'quickClientLastName'  => 'last name',
            'quickClientEmail'     => 'email',
        ]);

        $client = Client::create([
            'company_id'   => auth()->user()->company_id,
            'first_name'   => $data['quickClientFirstName'],
            'last_name'    => $data['quickClientLastName'],
            'email'        => $data['quickClientEmail'] ?: null,
            'phone'        => $data['quickClientPhone'] ?: null,
            'company_name' => $data['quickClientCompany'] ?: null,
        ]);

        // Refresh the clients dropdown + select the freshly created one.
        unset($this->clients);
        $this->client_mode = 'existing';
        $this->client_id   = (string) $client->_id;
        $this->quickClientOpen = false;

        $this->dispatch('toast', message: "Client «{$client->first_name} {$client->last_name}» added.");
    }

    public function toggleOption(string $optionId): void
    {
        if (isset($this->selectedOptions[$optionId])) {
            unset($this->selectedOptions[$optionId], $this->optionDiscounts[$optionId]);
        } else {
            $this->selectedOptions[$optionId] = 1;
        }
    }

    #[Computed]
    public function engines()
    {
        // Engines are dealer-owned only — the platform global library is no
        // longer offered. Ids stay namespaced "private:..." so toggleEngine()
        // and save() resolve them (and so old quotes that still reference a
        // "global:..." id keep working at save time).
        $all = Engine::where('is_archived', false)
            ->orderBy('brand')->orderBy('code')->get()
            ->map(fn ($e) => (object) [
                'id'         => 'private:' . (string) $e->_id,
                'brand'      => $e->brand,
                'code'       => $e->code,
                'horsepower' => $e->horsepower,
                'fuel'       => $e->fuel,
                'price'      => (float) $e->price,
                'cost'       => (float) ($e->cost ?? 0),
                'currency'   => $e->currency ?? 'EUR',
                'source'     => 'yours',
            ])
            ->sortBy(fn ($e) => $e->brand . ' ' . $e->code)
            ->values();

        // Filter to engines matching the variant's HP rating. Variants name
        // their power in the title, e.g. "Cap Camarat 7.5 WA — 250HP" or
        // "Cap Camarat 7.5 BR — 2× 150HP" — we extract every HP figure and
        // keep engines whose horsepower matches any of them. If we can't
        // parse a number from the name, fall back to the full list rather
        // than hiding everything.
        $hpTargets = $this->variantHpTargets();
        if (! empty($hpTargets)) {
            $matching = $all->filter(fn ($e) => $e->horsepower && in_array((int) $e->horsepower, $hpTargets, true))->values();
            if ($matching->isNotEmpty()) return $matching;
        }
        return $all;
    }

    /**
     * Parse the selected variant's name for HP figures. Returns an array
     * of unique horsepower integers — e.g. "2× 150HP" → [150], "200/250HP"
     * → [200, 250]. Empty array when no variant is selected or no HP token
     * could be extracted.
     */
    private function variantHpTargets(): array
    {
        $variant = $this->variant;
        if (! $variant || empty($variant->name)) return [];
        if (! preg_match_all('/(\d{2,4})\s*HP/i', $variant->name, $m)) return [];
        return array_values(array_unique(array_map('intval', $m[1])));
    }

    public function toggleEngine(string $engineId): void
    {
        if (isset($this->selectedEngines[$engineId])) {
            unset($this->selectedEngines[$engineId], $this->engineDiscounts[$engineId]);
            // Its kit and propeller go with it.
            foreach ($this->accessoryKeysOf($engineId) as $key) {
                unset($this->selectedAccessories[$key], $this->accessoryDiscounts[$key]);
            }
        } else {
            $this->selectedEngines[$engineId] = 1;
        }
    }

    /** @return array<int, string> keys of the accessories added under this engine */
    private function accessoryKeysOf(string $engineId): array
    {
        return array_values(array_filter(
            array_keys($this->selectedAccessories),
            fn ($k) => str_starts_with($k, $engineId . '|')
        ));
    }

    /**
     * Add a suggested kit or propeller under an engine. Quantity starts at the
     * engine's: twin engines take two propellers.
     */
    public function addAccessory(string $engineId, string $accessoryId): void
    {
        if (! isset($this->selectedEngines[$engineId]) || ! EngineAccessory::find($accessoryId)) {
            return;
        }
        $key = $engineId . '|' . $accessoryId;
        $this->selectedAccessories[$key] ??= (int) $this->selectedEngines[$engineId];
    }

    /** Every accessory linked to this engine that is not on the quote yet. */
    public function addAllAccessories(string $engineId): void
    {
        $engine = $this->engineModel($engineId);
        foreach ($engine?->accessoryIds() ?? [] as $accessoryId) {
            $this->addAccessory($engineId, $accessoryId);
        }
    }

    public function removeAccessory(string $key): void
    {
        unset($this->selectedAccessories[$key], $this->accessoryDiscounts[$key]);
    }

    public function setAccessoryQty(string $key, $qty): void
    {
        if (! isset($this->selectedAccessories[$key])) {
            return;
        }
        $this->selectedAccessories[$key] = max(1, min((int) $qty, 99));
    }

    public function setAccessoryDiscount(string $key, $pct): void
    {
        if (! isset($this->selectedAccessories[$key])) {
            return;
        }
        $pct = ($pct === '' || $pct === null) ? 0 : (float) $pct;
        $this->accessoryDiscounts[$key] = max(0, min($pct, 100));
    }

    private function engineModel(string $engineId): ?Engine
    {
        [$ns, $rawId] = array_pad(explode(':', $engineId, 2), 2, null);

        return $ns === 'private' && $rawId ? Engine::find($rawId) : null;
    }

    /**
     * The accessories added under one engine, kit first, as [key, model, qty]
     * — shared by the builder rows and the priced payload so the two list
     * them in the same order.
     *
     * @param  \Illuminate\Support\Collection  $models  EngineAccessory keyed by id
     */
    private function accessoryLinesOf(string $engineId, $models): array
    {
        $lines = [];
        foreach ($this->accessoryKeysOf($engineId) as $key) {
            $accessoryId = explode('|', $key, 2)[1] ?? '';
            if (isset($models[$accessoryId])) {
                $lines[] = [$key, $models[$accessoryId], (int) $this->selectedAccessories[$key]];
            }
        }
        usort($lines, fn ($a, $b) => ($a[1]->type === EngineAccessory::TYPE_KIT ? 0 : 1) <=> ($b[1]->type === EngineAccessory::TYPE_KIT ? 0 : 1));

        return $lines;
    }

    /** One query for every accessory the quote uses or its engines suggest. */
    private function accessoryModels(iterable $engines = []): \Illuminate\Support\Collection
    {
        $ids = [];
        foreach (array_keys($this->selectedAccessories) as $key) {
            $ids[] = explode('|', $key, 2)[1] ?? '';
        }
        foreach ($engines as $engine) {
            array_push($ids, ...$engine->accessoryIds());
        }
        $ids = array_values(array_unique(array_filter($ids)));

        return $ids
            ? EngineAccessory::whereIn('_id', $ids)->get()->keyBy(fn ($a) => (string) $a->_id)
            : collect();
    }

    /**
     * Discount % on a single engine line, mirroring the per-option discount.
     * A cleared field means 0, and the value is clamped to 0–100 so a typo
     * can't invert the line total.
     */
    public function setEngineDiscount(string $engineId, $pct): void
    {
        if (! isset($this->selectedEngines[$engineId])) {
            return;
        }

        $pct = ($pct === '' || $pct === null) ? 0 : (float) $pct;
        $this->engineDiscounts[$engineId] = max(0, min($pct, 100));
    }

    /**
     * Quantity for an already-selected engine — twin/triple installations are
     * common, so the same engine can be on the quote 2 or 3 times. Clearing
     * the field (or entering < 1) keeps it at 1 rather than dropping the row;
     * removal is the explicit X button.
     */
    public function setEngineQty(string $engineId, $qty): void
    {
        if (! isset($this->selectedEngines[$engineId])) {
            return;
        }

        $qty = (int) $qty;
        $this->selectedEngines[$engineId] = max(1, min($qty, 99));

        // The engine's accessories follow: a second engine needs a second
        // propeller. Adjustable afterwards — twin engines often share one kit.
        foreach ($this->accessoryKeysOf($engineId) as $key) {
            $this->selectedAccessories[$key] = $this->selectedEngines[$engineId];
        }
    }

    /** The dealer's whole accessories catalogue, for the picker. */
    #[Computed]
    public function accessoryCatalogue()
    {
        return Accessory::orderBy('label')->get();
    }

    public function toggleExtra(string $accessoryId): void
    {
        if (isset($this->selectedExtras[$accessoryId])) {
            unset($this->selectedExtras[$accessoryId], $this->extraDiscounts[$accessoryId]);
        } elseif (Accessory::find($accessoryId)) {
            $this->selectedExtras[$accessoryId] = 1;
        }
    }

    public function setExtraQty(string $accessoryId, $qty): void
    {
        if (isset($this->selectedExtras[$accessoryId])) {
            $this->selectedExtras[$accessoryId] = max(1, min((int) $qty, 99));
        }
    }

    public function setExtraDiscount(string $accessoryId, $pct): void
    {
        if (! isset($this->selectedExtras[$accessoryId])) {
            return;
        }
        $pct = ($pct === '' || $pct === null) ? 0 : (float) $pct;
        $this->extraDiscounts[$accessoryId] = max(0, min($pct, 100));
    }

    /**
     * The accessories on the quote, in the order they were added. One that
     * was deleted from the catalogue since drops out, like a deleted option.
     */
    #[Computed]
    public function selectedExtraRows()
    {
        if (empty($this->selectedExtras)) {
            return collect();
        }
        $byId = Accessory::whereIn('_id', array_keys($this->selectedExtras))->get()
            ->keyBy(fn ($a) => (string) $a->_id);

        return collect($this->selectedExtras)
            ->map(function ($qty, $id) use ($byId) {
                $a = $byId[$id] ?? null;
                if (! $a) return null;
                $discount = (float) ($this->extraDiscounts[$id] ?? 0);

                return (object) [
                    'id'       => $id,
                    'model'    => $a,
                    'label'    => $a->label,
                    'brand'    => $a->brand ?: null,
                    'price'    => (float) $a->price,
                    'currency' => $a->currency ?: 'EUR',
                    'quantity' => (int) $qty,
                    'discount' => $discount,
                    'line'     => (float) $a->price * (int) $qty * (1 - $discount / 100),
                ];
            })
            ->filter()
            ->values();
    }

    /** The selected model's spare parts, for the spare-parts picker. */
    #[Computed]
    public function sparePartCatalogue()
    {
        if (! $this->model_id) return collect();

        return \App\Models\CompanySparePart::where('company_model_id', $this->model_id)
            ->where('is_archived', '!=', true)->orderBy('position')->orderBy('label')->get();
    }

    public function toggleSparePart(string $id): void
    {
        if (isset($this->selectedSpareParts[$id])) {
            unset($this->selectedSpareParts[$id], $this->sparePartDiscounts[$id]);
        } elseif (\App\Models\CompanySparePart::find($id)) {
            $this->selectedSpareParts[$id] = 1;
        }
    }

    public function setSparePartQty(string $id, $qty): void
    {
        if (isset($this->selectedSpareParts[$id])) {
            $this->selectedSpareParts[$id] = max(1, min((int) $qty, 999));
        }
    }

    public function setSparePartDiscount(string $id, $pct): void
    {
        if (! isset($this->selectedSpareParts[$id])) return;
        $pct = $pct === '' ? 0 : (float) $pct;
        $this->sparePartDiscounts[$id] = max(0, min($pct, 100));
    }

    /** The spare parts on the quote, resolved from the catalogue, in order. */
    #[Computed]
    public function selectedSparePartRows()
    {
        if (empty($this->selectedSpareParts)) {
            return collect();
        }
        $byId = \App\Models\CompanySparePart::whereIn('_id', array_keys($this->selectedSpareParts))->get()
            ->keyBy(fn ($p) => (string) $p->_id);

        return collect($this->selectedSpareParts)
            ->map(function ($qty, $id) use ($byId) {
                $p = $byId[$id] ?? null;
                if (! $p) return null;
                $discount = (float) ($this->sparePartDiscounts[$id] ?? 0);

                return (object) [
                    'id'        => $id,
                    'model'     => $p,
                    'reference' => $p->reference ?: null,
                    'label'     => $p->label,
                    'price'     => (float) $p->price,
                    'currency'  => $p->currency ?: 'EUR',
                    'quantity'  => (int) $qty,
                    'discount'  => $discount,
                    'line'      => (float) $p->price * (int) $qty * (1 - $discount / 100),
                ];
            })
            ->filter()
            ->values();
    }

    /**
     * The chosen engines, resolved straight from the library so a selection
     * survives a variant change that filters it out of the HP-matched list.
     */
    #[Computed]
    public function selectedEngineRows()
    {
        if (empty($this->selectedEngines)) {
            return collect();
        }

        $privateIds = [];
        foreach (array_keys($this->selectedEngines) as $namespacedId) {
            [$ns, $rawId] = array_pad(explode(':', $namespacedId, 2), 2, null);
            if ($ns === 'private' && $rawId) $privateIds[] = $rawId;
        }

        $byId = Engine::whereIn('_id', $privateIds)->get()->keyBy(fn ($e) => 'private:' . (string) $e->_id);
        $accessories = $this->accessoryModels($byId);

        return collect($this->selectedEngines)
            ->map(function ($qty, $id) use ($byId, $accessories) {
                $e = $byId[$id] ?? null;
                if (! $e) return null;
                $price    = (float) $e->price;
                $quantity = (int) $qty;
                $discount = (float) ($this->engineDiscounts[$id] ?? 0);

                $added = [];
                foreach ($this->accessoryLinesOf($id, $accessories) as [$key, $a, $aQty]) {
                    $aDisc = (float) ($this->accessoryDiscounts[$key] ?? 0);
                    $added[] = (object) [
                        'key'      => $key,
                        'id'       => (string) $a->_id,
                        'type'     => $a->type,
                        'icon'     => $a->icon(),
                        'kind'     => $a->typeLabel(),
                        'label'    => $a->label,
                        'price'    => (float) $a->price,
                        'quantity' => $aQty,
                        'discount' => $aDisc,
                        'line'     => (float) $a->price * $aQty * (1 - $aDisc / 100),
                    ];
                }
                $addedIds = array_column($added, 'id');

                // Linked to the engine, not on the quote yet: offered, not added.
                $suggestions = collect($e->accessoryIds())
                    ->map(fn ($aid) => $accessories[$aid] ?? null)
                    ->filter()
                    ->reject(fn ($a) => in_array((string) $a->_id, $addedIds, true))
                    ->sortBy(fn ($a) => $a->type === EngineAccessory::TYPE_KIT ? 0 : 1)
                    ->map(fn ($a) => (object) [
                        'id'    => (string) $a->_id,
                        'type'  => $a->type,
                        'icon'  => $a->icon(),
                        'kind'  => $a->typeLabel(),
                        'label' => $a->label,
                        'price' => (float) $a->price,
                    ])
                    ->values();

                return (object) [
                    'accessories' => $added,
                    'suggestions' => $suggestions,
                    'id'       => $id,
                    'label'    => trim(($e->brand ?? '') . ' ' . ($e->code ?? '')),
                    'hp'       => $e->horsepower,
                    'description' => $e->description,
                    'price'    => $price,
                    'quantity' => $quantity,
                    'discount' => $discount,
                    'line'     => $price * $quantity * (1 - $discount / 100),
                ];
            })
            ->filter()
            ->values();
    }

    public function addCustomItem(): void
    {
        $this->custom_items[] = [
            'category'     => 'custom_items',
            'label'        => '',
            'amount'       => 0,
            'cost'         => null,
            'discount_pct' => 0,
        ];
    }

    public function removeCustomItem(int $index): void
    {
        unset($this->custom_items[$index]);
        $this->custom_items = array_values($this->custom_items);
    }

    /**
     * Effective quote-wide VAT rate. A blank field (empty string or null)
     * means 0%, not the 20% default — only a real number is applied.
     */
    private function vatRateValue(): float
    {
        if ($this->vat_rate === '' || $this->vat_rate === null) {
            return 0.0;
        }

        return (float) $this->vat_rate;
    }

    #[Computed]
    public function totals()
    {
        $company = auth()->user()->company;
        if (! $company) return null;

        $variant = $this->variant;
        // Engine and spare-parts quotes have no boat variant; only a boat
        // quote needs one before the summary can compute.
        if ($this->type === 'boat' && ! $variant) return null;

        // Brand portal: the account managing this boat's brand, if any — its
        // options' lines are tagged with it so the brand sees its share.
        $modelBrandAccountId = $this->modelBrandAccountId();

        // Build options payload
        $optionsPayload = [];
        $allOptions = CompanyOption::whereIn('_id', array_keys($this->selectedOptions))->get()->keyBy(fn ($o) => (string) $o->_id);
        foreach ($this->selectedOptions as $optionId => $qty) {
            $opt = $allOptions[$optionId] ?? null;
            if (! $opt) continue;
            $optionsPayload[] = [
                'brand_account_id' => $opt->brand_option_id ? $modelBrandAccountId : null,
                'option_id'    => (string) $opt->_id,
                'category'     => $opt->category,
                'label'        => $opt->label,
                'description'  => $opt->description ?: null,
                'unit_price'   => (float) $opt->price,
                'unit_cost'    => (float) $opt->cost,
                'currency'     => $opt->currency ?? 'EUR',
                // Per-option VAT (from import or manual edit). null means
                // "use the quote default" — the calculator handles that
                // fallback so we don't have to coalesce here.
                'vat_rate'     => $opt->vat_rate ?? null,
                'quantity'     => (int) $qty,
                'discount_pct' => (float) ($this->optionDiscounts[$optionId] ?? 0),
            ];
        }

        // Engines — appended onto the options payload so the calculator,
        // totals, and PDF treat them uniformly. Each id is namespaced
        // ("global:xxx" or "private:xxx") so we know which table to look
        // it up in. Resolved engines are tagged source=engine and
        // category=Engine for PDF grouping.
        $globalIds  = [];
        $privateIds = [];
        foreach (array_keys($this->selectedEngines) as $namespacedId) {
            [$ns, $rawId] = array_pad(explode(':', $namespacedId, 2), 2, null);
            if ($ns === 'global'  && $rawId) $globalIds[]  = $rawId;
            if ($ns === 'private' && $rawId) $privateIds[] = $rawId;
        }
        // Keyed by the namespaced id in a PLAIN ARRAY on purpose. Do not use
        // Collection::concat() (appends values, re-indexes numerically) or
        // Eloquent\Collection::merge() (overridden: re-keys by primary key and
        // returns array_values) — both discard the "private:<id>" keys, every
        // lookup below then misses, and selected engines get silently skipped
        // so their price never reaches the totals.
        $allEngines = [];
        foreach (\App\Models\GlobalEngine::whereIn('_id', $globalIds)->get() as $e) {
            $allEngines['global:' . (string) $e->_id] = $e;
        }
        foreach (Engine::whereIn('_id', $privateIds)->get() as $e) {
            $allEngines['private:' . (string) $e->_id] = $e;
        }

        $accessoryModels = $this->accessoryModels();

        foreach ($this->selectedEngines as $engineId => $qty) {
            $eng = $allEngines[$engineId] ?? null;
            if (! $eng) continue;
            $optionsPayload[] = [
                'brand_account_id' => $eng->brand_account_id ?? null,
                'option_id'    => $engineId, // namespaced id preserved in the snapshot
                'category'     => 'Engine',
                'label'        => trim(($eng->brand ?? '') . ' ' . ($eng->code ?? '')),
                'unit_price'   => (float) $eng->price,
                'unit_cost'    => (float) ($eng->cost ?? 0),
                'currency'     => $eng->currency ?? 'EUR',
                'quantity'     => (int) $qty,
                'discount_pct' => (float) ($this->engineDiscounts[$engineId] ?? 0),
                'source'       => 'engine',
                // e.g. which propeller is included — engine list prices don't
                // cover one, so the dealer spells it out per engine.
                'description'  => $eng->description ?: null,
            ];

            // Its kit and propeller, straight after it: same category, so the
            // PDF prints them in the engine block beneath this engine.
            foreach ($this->accessoryLinesOf($engineId, $accessoryModels) as [$key, $acc, $aQty]) {
                $optionsPayload[] = [
                    'brand_account_id' => $acc->brand_account_id ?? null,
                    'option_id'    => 'acc:' . (string) $acc->_id,
                    'parent_id'    => $engineId,
                    'category'     => 'Engine',
                    'label'        => $acc->label,
                    'unit_price'   => (float) $acc->price,
                    'unit_cost'    => $acc->cost !== null ? (float) $acc->cost : null,
                    'currency'     => 'EUR',
                    'vat_rate'     => $acc->vat_rate,
                    'quantity'     => $aQty,
                    'discount_pct' => (float) ($this->accessoryDiscounts[$key] ?? 0),
                    'source'       => 'accessory',
                ];
            }
        }

        // Accessories, after the engines: their own block on the PDF.
        foreach ($this->selectedExtraRows as $row) {
            $a = $row->model;
            $optionsPayload[] = [
                'option_id'    => 'extra:' . $row->id,
                'category'     => 'Accessory',
                'label'        => $a->label,
                'brand'        => $a->brand ?: null,
                'unit_price'   => (float) $a->price,
                // No purchase price typed → estimated from the options preset.
                'unit_cost'    => $a->cost !== null ? (float) $a->cost : null,
                'currency'     => $row->currency,
                'vat_rate'     => $a->vat_rate,
                'quantity'     => $row->quantity,
                'discount_pct' => $row->discount,
                'source'       => 'extra',
            ];
        }

        // Spare parts (spare-parts quote) — their own category on the PDF.
        foreach ($this->selectedSparePartRows as $row) {
            $p = $row->model;
            $optionsPayload[] = [
                'option_id'    => 'spare:' . $row->id,
                'category'     => 'Spare part',
                'label'        => $p->label,
                'reference'    => $p->reference ?: null,
                'unit_price'   => (float) $p->price,
                'unit_cost'    => $p->cost !== null ? (float) $p->cost : null,
                'currency'     => $row->currency,
                'vat_rate'     => $p->vat_rate,
                'quantity'     => $row->quantity,
                'discount_pct' => $row->discount,
                'source'       => 'spare',
            ];
        }

        // FX: if the variant or any option uses a non-EUR currency and the
        // user hasn't entered an exchange rate manually, fetch the live
        // USD→EUR rate from FxRateService. Falls back to 1.0 if FX is
        // unreachable (calculator will then treat amounts as EUR). One
        // rate per quote — matches the snapshot semantics in spec §15.
        $variantCcy = $variant ? ($variant->currency ?? 'EUR') : 'EUR';
        $needsFx = $variantCcy !== 'EUR'
            || collect($optionsPayload)->contains(fn ($p) => ($p['currency'] ?? 'EUR') !== 'EUR');
        $rate = $this->exchange_rate;
        if ($needsFx && ! $rate) {
            $rate = app(\App\Services\FxRateService::class)->rate('USD', 'EUR') ?? 1.0;
        }

        return app(QuoteCalculator::class)->compute([
            'base_price'           => $variant ? (float) $variant->base_price : 0.0,
            'base_cost'            => $variant ? (float) $variant->cost : 0.0,
            'variant_currency'     => $variantCcy,
            'exchange_rate'        => $rate,
            'options'              => $optionsPayload,
            'custom_items'         => $this->custom_items,
            'category_discounts'   => $this->category_discounts,
            'boat_discount_pct'    => $this->boat_discount_pct,
            'options_discount_pct' => $this->options_discount_pct,
            'global_discount_pct'  => $this->global_discount_pct,
            'boat_discount_mode'      => $this->boat_discount_mode,
            'options_discount_mode'   => $this->options_discount_mode,
            'global_discount_mode'    => $this->global_discount_mode,
            'engines_discount_mode'   => $this->engines_discount_mode,
            'boat_discount_amount'    => (float) ($this->boat_discount_amount ?: 0),
            'options_discount_amount' => (float) ($this->options_discount_amount ?: 0),
            'global_discount_amount'  => (float) ($this->global_discount_amount ?: 0),
            'engines_discount_pct'    => $this->engines_discount_pct,
            'engines_discount_amount' => (float) ($this->engines_discount_amount ?: 0),
            'trade_in_value'       => $this->hasTradeIn ? (float) $this->trade_in_value : 0,
            'vat_rate'             => $this->vatRateValue(),
            'per_option_vat'       => $this->per_option_vat,
        ], $company);
    }

    public function save()
    {
        // What's required depends on the quote type. Client is required only in
        // 'existing' mode, whatever the type.
        $rules = [];
        $messages = [];
        if ($this->type === 'boat') {
            $rules['variant_id'] = 'required';
            $messages['variant_id.required'] = 'Please select a boat model and variant.';
        } elseif ($this->type === 'spare_parts') {
            $rules['model_id'] = 'required';
            $messages['model_id.required'] = 'Please select a boat model.';
        }

        if ($this->client_mode === 'existing') {
            $rules['client_id'] = 'required';
            $messages['client_id.required'] = 'Please select a client or switch to Guest.';
        }

        if ($this->validity_mode === 'default') {
            $this->valid_until = $this->thirtyDaysFromToday();
        }
        $rules['valid_until'] = 'required|date|after_or_equal:today';
        $messages['valid_until.after_or_equal'] = __('The validity date cannot be in the past.');
        $messages['valid_until.required']       = __('Pick the date the quote is valid until.');

        $this->validate($rules, $messages);

        if ($this->type === 'engine' && empty($this->selectedEngines)) {
            $this->addError('type', __('Add at least one engine before saving.'));
            return;
        }
        if ($this->type === 'spare_parts' && empty($this->selectedSpareParts)) {
            $this->addError('type', __('Add at least one spare part before saving.'));
            return;
        }

        $companyId = auth()->user()->company_id;

        $client  = $this->client_mode === 'existing'
            ? Client::findOrFail($this->client_id)
            : null;
        // Boat quote: variant drives the model. Spare-parts quote: model only.
        // Engine quote: neither.
        $variant = $this->type === 'boat' ? CompanyBoatVariant::findOrFail($this->variant_id) : null;
        $model   = $variant ? CompanyBoatModel::findOrFail($variant->company_model_id)
                 : ($this->model_id ? CompanyBoatModel::find($this->model_id) : null);
        $brand   = $model ? CompanyBrand::find($model->company_brand_id) : null;

        // Re-compute totals server-side (never trust client)
        $totals = $this->totals;

        // Build options snapshot from totals rows (preserves pricing). Each
        // row already carries its own option_id + source from the calculator.
        // Do NOT re-derive the id by position: engine rows are appended after
        // the option rows, so index-matching against selectedOptions assigned
        // them a null id and dropped source=engine — a saved quote then lost
        // its engines when reopened for editing.
        $optionsSnapshot = [];
        foreach ($totals['options_rows'] as $row) {
            $optionsSnapshot[] = array_merge($row, [
                'quantity'     => $row['quantity'],
                'discount_pct' => $row['item_discount_pct'],
            ]);
        }

        $payload = [
            'client_id'       => $client ? (string) $client->_id : null,
            'client_snapshot' => $client ? [
                'first_name'   => $client->first_name,
                'last_name'    => $client->last_name,
                'company_name' => $client->company_name,
                'email'        => $client->email,
                'phone'        => $client->phone,
                'address_line' => $client->address_line,
                'postal_code'  => $client->postal_code,
                'city'         => $client->city,
                'country'      => $client->country,
            ] : [
                // Guest quote — populated later via the Send modal
                'first_name'   => null,
                'last_name'    => null,
                'company_name' => null,
                'email'        => null,
                'phone'        => null,
                'address_line' => null,
                'postal_code'  => null,
                'city'         => null,
                'country'      => null,
                'is_guest'     => true,
            ],
            'type'             => $this->type,
            'model_id'         => $model ? (string) $model->_id : null,
            'model_snapshot'   => $model ? [
                'code'   => $model->code,
                'name'   => $model->name,
                'brand'  => $brand?->name,
                'source' => $model->source ?? 'global', // global (copied) | private | brand
                // Brand portal: the account managing this boat's brand.
                'brand_account_id' => $brand?->brand_account_id ? (string) $brand->brand_account_id : null,
                'managed_brand_id' => $brand?->managed_brand_id ? (string) $brand->managed_brand_id : null,
            ] : null,
            ...$this->brandShares($totals, $brand?->brand_account_id ? (string) $brand->brand_account_id : null),
            'variant_id'       => $variant ? (string) $variant->_id : null,
            'variant_snapshot' => $variant ? ['name' => $variant->name, 'base_price' => (float) $variant->base_price, 'cost' => (float) $variant->cost, 'currency' => $variant->currency ?? 'EUR'] : null,
            'included_equipment' => $variant ? ($variant->included_equipment ?? []) : [],
            'options'              => $optionsSnapshot,
            'custom_items'         => $totals['custom_items_rows'],
            'category_discounts'   => $this->category_discounts,
            'boat_discount_pct'    => (float) $this->boat_discount_pct,
            'options_discount_pct' => (float) $this->options_discount_pct,
            'global_discount_pct'  => (float) $this->global_discount_pct,
            // How each level was entered, so reopening the quote shows the
            // dealer the euro figure they typed rather than a derived %.
            'boat_discount_mode'      => $this->boat_discount_mode,
            'options_discount_mode'   => $this->options_discount_mode,
            'global_discount_mode'    => $this->global_discount_mode,
            'engines_discount_mode'   => $this->engines_discount_mode,
            'boat_discount_amount'    => (float) ($this->boat_discount_amount ?: 0),
            'options_discount_amount' => (float) ($this->options_discount_amount ?: 0),
            'global_discount_amount'  => (float) ($this->global_discount_amount ?: 0),
            'engines_discount_pct'    => (float) ($this->engines_discount_pct ?: 0),
            'engines_discount_amount' => (float) ($this->engines_discount_amount ?: 0),
            'trade_in'            => $this->hasTradeIn && $this->trade_in_value > 0
                ? ['value' => (float) $this->trade_in_value, 'description' => trim($this->trade_in_label) ?: null]
                : null,
            'currency'            => 'EUR',
            // Snapshot whatever rate the totals were computed with (manual
            // entry if the user typed one, otherwise the live rate auto-
            // fetched in totals()). null when the quote was 100% EUR.
            'exchange_rate'       => $totals['fx_rate_used'] ?? $this->exchange_rate,
            'exchange_rate_date'  => ($totals['fx_rate_used'] ?? $this->exchange_rate) ? now() : null,
            'vat_rate'            => $this->vatRateValue(),
            'per_option_vat'      => (bool) $this->per_option_vat,
            'display_mode'        => $this->display_mode,
            'totals'              => $totals,
            'internal_notes'      => $this->internal_notes ?: null,
            'expires_at'          => \Carbon\Carbon::parse($this->valid_until)->endOfDay(),
            'terms'               => [
                'payment'  => trim($this->terms_payment)  ?: null,
                'delivery' => trim($this->terms_delivery) ?: null,
                'warranty' => trim($this->terms_warranty) ?: null,
                'notes'    => trim($this->terms_notes)    ?: null,
            ],
        ];

        if ($this->isEdit) {
            $quote = Quote::findOrFail($this->quoteId);
            $quote->update($payload);
        } else {
            $payload['company_id'] = $companyId;
            $payload['number']     = QuoteCounter::nextReference($companyId, 'quote', (int) date('Y'));
            $payload['status']     = Quote::STATUS_DRAFT;
            $payload['tracking']   = null;
            // Attribution — record which sub-account drafted this quote.
            // Name snapshot persists even if the user is later deactivated.
            $payload['created_by_user_id'] = (string) auth()->id();
            $payload['created_by_name']    = auth()->user()->name;
            $payload['created_by_email']   = auth()->user()->email;
            $quote = Quote::create($payload);
        }

        session()->flash('status', $this->isEdit ? 'Quote updated.' : 'Quote created as draft.');

        // Hard navigate via a browser event — Livewire's own redirect helpers
        // have intermittently swallowed the response and left a blank page.
        // window.location assignment in the listener is unambiguous.
        $this->dispatch('navigate-to', url: route('quotes.show', [
            'id'      => (string) $quote->_id,
            'preview' => 1,
        ]));
    }

    /** The brand account managing the selected boat's brand, if any. */
    private function modelBrandAccountId(): ?string
    {
        if (! $this->model_id) return null;
        $model = CompanyBoatModel::find($this->model_id);
        $brand = $model ? CompanyBrand::find($model->company_brand_id) : null;

        return $brand?->brand_account_id ? (string) $brand->brand_account_id : null;
    }

    /**
     * Which brand accounts' products are on the quote and what each came to
     * (HT, after line discounts): the boat for its brand, plus every line
     * tagged with an account. Their dashboards read these two fields.
     */
    private function brandShares(array $totals, ?string $boatAccountId): array
    {
        $shares = [];
        if ($boatAccountId) {
            $shares[$boatAccountId] = (float) ($totals['base_ht'] ?? 0);
        }
        foreach ($totals['options_rows'] ?? [] as $row) {
            $acc = $row['brand_account_id'] ?? null;
            if ($acc) {
                $shares[$acc] = ($shares[$acc] ?? 0) + (float) ($row['line_after_cat'] ?? 0);
            }
        }

        return [
            'brand_account_ids' => array_keys($shares),
            'brand_shares'      => array_map(fn ($id, $v) => ['brand_account_id' => $id, 'value_ht' => round($v, 2)], array_keys($shares), $shares),
        ];
    }

    public function updatedValidityMode(string $mode): void
    {
        if ($mode === 'default') {
            $this->valid_until = $this->thirtyDaysFromToday();
        }
    }

    private function thirtyDaysFromToday(): string
    {
        return now()->addDays(30)->format('Y-m-d');
    }

    public function render()
    {
        return view('livewire.quote-builder');
    }
}
