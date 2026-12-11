<?php

namespace App\Http\Controllers\Brand;

use App\Http\Controllers\Controller;
use App\Models\BrandAccess;
use App\Models\BrandModel;
use App\Models\BrandOption;
use App\Models\BrandSparePart;
use App\Models\BrandVariant;
use App\Models\ManagedBrand;
use App\Services\Brand\BrandPricing;
use App\Services\Brand\BrandSync;
use App\Services\Brand\BrandTransfer;
use App\Services\BrandSparePartImporter;
use App\Services\Xlsx;
use Illuminate\Http\Request;

/**
 * A boat brand's catalogue: models, their versions and options, public
 * prices and per-level purchase prices. Every save is pushed to the
 * connected dealers by BrandSync. All queries are pinned to the signed-in
 * manager's account by BrandScope.
 */
class CatalogueController extends Controller
{
    public function index(Request $request)
    {
        $account = $this->account();
        if ($account->isEngine()) {
            return redirect()->route('brand.engines.index');
        }

        $brands = ManagedBrand::orderBy('position')->orderBy('name')->get();
        // No brand in the URL = all brands, as on the dealer catalogue.
        $brand  = $brands->first(fn ($b) => (string) $b->_id === (string) $request->query('brand'));
        $names  = $brands->mapWithKeys(fn ($b) => [(string) $b->_id => $b->name]);
        $q      = trim((string) $request->query('q', ''));

        $models = BrandModel::whereIn('managed_brand_id', $brand ? [(string) $brand->_id] : $names->keys()->all())->get()
            ->when($q !== '', fn ($c) => $c->filter(fn ($m) => str_contains(
                mb_strtolower($m->name . ' ' . ($names[(string) $m->managed_brand_id] ?? '')), mb_strtolower($q)
            )))
            ->sortBy([
                fn ($a, $b) => (int) $a->is_archived <=> (int) $b->is_archived,
                fn ($a, $b) => strnatcasecmp($names[(string) $a->managed_brand_id] ?? '', $names[(string) $b->managed_brand_id] ?? ''),
                fn ($a, $b) => strnatcasecmp((string) $a->name, (string) $b->name),
            ])->values();
        $ids = $models->map(fn ($m) => (string) $m->_id)->all();
        $variants = BrandVariant::whereIn('brand_model_id', $ids)->where('is_archived', '!=', true)->get()->groupBy('brand_model_id');

        return view('brand.catalogue.index', compact('account', 'brands', 'brand', 'names', 'models', 'variants', 'q'));
    }

    public function create(Request $request)
    {
        $account = $this->account();
        $brands  = ManagedBrand::orderBy('position')->orderBy('name')->get();
        $brand   = $brands->first(fn ($b) => (string) $b->_id === (string) $request->query('brand')) ?? $brands->first();
        abort_unless($brand, 404);

        return view('brand.catalogue.edit', [
            'account' => $account, 'brands' => $brands, 'brand' => $brand, 'model' => null,
            'versions' => [], 'options' => [], 'spareParts' => [], 'levels' => $this->levelInfo($account, $brand),
        ]);
    }

    public function store(Request $request)
    {
        $account = $this->account();
        $data = $this->validated($request);
        $brand = ManagedBrand::findOrFail($request->input('managed_brand_id'));

        $model = BrandModel::create($this->modelFields($data) + [
            'managed_brand_id' => (string) $brand->_id, 'is_archived' => false,
        ]);
        $this->saveRows($model, $data);
        $changes = $this->publish();

        return redirect()->route('brand.catalogue.edit', $model->_id)
            ->with('status', $this->savedMessage($changes));
    }

    public function edit(string $id)
    {
        $account = $this->account();
        $model   = BrandModel::findOrFail($id);
        $brand   = ManagedBrand::findOrFail($model->managed_brand_id);

        $versions = BrandVariant::where('brand_model_id', $id)->where('is_archived', '!=', true)
            ->orderBy('position')->get()->map(fn ($v) => [
                'id' => (string) $v->_id, 'name' => $v->name, 'price' => $v->price, 'currency' => $v->currency ?: 'EUR',
                'levels' => array_map(fn ($p) => $p === null ? '' : $p, $this->levelsOf($v)),
                'equipment' => collect($v->included_equipment ?? [])->map(fn ($e) => is_array($e) ? ($e['label'] ?? '') : (string) $e)->filter()->values()->all(),
            ])->values()->all();
        $options = BrandOption::where('brand_model_id', $id)->where('is_archived', '!=', true)
            ->orderBy('position')->get()->map(fn ($o) => [
                'id' => (string) $o->_id, 'reference' => $o->reference, 'category' => $o->category, 'label' => $o->label, 'description' => $o->description,
                'price' => $o->price, 'vat_rate' => $o->vat_rate ?? 20, 'currency' => $o->currency ?: 'EUR',
                'levels' => array_map(fn ($p) => $p === null ? '' : $p, $this->levelsOf($o)),
            ])->values()->all();
        $spareParts = BrandSparePart::where('brand_model_id', $id)->where('is_archived', '!=', true)
            ->orderBy('position')->get()->map(fn ($s) => [
                'id' => (string) $s->_id, 'reference' => $s->reference, 'category' => $s->category, 'label' => $s->label,
                'price' => $s->price, 'vat_rate' => $s->vat_rate ?? 20, 'currency' => $s->currency ?: 'EUR',
                'levels' => array_map(fn ($p) => $p === null ? '' : $p, $this->levelsOf($s)),
            ])->values()->all();

        return view('brand.catalogue.edit', [
            'account' => $account, 'brands' => ManagedBrand::orderBy('position')->orderBy('name')->get(), 'brand' => $brand,
            'model' => $model, 'versions' => $versions, 'options' => $options, 'spareParts' => $spareParts,
            'levels' => $this->levelInfo($account, $brand),
        ]);
    }

    public function update(string $id, Request $request)
    {
        $model = BrandModel::findOrFail($id);
        $data  = $this->validated($request);

        $model->update($this->modelFields($data));
        $this->saveRows($model, $data);
        $changes = $this->publish();

        return redirect()->route('brand.catalogue.edit', $model->_id)->with('status', $this->savedMessage($changes));
    }

    /** Archive hides a model from every dealer; unarchive brings it back. */
    public function toggleArchive(string $id)
    {
        $model = BrandModel::findOrFail($id);
        $model->update(['is_archived' => ! $model->is_archived]);
        $this->publish();

        return redirect()->route('brand.catalogue.index', ['brand' => $model->managed_brand_id])
            ->with('status', $model->is_archived ? __('Model archived — hidden from your dealers.') : __('Model restored.'));
    }

    /* ----------------------------------- spare parts: import / export */

    /** A blank workbook with the headers and a couple of example rows. */
    public function sparePartsTemplate(string $id)
    {
        $account = $this->account();
        BrandModel::findOrFail($id); // scope to the manager's own model
        $count = $account->catalogueLevelCount();
        $ex = fn ($first) => array_merge([$first], array_fill(0, $count - 1, ''));

        return $this->downloadSpareParts($account, [
            array_merge(['REF-001', 'Hélice inox 3 pales', 'Propulsion', 290, 20, 'EUR'], $ex(230)),
            array_merge(['REF-002', 'Filtre à carburant', 'Moteur', 24, 20, 'EUR'], $ex('')),
        ], 'nautiqs-pieces-detachees-modele.xlsx');
    }

    /** The model's spare parts as an editable, re-importable workbook. */
    public function sparePartsExport(string $id)
    {
        $account = $this->account();
        BrandModel::findOrFail($id);
        $count = $account->catalogueLevelCount();

        $rows = BrandSparePart::where('brand_model_id', $id)->where('is_archived', '!=', true)
            ->orderBy('position')->get()->map(fn ($s) => array_merge([
                (string) ($s->reference ?? ''), (string) $s->label, (string) ($s->category ?? ''),
                round((float) $s->price, 2), $s->vat_rate !== null ? (float) $s->vat_rate : 20, $s->currency ?: 'EUR',
            ], array_map(fn ($n) => ($p = $s->exactLevelPrice($n)) === null ? '' : $p, range(1, $count))))->all();

        return $this->downloadSpareParts($account, $rows, 'nautiqs-pieces-detachees-' . now()->format('Y-m-d') . '.xlsx');
    }

    private function downloadSpareParts($account, array $rows, string $filename)
    {
        $count   = $account->catalogueLevelCount();
        $headers = array_merge(['REFERENCE', 'DESIGNATION', 'CATEGORIE', 'PRIX PUBLIC HT', 'TVA', 'DEVISE'], BrandTransfer::levelHeaders($count));
        $widths  = array_merge([20, 40, 20, 16, 8, 10], array_fill(0, $count, 14));

        $path = Xlsx::write(['Pieces' => ['headers' => $headers, 'rows' => $rows, 'widths' => $widths]], 'nautiqs-brand-spare-');

        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    public function importSpareParts(string $id, Request $request, BrandSparePartImporter $importer)
    {
        $account = $this->account();
        $model   = BrandModel::findOrFail($id);
        $request->validate(['file' => 'required|file|max:10240']);

        $result = $importer->import($request->file('file'), $account, $model, 20);
        if ($result['created'] || $result['updated']) {
            app(BrandSync::class)->syncAccount($account); // publish the new/changed parts to dealers
        }

        return redirect()->route('brand.catalogue.edit', [$model->_id, 'tab' => 'spare-parts'])
            ->with('status', __('Import done: :created created, :updated updated, :errors errors.', [
                'created' => $result['created'], 'updated' => $result['updated'], 'errors' => count($result['errors']),
            ]))
            ->with('import_result', $result);
    }

    /* ------------------------------------------------------------ helpers */

    private function validated(Request $request): array
    {
        return $request->validate([
            'name'        => 'required|string|max:160',
            'is_active'   => 'nullable|boolean',

            'versions'              => 'nullable|array',
            'versions.*.id'         => 'nullable|string',
            'versions.*.name'       => 'required|string|max:200',
            'versions.*.price'      => 'required|numeric|min:0',
            'versions.*.currency'   => 'nullable|in:EUR,USD',
            'versions.*.levels'     => 'nullable|array',
            'versions.*.levels.*'   => 'nullable|numeric|min:0',
            // One item per entry (chips); a newline-separated string still works.
            'versions.*.equipment'  => 'nullable',
            'versions.*.equipment.*'=> 'nullable|string|max:200',

            'options'               => 'nullable|array',
            'options.*.id'          => 'nullable|string',
            'options.*.reference'   => 'nullable|string|max:120',
            'options.*.category'    => 'nullable|string|max:100',
            'options.*.label'       => 'required|string|max:300',
            'options.*.description' => 'nullable|string|max:5000',
            'options.*.price'       => 'required|numeric',
            'options.*.vat_rate'    => 'nullable|numeric|min:0|max:100',
            'options.*.currency'    => 'nullable|in:EUR,USD',
            'options.*.levels'      => 'nullable|array',
            'options.*.levels.*'    => 'nullable|numeric|min:0',

            'spare_parts'               => 'nullable|array',
            'spare_parts.*.id'          => 'nullable|string',
            'spare_parts.*.reference'   => 'nullable|string|max:120',
            'spare_parts.*.category'    => 'nullable|string|max:120',
            'spare_parts.*.label'       => 'required|string|max:300',
            'spare_parts.*.price'       => 'required|numeric',
            'spare_parts.*.vat_rate'    => 'nullable|numeric|min:0|max:100',
            'spare_parts.*.currency'    => 'nullable|in:EUR,USD',
            'spare_parts.*.levels'      => 'nullable|array',
            'spare_parts.*.levels.*'    => 'nullable|numeric|min:0',
        ]);
    }

    private function modelFields(array $d): array
    {
        // Same fields as the dealer boat form. Code, year, dimensions and the
        // description come from Excel imports only, so saving leaves them as they are.
        return ['name' => trim($d['name']), 'is_archived' => ! ($d['is_active'] ?? true)];
    }

    /** Upsert the posted versions and options; rows no longer posted are archived. */
    private function saveRows(BrandModel $model, array $data): void
    {
        $modelId = (string) $model->_id;
        $base = ['brand_model_id' => $modelId, 'managed_brand_id' => (string) $model->managed_brand_id];

        $levels = $this->account()->catalogueLevelCount();
        $defaultCurrency = $this->account()->currencyCode();
        $keep = [];
        foreach (array_values($data['versions'] ?? []) as $i => $row) {
            $equipment = $row['equipment'] ?? [];
            $equipment = is_array($equipment) ? $equipment : preg_split('/\r\n|\r|\n/', (string) $equipment);
            $fields = [
                'name' => trim($row['name']), 'price' => round((float) $row['price'], 2),
                'currency' => ($row['currency'] ?? null) ?: $defaultCurrency,
                'level_prices' => BrandVariant::cleanLevelPrices($row['levels'] ?? [], $levels),
                'included_equipment' => collect($equipment)
                    ->map(fn ($l) => trim((string) $l))->filter()->unique()->values()->map(fn ($l) => ['label' => $l, 'type' => 'standard'])->all(),
                'position' => $i, 'is_archived' => false,
            ];
            $existing = ! empty($row['id']) ? BrandVariant::where('brand_model_id', $modelId)->where('_id', $row['id'])->first() : null;
            if ($existing) {
                $existing->update($fields);
            } else {
                $existing = BrandVariant::create($fields + $base);
            }
            $keep[] = (string) $existing->_id;
        }
        foreach (BrandVariant::where('brand_model_id', $modelId)->get() as $v) {
            if (! in_array((string) $v->_id, $keep, true) && ! $v->is_archived) $v->update(['is_archived' => true]);
        }

        $keep = [];
        foreach (array_values($data['options'] ?? []) as $i => $row) {
            $fields = [
                'reference' => trim((string) ($row['reference'] ?? '')) ?: null,
                'category' => trim((string) ($row['category'] ?? '')) ?: 'Options', 'label' => trim($row['label']),
                'description' => $row['description'] ?? null, 'price' => round((float) $row['price'], 2),
                'vat_rate' => isset($row['vat_rate']) && $row['vat_rate'] !== '' ? (float) $row['vat_rate'] : 20,
                'currency' => ($row['currency'] ?? null) ?: $defaultCurrency, 'level_prices' => BrandOption::cleanLevelPrices($row['levels'] ?? [], $levels),
                'position' => $i, 'is_archived' => false,
            ];
            $existing = ! empty($row['id']) ? BrandOption::where('brand_model_id', $modelId)->where('_id', $row['id'])->first() : null;
            if ($existing) {
                $existing->update($fields);
            } else {
                $existing = BrandOption::create($fields + $base);
            }
            $keep[] = (string) $existing->_id;
        }
        foreach (BrandOption::where('brand_model_id', $modelId)->get() as $o) {
            if (! in_array((string) $o->_id, $keep, true) && ! $o->is_archived) $o->update(['is_archived' => true]);
        }

        $keep = [];
        foreach (array_values($data['spare_parts'] ?? []) as $i => $row) {
            $fields = [
                'reference' => trim((string) ($row['reference'] ?? '')) ?: null,
                'category'  => trim((string) ($row['category'] ?? '')) ?: null,
                'label'     => trim($row['label']), 'price' => round((float) $row['price'], 2),
                'vat_rate'  => isset($row['vat_rate']) && $row['vat_rate'] !== '' ? (float) $row['vat_rate'] : 20,
                'currency'  => ($row['currency'] ?? null) ?: $defaultCurrency,
                'level_prices' => BrandSparePart::cleanLevelPrices($row['levels'] ?? [], $levels),
                'position'  => $i, 'is_archived' => false,
            ];
            $existing = ! empty($row['id']) ? BrandSparePart::where('brand_model_id', $modelId)->where('_id', $row['id'])->first() : null;
            if ($existing) {
                $existing->update($fields);
            } else {
                $existing = BrandSparePart::create($fields + $base);
            }
            $keep[] = (string) $existing->_id;
        }
        foreach (BrandSparePart::where('brand_model_id', $modelId)->get() as $s) {
            if (! in_array((string) $s->_id, $keep, true) && ! $s->is_archived) $s->update(['is_archived' => true]);
        }
    }

    private function levelsOf($item): array
    {
        $out = [];
        for ($l = 1; $l <= $this->account()->catalogueLevelCount(); $l++) $out[] = $item->exactLevelPrice($l);
        return $out;
    }

    /** Level names and the % each applies here, for the editor's placeholders. */
    private function levelInfo($account, ManagedBrand $brand): array
    {
        $pricing = new BrandPricing($account);
        $out = [];
        foreach ($account->catalogueLevels() as $n => $lvl) {
            $optionsPct = $pricing->percent('options', $n, $brand);
            // Spare parts share the "options" discount category — no separate
            // level screen column — so their placeholder uses the same %.
            $out[] = ['n' => $n, 'name' => $lvl['name'],
                'versions' => $pricing->percent('versions', $n, $brand), 'options' => $optionsPct, 'spare_parts' => $optionsPct];
        }
        return $out;
    }

    private function publish(): int
    {
        return array_sum(app(BrandSync::class)->syncAccount($this->account()));
    }

    private function savedMessage(int $changes): string
    {
        $dealers = BrandAccess::where('brand_account_id', (string) $this->account()->_id)
            ->where('status', BrandAccess::STATUS_ACTIVE)->count();

        return $dealers
            ? __('Saved and published to :n connected dealers.', ['n' => $dealers])
            : __('Saved. Invite dealers to share it with them.');
    }

    private function account()
    {
        return auth()->user()->brandAccount;
    }
}
