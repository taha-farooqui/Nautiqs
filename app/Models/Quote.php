<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Support\Pii\PiiCipher;
use MongoDB\Laravel\Eloquent\Model;

/**
 * Spec §3 (QUOTE, QUOTE_OPTION, QUOTE_CUSTOM_ITEM) + §8 (builder) +
 * §10 (trade-in) + §11 (lifecycle) + §15 (multi-currency).
 *
 * Per §6.3 + §15: quotes are financial snapshots. All prices, margins,
 * discounts and exchange rate are captured at creation and never mutate
 * when the catalogue updates. Mongo embedded documents make this natural.
 */
class Quote extends Model
{
    use BelongsToTenant;

    protected $connection = 'mongodb';
    protected $collection = 'quotes';

    // §11.2 statuses
    public const STATUS_DRAFT = 'draft';
    public const STATUS_SENT  = 'sent';
    public const STATUS_WON   = 'won';
    public const STATUS_LOST  = 'lost';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_SENT,
        self::STATUS_WON,
        self::STATUS_LOST,
    ];

    protected $fillable = [
        'company_id',
        'number',            // Q-YYYY-NNN (§11.1)
        'status',
        'type',              // 'boat' (full) | 'engine' (engines only) | 'spare_parts'
        'client_id',

        // Client snapshot — frozen at creation so an edit/delete of the
        // client later doesn't mutate sent quotes.
        'client_snapshot',   // [first_name, last_name, company_name, email, phone, address...]

        // Boat
        'model_id',          // company_boat_model or global model ref
        // Brand portal: accounts whose managed products are on this quote, and
        // what each one's products came to (HT, after discounts).
        'brand_account_ids',
        'brand_shares',      // [{brand_account_id, value_ht}]
        'model_snapshot',    // [code, name, brand, source]
        'variant_id',
        'variant_snapshot',  // [name, base_price, cost, currency]

        // §7.2 included equipment snapshot
        'included_equipment', // [ {label, type: standard|free_text}, ... ]

        // §8.1 step 4 + §9: options with per-line pricing + discount
        'options',           // [ { label, category, unit_price, quantity, discount_pct, line_total, ... }, ... ]

        // §8.1 step 5: custom line items (transport, preparation, fees)
        'custom_items',      // [ { label, category, amount, discount_pct, ... }, ... ]

        // §9 Discounts — split into three explicit levels per client mockup
        'category_discounts',   // ['CC Configuration' => 5.0, ...] (still supported)
        'boat_discount_pct',    // discount on hull / base price only
        'options_discount_pct', // discount applied across all options
        'global_discount_pct',  // discount on the entire quote
        // How each level was entered: 'pct' or 'eur'. A euro entry stores the
        // amount alongside; the calculator turns it into the equivalent % so
        // the rest of the cascade is unchanged. Absent on pre-existing quotes,
        // which were percentage-only.
        'boat_discount_mode',
        'options_discount_mode',
        'global_discount_mode',
        'boat_discount_amount',
        'options_discount_amount',
        'global_discount_amount',
        // Engines discount its own block, independent of the options one.
        'engines_discount_mode',
        'engines_discount_pct',
        'engines_discount_amount',

        // §10 Trade-in
        'trade_in',          // [brand, model, year, engine, engine_hours, description, value]

        // §15 Multi-currency
        'currency',          // 'EUR' (display)
        'exchange_rate',     // USD->EUR snapshot
        'exchange_rate_date',

        // §8.3 Live financial summary (persisted snapshot)
        'vat_rate',           // e.g. 20.0 — quote-wide default
        'per_option_vat',     // bool — when true, options use their own vat_rate instead of the quote-wide one
        'display_mode',       // HT | TTC
        'totals',             // [base_ht, options_ht, custom_items_ht, discount_total, subtotal_ht, vat_amount, total_ht, total_ttc, trade_in_deduction, net_payable, total_cost, margin_amount, margin_pct, margin_type: real|estimated]

        // Internal
        'internal_notes',     // §11.4 — never in PDF

        // Terms & conditions (override the hardcoded PDF defaults per quote).
        // Blank/null → PDF falls back to the company default copy.
        'terms',              // [payment, delivery, warranty]

        // Soft-delete / trash. Set when the user moves the quote to Trash;
        // global scope in BelongsToTenant filters these out. The trash
        // controller restores by setting it back to null.
        'trashed_at',

        // Validity (mockup-driven)
        'expires_at',         // when the quote offer expires; defaults to created_at + 30d

        // Email open-tracking. The tracking_token is a per-quote secret
        // embedded as a 1x1 pixel URL parameter in every outbound email
        // body; hitting it increments tracking.open_count and stamps
        // first/last opened timestamps. Stored on the quote so the same
        // counter survives across follow-ups and re-sends.
        'tracking_token',
        'tracking',           // [open_count: int, first_opened_at, last_opened_at]
        'track_opens',        // per-quote GDPR opt-in: embed the open pixel for this quote

        // Lifecycle
        'sent_at',
        'won_at',
        'lost_at',
        'order_confirmation_number',  // BC-YYYY-NNN, set when Won → BC generated
        'order_confirmation_at',
        'duplicated_from',             // reference of the quote this was duplicated from (§11.3)

        // Multi-user attribution. We snapshot the name at creation so the
        // label survives deactivation of the user record.
        'created_by_user_id',
        'created_by_name',
        'created_by_email',

        // Per-quote opt-out from the company's automatic follow-up email.
        // Absent/false = follow-up allowed (missing field matches != true).
        'follow_up_disabled',
    ];

    /*
     * NOTE — the snapshot/array fields are deliberately NOT cast to 'array'.
     * Laravel's 'array' cast json_encodes on write, which stored them as JSON
     * STRINGS instead of native embedded documents. Reads still worked (the
     * cast decoded them), but MongoDB cannot look inside a string, so every
     * nested query silently matched nothing — that is why the quotes list's
     * brand / model filters and the client-name search returned "no matches".
     * The MongoDB driver maps PHP arrays to embedded documents natively, so
     * dropping the cast both fixes the queries and keeps reads identical.
     */
    protected $casts = [
        'track_opens'        => 'boolean',
        'trashed_at'         => 'datetime',
        'boat_discount_pct'    => 'float',
        'options_discount_pct' => 'float',
        'global_discount_pct'  => 'float',
        'engines_discount_pct'    => 'float',
        'engines_discount_amount' => 'float',
        'boat_discount_amount'    => 'float',
        'options_discount_amount' => 'float',
        'global_discount_amount'  => 'float',
        'vat_rate'           => 'float',
        'per_option_vat'     => 'boolean',
        'exchange_rate'      => 'float',
        'exchange_rate_date' => 'datetime',
        'expires_at'         => 'datetime',
        'sent_at'            => 'datetime',
        'won_at'             => 'datetime',
        'lost_at'            => 'datetime',
        'order_confirmation_at' => 'datetime',
        'follow_up_disabled' => 'boolean',
    ];

    /**
     * Filter out trashed quotes from every default query. Trash views opt in
     * via withTrashed() / onlyTrashed() below. Mongo doesn't ship Laravel's
     * SoftDeletes trait, so this is the hand-rolled equivalent for one model.
     *
     * Note: must use `booted()` (Eloquent's official extension point), not a
     * bare `bootQuote()` — Laravel only auto-runs boot hooks named after
     * traits, not after the model class itself.
     */
    protected static function booted(): void
    {
        static::addGlobalScope('not_trashed', function ($builder) {
            $builder->whereNull('trashed_at');
        });
    }

    public function scopeWithTrashed($q)
    {
        return $q->withoutGlobalScope('not_trashed');
    }

    public function scopeOnlyTrashed($q)
    {
        return $q->withoutGlobalScope('not_trashed')->whereNotNull('trashed_at');
    }

    public function isTrashed(): bool
    {
        return $this->trashed_at !== null;
    }

    public function trash(): void
    {
        $this->update(['trashed_at' => now()]);
    }

    public function untrash(): void
    {
        $this->update(['trashed_at' => null]);
    }

    public function company()
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function client()
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    /**
     * The client as they were when the quote was written, frozen onto it.
     * Same rule as the Client record: the fields that identify, reach or
     * locate the person are encrypted; company, city and country are not.
     */
    public const SNAPSHOT_PII = ['first_name', 'last_name', 'email', 'phone', 'address_line', 'postal_code'];

    /**
     * Read through here, `$quote->client_snapshot['email']` is plaintext
     * everywhere it is used — the quote page, both PDFs, the emails, the
     * follow-up scheduler — and none of them needed to change.
     *
     * An accessor and mutator rather than a cast, for two reasons. A cast
     * cannot reach inside an embedded document. And an 'array' cast on this
     * driver stores the document as a JSON string, which is exactly what the
     * August repair (FixQuoteSnapshotTypes) had to undo; the mutator writes a
     * native embedded object and reads either shape.
     */
    public function getClientSnapshotAttribute($value): ?array
    {
        $snapshot = self::snapshotArray($value);

        return $snapshot === null ? null : PiiCipher::decryptKeys($snapshot, self::SNAPSHOT_PII);
    }

    public function setClientSnapshotAttribute($value): void
    {
        $snapshot = self::snapshotArray($value);

        $this->attributes['client_snapshot'] = $snapshot === null
            ? null
            : PiiCipher::encryptKeys(
                $snapshot,
                self::SNAPSHOT_PII,
                self::snapshotArray($this->attributes['client_snapshot'] ?? null)
            );
    }

    /** Array, BSON document or legacy JSON string, as a plain array. */
    private static function snapshotArray($value): ?array
    {
        if ($value === null) {
            return null;
        }
        if ($value instanceof \Traversable) {
            return iterator_to_array($value);
        }
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            return is_array($decoded) ? $decoded : null;
        }

        return is_array($value) ? $value : null;
    }

    public function isEditable(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function canGenerateOrderConfirmation(): bool
    {
        return $this->status === self::STATUS_WON && empty($this->order_confirmation_number);
    }

    /**
     * Days until expiry (negative if already expired). Null if no expires_at.
     */
    public function daysUntilExpiry(): ?int
    {
        if (! $this->expires_at) return null;
        return now()->diffInDays($this->expires_at, false);
    }

    public function isExpired(): bool
    {
        $d = $this->daysUntilExpiry();
        return $d !== null && $d < 0;
    }

    public function isExpiringSoon(int $threshold = 3): bool
    {
        $d = $this->daysUntilExpiry();
        return $d !== null && $d >= 0 && $d <= $threshold;
    }

    public function openCount(): int
    {
        return (int) ($this->tracking['open_count'] ?? 0);
    }

    public function hasBeenOpened(): bool
    {
        return $this->openCount() > 0;
    }

    public function firstOpenedAt(): ?\Carbon\Carbon
    {
        $v = $this->tracking['first_opened_at'] ?? null;
        return $v ? \Carbon\Carbon::parse($v) : null;
    }

    public function lastOpenedAt(): ?\Carbon\Carbon
    {
        $v = $this->tracking['last_opened_at'] ?? null;
        return $v ? \Carbon\Carbon::parse($v) : null;
    }

    /**
     * Display name of whoever created this quote. Falls back to the live
     * User record's name if the snapshot is empty (older quotes), then to
     * "—" so the UI never crashes on a deleted-and-purged user.
     */
    public function creatorName(): ?string
    {
        if (! empty($this->created_by_name)) return $this->created_by_name;
        if ($this->created_by_user_id) {
            $u = User::find($this->created_by_user_id);
            if ($u) return $u->name;
        }
        return null;
    }

    /**
     * Email of whoever created this quote, so the client-facing contact block
     * shows the teammate who actually wrote it rather than the company's
     * configured salesperson. Snapshot first (durable if the user is later
     * removed), then the live User record. Null lets callers fall back to the
     * company address.
     */
    /**
     * The phone number printed as "your contact" on this quote.
     *
     * Read live from the user for the same reason as creatorEmail(): it is a
     * way to reach a person now. Falls back to the dealership's own number for
     * guest quotes and for anyone who hasn't filled theirs in, so the contact
     * block is never left without a number.
     */
    public function creatorPhone(): ?string
    {
        if ($this->created_by_user_id) {
            $u = User::find($this->created_by_user_id);
            if ($u && ! empty($u->phone)) return $u->phone;
        }

        return null;
    }

    /**
     * Where a client's reply should land.
     *
     * The live user record wins over the snapshot here, unlike everywhere else
     * on a quote. A snapshot is right for figures and for a departed teammate's
     * name, but an address is a way to reach someone now: when a salesperson
     * changes their email, replies to their older quotes must follow them
     * rather than bounce to an address they've abandoned. The snapshot stays as
     * the fallback for a user who no longer exists.
     */
    public function creatorEmail(): ?string
    {
        if ($this->created_by_user_id) {
            $u = User::find($this->created_by_user_id);
            if ($u && ! empty($u->email)) return $u->email;
        }
        if (! empty($this->created_by_email)) return $this->created_by_email;

        return null;
    }

    /**
     * "Brand Model" for display — e.g. "Beneteau Antares 8 OB V2". The model
     * name alone reads as half a boat in emails and lists. The brand is only
     * prefixed when the model name doesn't already carry it, so brands that
     * name their models after themselves don't come out doubled.
     */
    public function boatLabel(): string
    {
        $brand = trim((string) ($this->model_snapshot['brand'] ?? ''));
        $name  = trim((string) ($this->model_snapshot['name'] ?? ''));

        if ($name === '')  return $brand;
        if ($brand === '') return $name;

        return stripos($name, $brand) === false ? $brand . ' ' . $name : $name;
    }

    /**
     * Standard equipment to show on the quote page + PDF.
     *
     * Prefers the snapshot captured when the quote was saved — quotes are
     * snapshots and a saved one must never change under the client's feet.
     * Falls back to the version's CURRENT equipment only when that snapshot
     * is empty, so a boat whose included kit was filled in after the quote
     * was drafted still prints it instead of silently omitting the section.
     */
    public function equipmentForDisplay(): array
    {
        $snapshot = $this->included_equipment ?? [];
        if (! empty($snapshot) || empty($this->variant_id)) {
            return $snapshot;
        }

        return CompanyBoatVariant::withoutGlobalScopes()
            ->where('_id', $this->variant_id)
            ->where('company_id', (string) $this->company_id)
            ->first()?->included_equipment ?? [];
    }
}
