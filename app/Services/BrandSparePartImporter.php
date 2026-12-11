<?php

namespace App\Services;

use App\Models\BrandAccount;
use App\Models\BrandModel;
use App\Models\BrandSparePart;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Bulk import of a brand model's spare parts from XLSX or CSV — the brand-side
 * twin of SparePartImporter. Columns:
 *
 *   REFERENCE | DESIGNATION | CATEGORIE | PRIX PUBLIC HT | TVA | DEVISE
 *   | NIVEAU 1 HT | NIVEAU 2 HT | …   (one per level of the account)
 *
 * A row is matched to an existing part by its reference (case-insensitive)
 * when it has one, otherwise by its name — so "export, edit, import back"
 * reprices in place. A NIVEAU n cell left empty means "use the level %",
 * exactly like an empty box in the editor. Nothing is ever deleted by an
 * import. Scoped to one model; the caller publishes to dealers with BrandSync.
 */
class BrandSparePartImporter
{
    public const MAX_ROWS = 5000;

    private const ALIASES = [
        'reference' => ['reference', 'ref', 'part number', 'part no', 'sku', 'code'],
        'label'     => ['designation', 'nom', 'name', 'label', 'libelle', 'piece', 'part', 'article'],
        'category'  => ['categorie', 'category', 'famille', 'rubrique'],
        'price'     => ['prix public ht', 'prix vente ht', 'prix public', 'prix vente', 'pv ht', 'pv', 'prix', 'price', 'public ht', 'prix de vente'],
        'vat_rate'  => ['tva', 'vat', 'vat rate', 'taux tva', 'tva %', 'vat %'],
        'currency'  => ['devise', 'currency', 'monnaie'],
    ];

    public function import(UploadedFile $file, BrandAccount $account, BrandModel $model, float $defaultVat = 20): array
    {
        $rows = $this->read($file);
        $out  = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => []];

        if (count($rows) < 2) {
            $out['errors'][] = ['row' => 1, 'message' => __('The file has no data rows.')];
            return $out;
        }

        $rawHeaders = array_shift($rows);
        $map = $this->mapHeaders($rawHeaders);
        if (! isset($map['label'], $map['price'])) {
            $out['errors'][] = ['row' => 1, 'message' => __('Missing column: DESIGNATION and PRIX PUBLIC HT are required.')];
            return $out;
        }
        if (count($rows) > self::MAX_ROWS) {
            $out['errors'][] = ['row' => 1, 'message' => __('Too many rows (max :max).', ['max' => self::MAX_ROWS])];
            return $out;
        }

        $count     = $account->catalogueLevelCount();
        $levelCols = $this->levelColumns($rawHeaders, $count);

        $modelId   = (string) $model->_id;
        $brandId   = (string) $model->managed_brand_id;
        $accountId = (string) $account->_id;
        $defCcy    = $account->currencyCode();

        $existing = BrandSparePart::withoutGlobalScopes()->where('brand_model_id', $modelId)->get();
        $byRef    = $existing->filter(fn ($p) => trim((string) $p->reference) !== '')->keyBy(fn ($p) => mb_strtolower(trim((string) $p->reference)));
        $byLabel  = $existing->keyBy(fn ($p) => mb_strtolower(trim((string) $p->label)));
        $nextPos  = (int) ($existing->max('position') ?? -1) + 1;

        foreach ($rows as $i => $raw) {
            $rowNumber = $i + 2;
            $cell = fn (string $f) => isset($map[$f]) ? trim((string) ($raw[$map[$f]] ?? '')) : '';

            $label = $cell('label');
            if ($label === '' && implode('', array_map('trim', array_map('strval', $raw))) === '') {
                $out['skipped']++;
                continue;
            }
            if ($label === '') {
                $out['errors'][] = ['row' => $rowNumber, 'message' => __('Name is required.')];
                continue;
            }

            $price = $this->number($cell('price'));
            if ($price === null) {
                $out['errors'][] = ['row' => $rowNumber, 'message' => __('Public price is missing or not a number.')];
                continue;
            }
            $vatRaw = $cell('vat_rate');
            $vat    = $vatRaw === '' ? $defaultVat : $this->number(rtrim($vatRaw, '% '));
            if ($vat !== null && $vat > 0 && $vat < 1) {
                $vat *= 100;
            }
            if ($vat === null || $vat < 0 || $vat > 100) {
                $out['errors'][] = ['row' => $rowNumber, 'message' => __('VAT must be between 0 and 100.')];
                continue;
            }
            $currency = strtoupper($cell('currency') ?: $defCcy);
            $currency = ['€' => 'EUR', '$' => 'USD'][$currency] ?? $currency;
            if (! in_array($currency, BrandAccount::CURRENCIES, true)) {
                $out['errors'][] = ['row' => $rowNumber, 'message' => __('Currency must be EUR or USD.')];
                continue;
            }
            $reference = $cell('reference');

            $levelsIn = [];
            for ($n = 1; $n <= $count; $n++) {
                $levelsIn[] = isset($levelCols[$n]) ? ($raw[$levelCols[$n]] ?? null) : null;
            }

            $fields = [
                'reference'    => $reference !== '' ? mb_substr($reference, 0, 120) : null,
                'label'        => $label,
                'category'     => ($c = $cell('category')) !== '' ? mb_substr($c, 0, 120) : null,
                'price'        => round($price, 2),
                'vat_rate'     => round($vat, 2),
                'currency'     => $currency,
                'level_prices' => BrandSparePart::cleanLevelPrices($levelsIn, $count),
            ];

            $refKey   = mb_strtolower(trim($reference));
            $labelKey = mb_strtolower($label);
            $match = ($reference !== '' && isset($byRef[$refKey])) ? $byRef[$refKey]
                : ($byLabel[$labelKey] ?? null);

            if ($match) {
                $match->fill($fields + ['is_archived' => false])->save();
                $out['updated']++;
            } else {
                $created = BrandSparePart::create($fields + [
                    'brand_account_id' => $accountId, 'managed_brand_id' => $brandId, 'brand_model_id' => $modelId,
                    'position' => $nextPos++, 'is_archived' => false,
                ]);
                if ($reference !== '') $byRef[$refKey] = $created;
                $byLabel[$labelKey] = $created;
                $out['created']++;
            }
        }

        return $out;
    }

    /** First sheet of an XLSX, or a CSV with its delimiter sniffed. */
    private function read(UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension());
        if (! in_array($ext, ['csv', 'txt'], true)) {
            $sheets = Xlsx::read($file->getRealPath());
            return $sheets ? reset($sheets) : [];
        }

        $text = (string) file_get_contents($file->getRealPath());
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
        $first = strtok($text, "\n") ?: '';
        $sep = substr_count($first, ';') > substr_count($first, ',') ? ';'
            : (substr_count($first, "\t") > substr_count($first, ',') ? "\t" : ',');

        $rows = [];
        foreach (preg_split('/\r\n|\n|\r/', $text) as $line) {
            if ($line !== '') {
                $rows[] = str_getcsv($line, $sep);
            }
        }
        return $rows;
    }

    /** @return array<string, int> field => column index, first match wins */
    private function mapHeaders(array $headers): array
    {
        $map = [];
        foreach ($headers as $col => $header) {
            $h = $this->norm((string) $header);
            foreach (self::ALIASES as $field => $aliases) {
                if (! isset($map[$field]) && in_array($h, array_map(fn ($a) => $this->norm($a), $aliases), true)) {
                    $map[$field] = $col;
                    break;
                }
            }
        }
        return $map;
    }

    /** @return array<int, int> level (1..count) => column index of its NIVEAU n cell */
    private function levelColumns(array $headers, int $count): array
    {
        $want = [];
        for ($n = 1; $n <= $count; $n++) {
            $want[$n] = array_map(fn ($a) => $this->norm($a), ["niveau $n ht", "niveau $n", "level $n ht", "level $n", "niv $n"]);
        }
        $cols = [];
        foreach ($headers as $col => $header) {
            $h = $this->norm((string) $header);
            for ($n = 1; $n <= $count; $n++) {
                if (! isset($cols[$n]) && in_array($h, $want[$n], true)) {
                    $cols[$n] = $col;
                    break;
                }
            }
        }
        return $cols;
    }

    private function norm(string $s): string
    {
        return trim(preg_replace('/[^a-z0-9%]+/', ' ', mb_strtolower(Str::ascii($s))));
    }

    /** "1 234,50 €", "1234.5", "1,234.50" → float; null when not a number. */
    private function number(string $v): ?float
    {
        $v = str_replace(["\u{00A0}", "\u{202F}", ' ', '€', '$'], '', $v);
        if ($v === '') {
            return null;
        }
        if (str_contains($v, ',') && str_contains($v, '.')) {
            $v = strrpos($v, ',') > strrpos($v, '.')
                ? str_replace(',', '.', str_replace('.', '', $v))
                : str_replace(',', '', $v);
        } else {
            $v = str_replace(',', '.', $v);
        }
        return is_numeric($v) ? (float) $v : null;
    }
}
