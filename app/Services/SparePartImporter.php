<?php

namespace App\Services;

use App\Models\CompanySparePart;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Bulk import of a boat model's spare parts from XLSX or CSV:
 *
 *   REFERENCE | DESIGNATION | CATEGORIE | PRIX ACHAT HT | PRIX VENTE HT | TVA | DEVISE
 *
 * A row is matched to an existing part by its reference (case-insensitive)
 * when it has one, otherwise by its name — so "export, edit, import back"
 * reprices in place. Nothing is ever deleted by an import. Scoped to one model.
 */
class SparePartImporter
{
    public const MAX_ROWS = 5000;

    private const ALIASES = [
        'reference' => ['reference', 'ref', 'part number', 'part no', 'sku', 'code'],
        'label'     => ['designation', 'nom', 'name', 'label', 'libelle', 'piece', 'part', 'article'],
        'category'  => ['categorie', 'category', 'famille', 'type', 'rubrique'],
        'cost'      => ['prix achat ht', 'prix achat', 'pa ht', 'pa', 'cout', 'cost', 'purchase price', 'prix d achat'],
        'price'     => ['prix vente ht', 'prix vente', 'pv ht', 'pv', 'prix', 'price', 'selling price', 'prix de vente'],
        'vat_rate'  => ['tva', 'vat', 'vat rate', 'taux tva', 'tva %', 'vat %'],
        'currency'  => ['devise', 'currency', 'monnaie'],
    ];

    public function import(UploadedFile $file, string $companyId, string $modelId, float $defaultVat = 20): array
    {
        $rows = $this->read($file);
        $out  = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => []];

        if (count($rows) < 2) {
            $out['errors'][] = ['row' => 1, 'message' => __('The file has no data rows.')];
            return $out;
        }

        $map = $this->mapHeaders(array_shift($rows));
        if (! isset($map['label'], $map['price'])) {
            $out['errors'][] = ['row' => 1, 'message' => __('Missing column: DESIGNATION and PRIX VENTE HT are required.')];
            return $out;
        }
        if (count($rows) > self::MAX_ROWS) {
            $out['errors'][] = ['row' => 1, 'message' => __('Too many rows (max :max).', ['max' => self::MAX_ROWS])];
            return $out;
        }

        $existing = CompanySparePart::withoutGlobalScopes()->where('company_model_id', $modelId)->get();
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
                $out['errors'][] = ['row' => $rowNumber, 'message' => __('Selling price is missing or not a number.')];
                continue;
            }
            $costRaw = $cell('cost');
            $cost    = $costRaw === '' ? null : $this->number($costRaw);
            if ($costRaw !== '' && $cost === null) {
                $out['errors'][] = ['row' => $rowNumber, 'message' => __('Purchase price is not a number.')];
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
            $currency = strtoupper($cell('currency') ?: 'EUR');
            $currency = ['€' => 'EUR', '$' => 'USD'][$currency] ?? $currency;
            if (! in_array($currency, CompanySparePart::CURRENCIES, true)) {
                $out['errors'][] = ['row' => $rowNumber, 'message' => __('Currency must be EUR or USD.')];
                continue;
            }
            $reference = $cell('reference');

            $fields = [
                'reference' => $reference !== '' ? mb_substr($reference, 0, 120) : null,
                'label'     => $label,
                'category'  => ($c = $cell('category')) !== '' ? mb_substr($c, 0, 120) : null,
                'cost'      => $cost !== null ? round($cost, 2) : null,
                'cost_mode' => 'amount',
                'cost_pct'  => null,
                'price'     => round($price, 2),
                'vat_rate'  => round($vat, 2),
                'currency'  => $currency,
            ];

            $refKey   = mb_strtolower(trim($reference));
            $labelKey = mb_strtolower($label);
            $match = ($reference !== '' && isset($byRef[$refKey])) ? $byRef[$refKey]
                : ($byLabel[$labelKey] ?? null);

            if ($match) {
                $match->fill($fields)->save();
                $out['updated']++;
            } else {
                $created = CompanySparePart::create($fields + ['company_id' => $companyId, 'company_model_id' => $modelId, 'position' => $nextPos++, 'is_archived' => false]);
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
        $norm = fn (string $s) => trim(preg_replace('/[^a-z0-9%]+/', ' ', mb_strtolower(Str::ascii($s))));

        $map = [];
        foreach ($headers as $col => $header) {
            $h = $norm((string) $header);
            foreach (self::ALIASES as $field => $aliases) {
                if (! isset($map[$field]) && in_array($h, array_map($norm, $aliases), true)) {
                    $map[$field] = $col;
                    break;
                }
            }
        }
        return $map;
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
