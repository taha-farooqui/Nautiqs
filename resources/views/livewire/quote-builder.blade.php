@php
    $t              = $this->totals;
    $variant        = $this->variant;
    $hasVariant     = (bool) $variant_id;
    // Quote type drives which sections show. 'boat' behaves exactly as before.
    $isBoat   = $this->type === 'boat';
    $isEngine = $this->type === 'engine';
    $isSpare  = $this->type === 'spare_parts';
    // "ready" = the type's primary pick is done, which unlocks trade-in, the
    // discount box and the Save button.
    $ready    = $isBoat ? $hasVariant : ($isSpare ? (bool) $model_id : true);
    $stepActive     = 'bg-primary-800 text-white';
    $stepInactive   = 'bg-gray-200 text-gray-500';
    $cardEnabled    = 'bg-white';
    $cardDisabled   = 'bg-gray-50 opacity-60 pointer-events-none select-none';
    // "(5.6%)" — the percentage a euro discount works out to, trimmed of
    // trailing zeros. Shown as a hint next to a euro entry.
    $discRate = fn ($pct) => '(' . rtrim(rtrim(number_format((float) $pct, 1), '0'), '.') . '%)';

    // Display basis, shared by step 7 and the summary panel. The quote is
    // computed excl. VAT throughout; $d() scales a figure into the basis the
    // dealer chose to view, using a line's own VAT rate where it has one.
    $showTtc = strcasecmp($display_mode, 'TTC') === 0;
    $qVat    = (float) ($t['vat_rate'] ?? 0);
    $d = function ($amount, $rate = null) use ($showTtc, $qVat) {
        if (! $showTtc) {
            return (float) $amount;
        }
        $r = ($rate === null || $rate === '') ? $qVat : (float) $rate;
        return (float) $amount * (1 + $r / 100);
    };
    // A euro discount is the exact sum agreed in the negotiation: it comes off
    // the price as typed and VAT is charged on what's left, so it is shown as
    // typed in either display mode. A percentage is proportional, so it scales
    // with whichever basis is on display.
    $discShown = function (string $key) use ($t, $d) {
        $amount = (float) ($t[$key . '_discount_amount'] ?? 0);
        return ($t[$key . '_discount_mode'] ?? 'pct') === 'eur' ? $amount : $d($amount);
    };
@endphp

<div class="relative grid grid-cols-1 xl:grid-cols-3 gap-6"
    wire:loading.class="opacity-90"
    x-data
    x-on:navigate-to.window="window.location.href = $event.detail.url">

    {{-- Global loading overlay (visible during any Livewire request) --}}
    <div wire:loading.flex
        class="fixed top-20 right-6 z-50 items-center gap-2 bg-primary-900 text-white px-4 py-2 rounded-full shadow-lg text-sm hidden">
        <svg class="animate-spin h-4 w-4" viewBox="0 0 24 24" fill="none">
            <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" stroke-opacity="0.25"></circle>
            <path d="M22 12a10 10 0 0 1-10 10" stroke="currentColor" stroke-width="3" stroke-linecap="round"></path>
        </svg>
        {{ __('Updating…') }}
    </div>

    {{-- LEFT: configuration steps (always visible).
         Bottom padding clears the pinned summary bar below xl. --}}
    <div class="xl:col-span-2 space-y-4 pb-20 xl:pb-0">

        {{-- Quote type — boat (full), engine only, or a model's spare parts. --}}
        <div class="rounded-2xl border border-gray-200 p-5 {{ $cardEnabled }}">
            <h3 class="font-semibold text-gray-900 mb-3 flex items-center gap-2">
                <span class="w-6 h-6 rounded-full {{ $stepActive }} text-xs font-bold flex items-center justify-center"><i class="ri-price-tag-3-line"></i></span>
                {{ __('Quote type') }}
            </h3>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                @foreach ([
                    'boat'        => ['ri-sailboat-line', __('Boat'), __('Boat, options, engines…')],
                    'engine'      => ['ri-settings-3-line', __('Engine'), __('Engines only, no boat')],
                    'spare_parts' => ['ri-tools-fill', __('Spare parts'), __("A model's spare parts")],
                ] as $tk => [$icon, $title, $desc])
                    <button type="button" wire:click="setType('{{ $tk }}')" @disabled($isEdit)
                        class="text-left rounded-xl border-2 p-3 transition {{ $this->type === $tk ? 'border-primary-800 bg-primary-50' : 'border-gray-200 hover:border-gray-300' }} disabled:opacity-60 disabled:cursor-not-allowed">
                        <div class="flex items-center gap-2">
                            <i class="{{ $icon }} text-lg {{ $this->type === $tk ? 'text-primary-800' : 'text-gray-500' }}"></i>
                            <span class="font-semibold text-gray-900">{{ $title }}</span>
                        </div>
                        <p class="text-xs text-gray-500 mt-1">{{ $desc }}</p>
                    </button>
                @endforeach
            </div>
            @error('type')<p class="text-xs text-red-600 mt-2">{{ $message }}</p>@enderror
            @if ($isEdit)<p class="text-xs text-gray-400 mt-2">{{ __('The type is fixed once a quote is created.') }}</p>@endif
        </div>

        {{-- Step 1: Client (existing or guest) --}}
        <div class="rounded-2xl border border-gray-200 p-5 {{ $cardEnabled }}">
            <h3 class="font-semibold text-gray-900 mb-3 flex items-center gap-2">
                <span class="w-6 h-6 rounded-full {{ $stepActive }} text-xs font-bold flex items-center justify-center">1</span>
                {{ __('Client') }}
            </h3>

            {{-- Mode toggle --}}
            <div class="inline-flex items-center bg-gray-100 rounded-lg p-0.5 mb-3 text-sm">
                <button type="button" wire:click="$set('client_mode', 'existing')"
                    class="px-3 py-1.5 rounded-md font-medium transition {{ $client_mode === 'existing' ? 'bg-white text-primary-900 shadow-sm' : 'text-gray-600 hover:text-gray-900' }}">
                    <i class="ri-user-line"></i> {{ __('Existing client') }}
                </button>
                <button type="button" wire:click="$set('client_mode', 'guest')"
                    class="px-3 py-1.5 rounded-md font-medium transition {{ $client_mode === 'guest' ? 'bg-white text-primary-900 shadow-sm' : 'text-gray-600 hover:text-gray-900' }}">
                    <i class="ri-user-search-line"></i> {{ __('Guest (one-off)') }}
                </button>
            </div>

            @if ($client_mode === 'existing')
                <select wire:model.live="client_id"
                    class="w-full rounded-lg border-gray-300 focus:border-primary-800 focus:ring-primary-800 text-sm">
                    <option value="">— {{ __('Select a client') }} —</option>
                    @foreach ($this->clients as $c)
                        <option value="{{ $c->_id }}">{{ $c->full_name }}{{ $c->company_name ? ' — ' . $c->company_name : '' }}</option>
                    @endforeach
                </select>
                @error('client_id') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror

                {{-- Inline "add new client" — expands right inside the card so
                     all in-progress builder state is preserved. --}}
                <p class="text-xs text-gray-500 mt-2">
                    @if (! $quickClientOpen)
                        <button type="button" wire:click="openQuickClient"
                            class="text-primary-800 hover:underline">
                            <i class="ri-add-line"></i> {{ __('Add new client') }}
                        </button>
                    @else
                        <button type="button" wire:click="closeQuickClient"
                            class="text-gray-500 hover:underline">
                            <i class="ri-close-line"></i> {{ __('Cancel adding client') }}
                        </button>
                    @endif
                </p>

                @if ($quickClientOpen)
                    <div class="mt-3 rounded-lg border border-primary-200 bg-primary-50/30 p-4 space-y-3">
                        <p class="text-xs font-semibold text-primary-900 uppercase tracking-wide">{{ __('New client') }}</p>

                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('First name') }} *</label>
                                <input type="text" wire:model="quickClientFirstName"
                                    class="w-full rounded-lg border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800" />
                                @error('quickClientFirstName') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('Last name') }} *</label>
                                <input type="text" wire:model="quickClientLastName"
                                    class="w-full rounded-lg border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800" />
                                @error('quickClientLastName') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('Email') }}</label>
                            <input type="email" wire:model="quickClientEmail"
                                class="w-full rounded-lg border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800" />
                            @error('quickClientEmail') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('Phone') }}</label>
                                <input type="text" wire:model="quickClientPhone"
                                    class="w-full rounded-lg border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800" />
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('Company') }}</label>
                                <input type="text" wire:model="quickClientCompany" placeholder="{{ __('Optional') }}"
                                    class="w-full rounded-lg border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800" />
                            </div>
                        </div>

                        <div class="flex items-center justify-end gap-2 pt-1">
                            <button type="button" wire:click="closeQuickClient"
                                class="px-3 py-1.5 text-xs font-medium text-gray-600 hover:bg-gray-100 rounded-lg">
                                {{ __('Cancel') }}
                            </button>
                            <button type="button" wire:click="saveQuickClient" wire:loading.attr="disabled" wire:target="saveQuickClient"
                                class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-semibold bg-primary-800 hover:bg-primary-900 text-white rounded-lg disabled:opacity-50">
                                <i class="ri-save-line" wire:loading.remove wire:target="saveQuickClient"></i>
                                <i class="ri-loader-4-line animate-spin" wire:loading wire:target="saveQuickClient"></i>
                                {{ __('Save & select') }}
                            </button>
                        </div>
                    </div>
                @endif
            @else
                <div class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-3 text-sm text-amber-800">
                    <p class="flex items-center gap-2 font-medium">
                        <i class="ri-information-line"></i>
                        {{ __('This quote is for a guest — no client record will be created.') }}
                    </p>
                    <p class="text-xs text-amber-700 mt-1">
                        {{ __("You'll be asked for the recipient's name and email when you send the PDF.") }}
                    </p>
                </div>
            @endif
        </div>

        @if ($isBoat || $isSpare)
        {{-- Step 2: Boat model — the model picker. Boat and spare-parts quotes both need it. --}}
        <div class="rounded-2xl border border-gray-200 p-5 {{ $cardEnabled }}">
            <h3 class="font-semibold text-gray-900 mb-3 flex items-center gap-2">
                <span class="w-6 h-6 rounded-full {{ ($client_id || $client_mode === 'guest') ? $stepActive : $stepInactive }} text-xs font-bold flex items-center justify-center">2</span>
                {{ __('Boat model') }}
            </h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <select wire:model.live="brand_id" class="rounded-lg border-gray-300 focus:border-primary-800 focus:ring-primary-800 text-sm">
                    <option value="">— {{ __('Brand') }} —</option>
                    @foreach ($this->brands as $b)
                        <option value="{{ $b->_id }}">{{ $b->name }}</option>
                    @endforeach
                </select>
                <select wire:model.live="model_id" @disabled(! $brand_id)
                    class="rounded-lg border-gray-300 focus:border-primary-800 focus:ring-primary-800 text-sm disabled:bg-gray-50 disabled:text-gray-400">
                    <option value="">— {{ __('Model') }} —</option>
                    @foreach ($this->models as $m)
                        <option value="{{ $m->_id }}">{{ $m->name }}</option>
                    @endforeach
                </select>
            </div>
            <div wire:loading wire:target="brand_id,model_id" class="text-xs text-primary-800 mt-2">
                <i class="ri-loader-4-line animate-spin"></i> {{ __('Loading…') }}
            </div>
        </div>

        @endif

        @if ($isBoat)
        {{-- Step 3: Variant --}}
        <div class="rounded-2xl border border-gray-200 p-5 {{ $model_id ? $cardEnabled : $cardDisabled }}">
            <h3 class="font-semibold text-gray-900 mb-3 flex items-center gap-2">
                <span class="w-6 h-6 rounded-full {{ $model_id ? $stepActive : $stepInactive }} text-xs font-bold flex items-center justify-center">3</span>
                {{ __('Variant') }}
            </h3>

            @if (! $model_id)
                <p class="text-sm text-gray-400">{{ __('Choose a brand and model first.') }}</p>
            @else
                <div class="space-y-2">
                    @foreach ($this->variants as $v)
                        <label class="flex items-center gap-3 p-3 rounded-lg border-2 cursor-pointer transition
                            {{ $variant_id === (string) $v->_id ? 'border-primary-800 bg-primary-50' : 'border-gray-200 hover:border-gray-300' }}">
                            <input type="radio" wire:model.live="variant_id" value="{{ $v->_id }}"
                                class="text-primary-800 focus:ring-primary-800" />
                            @php
                                $vCcy   = $v->currency ?? 'EUR';
                                $vSym   = $vCcy === 'USD' ? '$' : '€';
                                $vIsFx  = $vCcy !== 'EUR';
                                $vEur   = $vIsFx
                                    ? (app(\App\Services\FxRateService::class)->convert((float) $v->base_price, $vCcy, 'EUR') ?? $v->base_price)
                                    : $v->base_price;
                            @endphp
                            <div class="flex-1">
                                <div class="font-medium text-gray-900">{{ $v->name }}</div>
                                {{-- Spell out the tax base: the summary above shows this same
                                     boat incl. VAT, and two different numbers for one price is
                                     the first thing anyone queries. --}}
                                <div class="text-xs text-gray-500">{{ $vCcy }} · {{ __('base price excl. VAT') }}</div>
                            </div>
                            <div class="text-right">
                                <div class="font-semibold text-gray-900">{{ number_format($vEur, 0, ',', ' ') }} €</div>
                                @if ($vIsFx)
                                    <div class="text-[11px] text-gray-500">({{ number_format($v->base_price, 0, ',', ' ') }} {{ $vSym }})</div>
                                @endif
                            </div>
                        </label>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- Step 4: Included equipment (read-only, auto-loaded) --}}
        <div class="rounded-2xl border border-gray-200 p-5 {{ $hasVariant ? $cardEnabled : $cardDisabled }}">
            <h3 class="font-semibold text-gray-900 mb-3 flex items-center gap-2">
                <span class="w-6 h-6 rounded-full {{ $hasVariant ? $stepActive : $stepInactive }} text-xs font-bold flex items-center justify-center">4</span>
                {{ __('Included equipment') }}
                <span class="text-xs text-gray-400 font-normal ml-1">{{ __('Auto-loaded from variant') }}</span>
            </h3>

            @if (! $hasVariant)
                <p class="text-sm text-gray-400">{{ __("Pick a variant to see what's included.") }}</p>
            @else
                <ul class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-1.5 text-sm text-gray-700">
                    @forelse ($variant->included_equipment ?? [] as $eq)
                        <li class="flex items-center gap-2">
                            <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 text-xs">
                                <i class="ri-check-line"></i> {{ $eq['label'] ?? '' }}
                            </span>
                        </li>
                    @empty
                        {{-- Loud on purpose: an empty kit here means the PDF
                             prints no "standard included equipment" section at
                             all, which dealers only notice after sending. --}}
                        <li class="sm:col-span-2">
                            <div class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2.5 text-sm text-amber-800">
                                <p class="font-medium">
                                    <i class="ri-alert-line"></i>
                                    {{ __('This version has no standard equipment recorded.') }}
                                </p>
                                <p class="text-xs text-amber-700 mt-1">
                                    {{ __('Nothing will be printed under “Standard included equipment” on the quote PDF.') }}
                                    @if ($variant?->company_model_id)
                                        <a href="{{ route('catalogue.models.edit', ['modelId' => $variant->company_model_id, 'tab' => 'versions']) }}"
                                            target="_blank" class="font-semibold underline hover:no-underline">
                                            {{ __('Add it to this version') }}
                                        </a>
                                    @endif
                                </p>
                            </div>
                        </li>
                    @endforelse
                </ul>
            @endif
        </div>

        {{-- Step 5: Options --}}
        <div class="rounded-2xl border border-gray-200 p-5 {{ $hasVariant ? $cardEnabled : $cardDisabled }}">
            <h3 class="font-semibold text-gray-900 mb-3 flex items-center gap-2">
                <span class="w-6 h-6 rounded-full {{ $hasVariant ? $stepActive : $stepInactive }} text-xs font-bold flex items-center justify-center">5</span>
                {{ __('Options') }}
                @if ($hasVariant && count($selectedOptions) > 0)
                    <span class="text-xs text-gray-400 font-normal ml-1">{{ count($selectedOptions) }} {{ __('selected') }}</span>
                @endif
            </h3>

            @if (! $hasVariant)
                <p class="text-sm text-gray-400">{{ __('Pick a variant to see available options.') }}</p>
            @elseif ($this->options->isEmpty())
                <p class="text-sm text-gray-500">{{ __('No options available for this model.') }}</p>
            @else
                @foreach ($this->options as $category => $items)
                    <div class="mb-4 last:mb-0">
                        <h4 class="text-sm font-semibold text-gray-700 mb-2">{{ $category }}</h4>
                        <div class="space-y-1">
                            @foreach ($items as $opt)
                                @php $oid = (string) $opt->_id; $checked = isset($selectedOptions[$oid]); @endphp
                                <div class="flex flex-wrap items-center gap-x-3 gap-y-2 p-2 rounded hover:bg-gray-50">
                                    {{-- Whole label area is clickable (not just the box): clicking the
                                         checkbox OR the option text toggles it. Qty/discount inputs and the
                                         price sit outside this label so editing them never toggles. --}}
                                    <label class="flex items-start gap-3 flex-1 min-w-0 cursor-pointer">
                                        <input type="checkbox" wire:click="toggleOption('{{ $oid }}')" @checked($checked)
                                            class="text-primary-800 focus:ring-primary-800 rounded shrink-0 mt-0.5" />
                                        <span class="flex-1 min-w-0">
                                            <span class="block text-sm text-gray-800 break-words">{{ $opt->label }}</span>
                                            @if (! empty($opt->description))
                                                <span class="block text-xs text-gray-500 mt-0.5 break-words">{!! nl2br(e($opt->description)) !!}</span>
                                            @endif
                                        </span>
                                    </label>
                                    @if ($checked)
                                        {{-- Quantity and discount move as one block so that on a narrow
                                             screen they drop onto their own line together — beside the
                                             label there is only room for the label and the price. --}}
                                        <div class="order-1 sm:order-none w-full sm:w-auto flex items-center justify-end gap-2">
                                            <label class="text-xs text-gray-500 sm:hidden">{{ __('Qty') }}</label>
                                            <input type="number" min="1" value="{{ $selectedOptions[$oid] ?? 1 }}"
                                                wire:model.live.debounce.300ms="selectedOptions.{{ $oid }}"
                                                class="w-14 text-right rounded border-gray-300 text-xs py-1 focus:border-primary-800 focus:ring-primary-800"
                                                title="{{ __('Quantity') }}" />
                                            <div class="flex items-center gap-1">
                                                <input type="number" min="0" max="100" step="0.5" placeholder="0"
                                                    wire:model.live.debounce.300ms="optionDiscounts.{{ $oid }}"
                                                    class="w-16 text-right rounded border-gray-300 text-xs py-1 focus:border-primary-800 focus:ring-primary-800"
                                                    title="{{ __('Discount %') }}" />
                                                <span class="text-xs text-gray-400">%</span>
                                            </div>
                                        </div>
                                    @endif
                                    @php
                                        // Convert to EUR live from the option's own currency,
                                        // exactly like a boat version. USD options are stored
                                        // as the raw USD price + currency=USD and converted here
                                        // (and in the calculator), never silently kept as EUR.
                                        // Older rows imported in a foreign currency already hold
                                        // EUR in ->price with the original kept in original_price.
                                        $optCcy = $opt->currency ?: 'EUR';
                                        $optEur = $optCcy === 'USD'
                                            ? (app(\App\Services\FxRateService::class)->convert((float) $opt->price, 'USD', 'EUR') ?? (float) $opt->price)
                                            : (float) $opt->price;
                                        if ($optCcy === 'USD') {
                                            $optOrig = (float) $opt->price; $optOrigSym = '$';
                                        } elseif (! empty($opt->original_price_currency) && $opt->original_price_currency !== 'EUR' && ! empty($opt->original_price)) {
                                            $optOrig = (float) $opt->original_price; $optOrigSym = $opt->original_price_currency === 'USD' ? '$' : $opt->original_price_currency;
                                        } else {
                                            $optOrig = null; $optOrigSym = null;
                                        }
                                    @endphp
                                    <div class="w-24 sm:w-28 text-right shrink-0">
                                        <div class="text-sm font-medium text-gray-900">{{ number_format($optEur, 0, ',', ' ') }} €</div>
                                        @if ($optOrig !== null)
                                            <div class="text-[10px] text-gray-500">({{ number_format($optOrig, 0, ',', ' ') }} {{ $optOrigSym }})</div>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            @endif
        </div>

        @endif  {{-- /boat-only: variant, included equipment, options --}}

        {{-- Spare parts — the chosen model's parts (spare-parts quote only). --}}
        @if ($isSpare)
        <div class="rounded-2xl border border-gray-200 p-5 {{ $model_id ? $cardEnabled : $cardDisabled }}">
            <div class="flex items-center justify-between mb-3">
                <h3 class="font-semibold text-gray-900 flex items-center gap-2">
                    <span class="w-6 h-6 rounded-full {{ $model_id ? $stepActive : $stepInactive }} text-xs font-bold flex items-center justify-center"><i class="ri-tools-fill text-xs"></i></span>
                    {{ __('Spare parts') }}
                    @php $spUnits = collect($this->selectedSpareParts)->sum(); @endphp
                    @if ($spUnits > 0)<span class="text-xs text-gray-400 font-normal ml-1">{{ $spUnits }} {{ __('selected') }}</span>@endif
                </h3>
            </div>

            @if (! $model_id)
                <p class="text-sm text-gray-400">{{ __('Choose a brand and model first.') }}</p>
            @else
                @if ($this->selectedSparePartRows->isNotEmpty())
                    <div class="mb-3 space-y-2">
                        @foreach ($this->selectedSparePartRows as $row)
                            @php $sym = $row->currency === 'USD' ? '$' : '€'; @endphp
                            <div class="flex flex-wrap items-center gap-3 px-3 py-2 rounded-lg border border-primary-200 bg-primary-50/40" wire:key="spare-{{ $row->id }}">
                                <i class="ri-tools-fill text-primary-800 shrink-0"></i>
                                <div class="flex-1 min-w-0">
                                    <p class="text-sm font-medium text-gray-900 break-words">{{ $row->label }}</p>
                                    @if ($row->reference)<p class="text-xs text-gray-500">{{ __('Ref') }}: {{ $row->reference }}</p>@endif
                                </div>
                                <div class="flex w-full sm:w-auto flex-wrap items-center justify-end gap-x-3 gap-y-2">
                                    <div class="flex items-center gap-1.5 shrink-0">
                                        <label class="text-xs text-gray-500">{{ __('Qty') }}</label>
                                        <input type="number" min="1" max="999" value="{{ $row->quantity }}"
                                            wire:change="setSparePartQty('{{ $row->id }}', $event.target.value)"
                                            class="w-16 text-center rounded border-gray-300 text-sm py-1 focus:border-primary-800 focus:ring-primary-800" />
                                    </div>
                                    <div class="flex items-center gap-1 shrink-0">
                                        <input type="number" min="0" max="100" step="0.5" placeholder="0" value="{{ $row->discount ?: '' }}"
                                            wire:change="setSparePartDiscount('{{ $row->id }}', $event.target.value)" title="{{ __('Discount %') }}"
                                            class="w-16 text-right rounded border-gray-300 text-sm py-1 focus:border-primary-800 focus:ring-primary-800" />
                                        <span class="text-xs text-gray-400">%</span>
                                    </div>
                                    <div class="w-24 sm:w-28 text-right shrink-0">
                                        {{-- Follows the HT/TTC toggle like the summary: $d() adds VAT in TTC mode. --}}
                                        <span class="text-sm font-semibold {{ $row->discount > 0 ? 'text-orange-600' : 'text-gray-900' }}">{{ number_format($d($row->line), 0, ',', ' ') }} {{ $sym }}</span>
                                        @if ($row->discount > 0)<div class="text-[10px] text-gray-400 line-through">{{ number_format($d($row->price * $row->quantity), 0, ',', ' ') }} {{ $sym }}</div>@endif
                                    </div>
                                    <button type="button" wire:click="toggleSparePart('{{ $row->id }}')" class="text-gray-400 hover:text-red-600 shrink-0" title="{{ __('Remove') }}"><i class="ri-close-line"></i></button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif

                @if ($this->sparePartCatalogue->isEmpty())
                    <p class="text-sm text-gray-500">{{ __('This model has no spare parts yet.') }}
                        <a href="{{ route('catalogue.models.edit', ['modelId' => $model_id, 'tab' => 'spare-parts']) }}" target="_blank" class="text-primary-800 hover:underline">{{ __('Add spare parts') }}</a>.
                    </p>
                @else
                    @php
                        $spList = $this->sparePartCatalogue->map(fn ($p) => [
                            'id'    => (string) $p->_id,
                            'label' => trim(($p->reference ? $p->reference . ' · ' : '') . $p->label),
                            'price' => (float) $p->price,
                            'sym'   => ($p->currency ?: 'EUR') === 'USD' ? '$' : '€',
                        ])->values()->all();
                    @endphp
                    <div x-data="engineDropdown(@js($spList), @js(array_keys($this->selectedSpareParts)), 'selectedSpareParts', 'toggleSparePart')" class="relative">
                        <button type="button" @click="open = !open" class="w-full flex items-center justify-between gap-3 px-3 py-2.5 rounded-lg border border-gray-200 bg-white hover:border-gray-300 text-left">
                            <span class="flex items-center gap-2 min-w-0"><i class="ri-add-line text-gray-400"></i><span class="text-sm text-gray-500">{{ __('Add a spare part…') }}</span></span>
                            <i class="ri-arrow-down-s-line text-gray-400" :class="open ? 'rotate-180' : ''"></i>
                        </button>
                        <div x-show="open" x-cloak @click.outside="open = false" class="absolute z-30 left-0 right-0 mt-1 bg-white border border-gray-200 rounded-lg shadow-lg overflow-hidden">
                            <div class="p-2 border-b border-gray-100">
                                <input type="search" x-model="query" placeholder="{{ __('Search by name or reference…') }}" @keydown.escape="open = false" class="w-full px-3 py-1.5 text-sm rounded-md border-gray-200 focus:border-primary-800 focus:ring-primary-800" />
                            </div>
                            <ul class="max-h-72 overflow-y-auto py-1" wire:ignore>
                                <template x-for="row in filtered" :key="row.id">
                                    <li>
                                        <button type="button" @click="toggle(row)" :class="isSelected(row.id) ? 'bg-primary-50/40' : 'hover:bg-gray-50'" class="w-full text-left px-3 py-2 flex items-center justify-between gap-3">
                                            <span class="flex items-center gap-2 min-w-0"><i class="text-base shrink-0" :class="isSelected(row.id) ? 'ri-checkbox-line text-primary-800' : 'ri-checkbox-blank-line text-gray-300'"></i><span class="text-sm font-medium text-gray-900 truncate" x-text="row.label"></span></span>
                                            <span class="text-sm font-semibold text-gray-900 shrink-0" x-text="row.price.toLocaleString('fr-FR') + ' ' + row.sym"></span>
                                        </button>
                                    </li>
                                </template>
                                <template x-if="filtered.length === 0"><li class="px-3 py-4 text-center text-sm text-gray-500 italic">{{ __('No spare part matches.') }}</li></template>
                            </ul>
                        </div>
                    </div>
                @endif
            @endif
        </div>
        @endif

        @if ($isBoat || $isEngine)
        {{-- Step 5b: Engines. Not tied to a specific variant, but gated behind
             variant selection — totals can't render until a variant exists.
             Multi-select with quantities: twin and triple installations are
             normal, so the same engine can appear 2 or 3 times. --}}
        <div class="rounded-2xl border border-gray-200 p-5 {{ $ready ? $cardEnabled : $cardDisabled }}">
            <div class="flex items-center justify-between mb-3">
                <h3 class="font-semibold text-gray-900 flex items-center gap-2">
                    <span class="w-6 h-6 rounded-full {{ $ready ? $stepActive : $stepInactive }} text-xs font-bold flex items-center justify-center">
                        <i class="ri-settings-3-line text-xs"></i>
                    </span>
                    {{ __('Engines') }}
                    @php $engineUnits = collect($selectedEngines)->sum(); @endphp
                    @if ($engineUnits > 0)
                        <span class="text-xs text-gray-400 font-normal ml-1">{{ $engineUnits }} {{ __('selected') }}</span>
                    @endif
                </h3>
                <a href="{{ route('engines.index') }}" target="_blank" class="text-xs text-primary-800 hover:underline">
                    <i class="ri-external-link-line"></i> {{ __('Manage engines') }}
                </a>
            </div>

            {{-- Chosen engines with quantities --}}
            @if ($this->selectedEngineRows->isNotEmpty())
                <div class="mb-3 space-y-2">
                    @foreach ($this->selectedEngineRows as $row)
                        <div class="flex flex-wrap items-center gap-3 px-3 py-2 rounded-lg border border-primary-200 bg-primary-50/40" wire:key="eng-{{ $row->id }}">
                            <i class="ri-settings-3-line text-primary-800 shrink-0"></i>
                            <div class="flex-1 min-w-0">
                                <p class="text-sm font-medium text-gray-900 truncate">{{ $row->label }}</p>
                                {{-- What the list price doesn't cover — the propeller,
                                     typically. Printed on the quote under the engine. --}}
                                @if (! empty($row->description))
                                    <p class="text-xs text-gray-500 mt-1">{!! nl2br(e($row->description)) !!}</p>
                                @endif
                            </div>
                            {{-- Quantity, discount, line total and remove move as one
                                 block, so on a narrow screen they drop to their own
                                 line together instead of each shrinking. --}}
                            <div class="flex w-full sm:w-auto flex-wrap items-center justify-end gap-x-3 gap-y-2">
                            <div class="flex items-center gap-1.5 shrink-0">
                                <label class="text-xs text-gray-500">{{ __('Qty') }}</label>
                                <input type="number" min="1" max="99" value="{{ $row->quantity }}"
                                    wire:change="setEngineQty('{{ $row->id }}', $event.target.value)"
                                    class="w-16 text-center rounded border-gray-300 text-sm py-1 focus:border-primary-800 focus:ring-primary-800" />
                            </div>
                            <div class="flex items-center gap-1 shrink-0">
                                <input type="number" min="0" max="100" step="0.5" placeholder="0"
                                    value="{{ $row->discount ?: '' }}"
                                    wire:change="setEngineDiscount('{{ $row->id }}', $event.target.value)"
                                    title="{{ __('Discount %') }}"
                                    class="w-16 text-right rounded border-gray-300 text-sm py-1 focus:border-primary-800 focus:ring-primary-800" />
                                <span class="text-xs text-gray-400">%</span>
                            </div>
                            <div class="w-24 sm:w-28 text-right shrink-0">
                                <span class="text-sm font-semibold {{ $row->discount > 0 ? 'text-orange-600' : 'text-gray-900' }}">{{ number_format($row->line, 0, ',', ' ') }} €</span>
                                @if ($row->discount > 0)
                                    <div class="text-[10px] text-gray-400 line-through">{{ number_format($row->price * $row->quantity, 0, ',', ' ') }} €</div>
                                @endif
                            </div>
                            <button type="button" wire:click="toggleEngine('{{ $row->id }}')"
                                class="text-gray-400 hover:text-red-600 shrink-0" title="{{ __('Remove') }}">
                                <i class="ri-close-line"></i>
                            </button>
                            </div>

                            {{-- The kit and propeller that go with this engine: the
                                 ones added, then the ones linked to it but not
                                 added yet, one click each. --}}
                            @if ($row->accessories || $row->suggestions->isNotEmpty())
                                <div class="w-full pl-7 space-y-1.5">
                                    @foreach ($row->accessories as $acc)
                                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 rounded-md bg-white border border-gray-200 px-2.5 py-1.5"
                                            wire:key="acc-{{ $acc->key }}">
                                            <i class="{{ $acc->icon }} text-gray-400 shrink-0"></i>
                                            <div class="flex-1 min-w-[10rem]">
                                                <span class="block text-[11px] font-semibold uppercase tracking-wide text-gray-400">{{ $acc->kind }}</span>
                                                <span class="block text-xs text-gray-800 break-words">{{ $acc->label }}</span>
                                            </div>
                                            <div class="flex flex-wrap items-center justify-end gap-x-3 gap-y-1.5 ml-auto">
                                                <div class="flex items-center gap-1.5 shrink-0">
                                                    <label class="text-xs text-gray-500">{{ __('Qty') }}</label>
                                                    <input type="number" min="1" max="99" value="{{ $acc->quantity }}"
                                                        wire:change="setAccessoryQty('{{ $acc->key }}', $event.target.value)"
                                                        class="w-14 text-center rounded border-gray-300 text-xs py-1 focus:border-primary-800 focus:ring-primary-800" />
                                                </div>
                                                <div class="flex items-center gap-1 shrink-0">
                                                    <input type="number" min="0" max="100" step="0.5" placeholder="0"
                                                        value="{{ $acc->discount ?: '' }}"
                                                        wire:change="setAccessoryDiscount('{{ $acc->key }}', $event.target.value)"
                                                        title="{{ __('Discount %') }}"
                                                        class="w-14 text-right rounded border-gray-300 text-xs py-1 focus:border-primary-800 focus:ring-primary-800" />
                                                    <span class="text-xs text-gray-400">%</span>
                                                </div>
                                                <div class="w-24 text-right shrink-0">
                                                    <span class="text-sm font-semibold {{ $acc->discount > 0 ? 'text-orange-600' : 'text-gray-900' }}">{{ number_format($acc->line, 0, ',', ' ') }} €</span>
                                                </div>
                                                <button type="button" wire:click="removeAccessory('{{ $acc->key }}')"
                                                    class="text-gray-400 hover:text-red-600 shrink-0" title="{{ __('Remove') }}">
                                                    <i class="ri-close-line"></i>
                                                </button>
                                            </div>
                                        </div>
                                    @endforeach

                                    @if ($row->suggestions->isNotEmpty())
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span class="text-[11px] text-gray-500 mr-0.5">{{ __('Suggested') }}:</span>
                                            @foreach ($row->suggestions as $sug)
                                                <button type="button" wire:click="addAccessory('{{ $row->id }}', '{{ $sug->id }}')"
                                                    wire:key="sug-{{ $row->id }}-{{ $sug->id }}"
                                                    title="{{ $sug->label }}"
                                                    class="inline-flex items-center gap-1.5 max-w-full rounded-full border border-dashed border-primary-300 bg-white hover:bg-primary-50 hover:border-primary-800 px-2.5 py-1 text-xs text-primary-900">
                                                    <i class="ri-add-line shrink-0"></i>
                                                    <i class="{{ $sug->icon }} shrink-0 text-primary-700"></i>
                                                    <span class="truncate max-w-[14rem] sm:max-w-[20rem]">{{ $sug->label }}</span>
                                                    <span class="shrink-0 font-semibold">{{ number_format($sug->price, 0, ',', ' ') }} €</span>
                                                </button>
                                            @endforeach
                                            @if ($row->suggestions->count() > 1)
                                                <button type="button" wire:click="addAllAccessories('{{ $row->id }}')"
                                                    class="text-xs font-medium text-primary-800 hover:underline px-1">
                                                    {{ __('Add all') }}
                                                </button>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($this->engines->isEmpty())
                <p class="text-sm text-gray-500 italic">
                    {{ __("No engines match this variant's HP. Adjust the variant or") }}
                    <a href="{{ route('engines.create') }}" class="text-primary-800 hover:underline">{{ __('add an engine') }}</a>.
                </p>
            @else
                @php
                    // Pre-shape the engines into a plain JSON-ready array so
                    // the Alpine search filter can run client-side without
                    // hitting Livewire on every keystroke.
                    $engineList = $this->engines->map(fn ($e) => [
                        'id'    => $e->id,
                        'brand' => $e->brand,
                        'code'  => $e->code,
                        'hp'    => $e->horsepower,
                        'fuel'  => $e->fuel,
                        'price' => (float) $e->price,
                        'label' => trim($e->brand . ' ' . $e->code . ($e->horsepower ? ' · ' . (int) $e->horsepower . ' HP' : '')),
                    ])->values()->all();
                @endphp

                <div x-data="engineDropdown(@js($engineList), @js(array_keys($selectedEngines)))" class="relative">
                    <button type="button" @click="open = !open"
                        class="w-full flex items-center justify-between gap-3 px-3 py-2.5 rounded-lg border border-gray-200 bg-white hover:border-gray-300 text-left">
                        <span class="flex items-center gap-2 min-w-0">
                            <i class="ri-add-line text-gray-400"></i>
                            <span class="text-sm text-gray-500">{{ __('Add an engine…') }}</span>
                        </span>
                        <i class="ri-arrow-down-s-line text-gray-400" :class="open ? 'rotate-180' : ''"></i>
                    </button>

                    <div x-show="open" x-cloak @click.outside="open = false"
                        class="absolute z-30 left-0 right-0 mt-1 bg-white border border-gray-200 rounded-lg shadow-lg overflow-hidden">
                        <div class="p-2 border-b border-gray-100">
                            <input type="search" x-model="query" x-ref="qbox" placeholder="{{ __('Search by brand or code…') }}"
                                @keydown.escape="open = false"
                                class="w-full px-3 py-1.5 text-sm rounded-md border-gray-200 focus:border-primary-800 focus:ring-primary-800" />
                        </div>
                        {{-- Alpine owns this list. Letting Livewire morph the x-for
                             clones on each re-render left them without their `row`
                             scope, which threw and could swallow the next click. --}}
                        <ul class="max-h-72 overflow-y-auto py-1" wire:ignore>
                            <template x-for="row in filtered" :key="row.id">
                                <li>
                                    <button type="button" @click="toggle(row)"
                                        :class="isSelected(row.id) ? 'bg-primary-50/40' : 'hover:bg-gray-50'"
                                        class="w-full text-left px-3 py-2 flex items-center justify-between gap-3">
                                        <div class="flex items-center gap-2 min-w-0">
                                            <i class="text-base shrink-0"
                                                :class="isSelected(row.id) ? 'ri-checkbox-line text-primary-800' : 'ri-checkbox-blank-line text-gray-300'"></i>
                                            <div class="min-w-0">
                                                <p class="text-sm font-medium text-gray-900 truncate">
                                                    <span x-text="row.brand"></span>
                                                    <span class="text-gray-500 font-mono text-xs" x-text="row.code"></span>
                                                </p>
                                                <p class="text-xs text-gray-500">
                                                    <span x-text="row.hp ? Math.round(row.hp) + ' HP' : ''"></span>
                                                    <template x-if="row.fuel"><span> · <span x-text="row.fuel.charAt(0).toUpperCase() + row.fuel.slice(1)"></span></span></template>
                                                </p>
                                            </div>
                                        </div>
                                        <span class="text-sm font-semibold text-gray-900 shrink-0"
                                            x-text="row.price.toLocaleString('fr-FR') + ' €'"></span>
                                    </button>
                                </li>
                            </template>
                            <template x-if="filtered.length === 0">
                                <li class="px-3 py-4 text-center text-sm text-gray-500 italic">{{ __('No engines match.') }}</li>
                            </template>
                        </ul>
                        <div class="p-2 border-t border-gray-100">
                            <p class="text-[11px] text-gray-500 text-center">
                                {{ __('Twin or triple installation? Set the quantity on the engine line.') }}
                            </p>
                        </div>
                    </div>
                </div>
            @endif
        </div>

        {{-- Step 5c: Accessories — third-party add-ons (GPS, audio, fishing
             gear) from the dealer's accessories catalogue, tied to no boat or
             engine. Their own block on the quote and the PDF. --}}
        <div class="rounded-2xl border border-gray-200 p-5 {{ $ready ? $cardEnabled : $cardDisabled }}">
            <div class="flex items-center justify-between mb-3">
                <h3 class="font-semibold text-gray-900 flex items-center gap-2">
                    <span class="w-6 h-6 rounded-full {{ $ready ? $stepActive : $stepInactive }} text-xs font-bold flex items-center justify-center">
                        <i class="ri-shopping-bag-3-line text-xs"></i>
                    </span>
                    {{ __('Accessories') }}
                    @php $extraUnits = collect($selectedExtras)->sum(); @endphp
                    @if ($extraUnits > 0)
                        <span class="text-xs text-gray-400 font-normal ml-1">{{ $extraUnits }} {{ __('selected') }}</span>
                    @endif
                </h3>
                <a href="{{ route('accessories.index') }}" target="_blank" class="text-xs text-primary-800 hover:underline">
                    <i class="ri-external-link-line"></i> {{ __('Manage accessories') }}
                </a>
            </div>

            @if ($this->selectedExtraRows->isNotEmpty())
                <div class="mb-3 space-y-2">
                    @foreach ($this->selectedExtraRows as $row)
                        @php $sym = $row->currency === 'USD' ? '$' : '€'; @endphp
                        <div class="flex flex-wrap items-center gap-3 px-3 py-2 rounded-lg border border-primary-200 bg-primary-50/40" wire:key="extra-{{ $row->id }}">
                            <i class="ri-shopping-bag-3-line text-primary-800 shrink-0"></i>
                            <div class="flex-1 min-w-0">
                                <p class="text-sm font-medium text-gray-900 break-words">{{ $row->label }}</p>
                                @if ($row->brand)<p class="text-xs text-gray-500">{{ $row->brand }}</p>@endif
                            </div>
                            <div class="flex w-full sm:w-auto flex-wrap items-center justify-end gap-x-3 gap-y-2">
                                <div class="flex items-center gap-1.5 shrink-0">
                                    <label class="text-xs text-gray-500">{{ __('Qty') }}</label>
                                    <input type="number" min="1" max="99" value="{{ $row->quantity }}"
                                        wire:change="setExtraQty('{{ $row->id }}', $event.target.value)"
                                        class="w-16 text-center rounded border-gray-300 text-sm py-1 focus:border-primary-800 focus:ring-primary-800" />
                                </div>
                                <div class="flex items-center gap-1 shrink-0">
                                    <input type="number" min="0" max="100" step="0.5" placeholder="0"
                                        value="{{ $row->discount ?: '' }}"
                                        wire:change="setExtraDiscount('{{ $row->id }}', $event.target.value)"
                                        title="{{ __('Discount %') }}"
                                        class="w-16 text-right rounded border-gray-300 text-sm py-1 focus:border-primary-800 focus:ring-primary-800" />
                                    <span class="text-xs text-gray-400">%</span>
                                </div>
                                <div class="w-24 sm:w-28 text-right shrink-0">
                                    <span class="text-sm font-semibold {{ $row->discount > 0 ? 'text-orange-600' : 'text-gray-900' }}">{{ number_format($row->line, 0, ',', ' ') }} {{ $sym }}</span>
                                    @if ($row->discount > 0)
                                        <div class="text-[10px] text-gray-400 line-through">{{ number_format($row->price * $row->quantity, 0, ',', ' ') }} {{ $sym }}</div>
                                    @endif
                                </div>
                                <button type="button" wire:click="toggleExtra('{{ $row->id }}')"
                                    class="text-gray-400 hover:text-red-600 shrink-0" title="{{ __('Remove') }}">
                                    <i class="ri-close-line"></i>
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($this->accessoryCatalogue->isEmpty())
                <p class="text-sm text-gray-500">
                    {{ __('No accessories in your catalogue yet.') }}
                    <a href="{{ route('accessories.create') }}" target="_blank" class="text-primary-800 hover:underline">{{ __('Add an accessory') }}</a>.
                </p>
            @else
                @php
                    $extraList = $this->accessoryCatalogue->map(fn ($a) => [
                        'id'    => (string) $a->_id,
                        'label' => (string) $a->label,
                        'price' => (float) $a->price,
                        'sym'   => ($a->currency ?: 'EUR') === 'USD' ? '$' : '€',
                    ])->values()->all();
                @endphp
                <div x-data="engineDropdown(@js($extraList), @js(array_keys($selectedExtras)), 'selectedExtras', 'toggleExtra')" class="relative">
                    <button type="button" @click="open = !open"
                        class="w-full flex items-center justify-between gap-3 px-3 py-2.5 rounded-lg border border-gray-200 bg-white hover:border-gray-300 text-left">
                        <span class="flex items-center gap-2 min-w-0">
                            <i class="ri-add-line text-gray-400"></i>
                            <span class="text-sm text-gray-500">{{ __('Add an accessory…') }}</span>
                        </span>
                        <i class="ri-arrow-down-s-line text-gray-400" :class="open ? 'rotate-180' : ''"></i>
                    </button>

                    <div x-show="open" x-cloak @click.outside="open = false"
                        class="absolute z-30 left-0 right-0 mt-1 bg-white border border-gray-200 rounded-lg shadow-lg overflow-hidden">
                        <div class="p-2 border-b border-gray-100">
                            <input type="search" x-model="query" placeholder="{{ __('Search by name…') }}"
                                @keydown.escape="open = false"
                                class="w-full px-3 py-1.5 text-sm rounded-md border-gray-200 focus:border-primary-800 focus:ring-primary-800" />
                        </div>
                        {{-- wire:ignore'd like the engine list: Alpine owns it. --}}
                        <ul class="max-h-72 overflow-y-auto py-1" wire:ignore>
                            <template x-for="row in filtered" :key="row.id">
                                <li>
                                    <button type="button" @click="toggle(row)"
                                        :class="isSelected(row.id) ? 'bg-primary-50/40' : 'hover:bg-gray-50'"
                                        class="w-full text-left px-3 py-2 flex items-center justify-between gap-3">
                                        <span class="flex items-center gap-2 min-w-0">
                                            <i class="text-base shrink-0"
                                                :class="isSelected(row.id) ? 'ri-checkbox-line text-primary-800' : 'ri-checkbox-blank-line text-gray-300'"></i>
                                            <span class="text-sm font-medium text-gray-900 truncate" x-text="row.label"></span>
                                        </span>
                                        <span class="text-sm font-semibold text-gray-900 shrink-0"
                                            x-text="row.price.toLocaleString('fr-FR') + ' ' + row.sym"></span>
                                    </button>
                                </li>
                            </template>
                            <template x-if="filtered.length === 0">
                                <li class="px-3 py-4 text-center text-sm text-gray-500 italic">{{ __('No accessory matches.') }}</li>
                            </template>
                        </ul>
                    </div>
                </div>
            @endif
        </div>

        @endif  {{-- /engines + accessories (boat or engine quote) --}}

        {{-- Step 6: Custom items — available in every quote type (labour, fees…). --}}
        <div class="rounded-2xl border border-gray-200 p-5 {{ $ready ? $cardEnabled : $cardDisabled }}">
            <div class="flex items-center justify-between mb-3">
                <h3 class="font-semibold text-gray-900 flex items-center gap-2">
                    <span class="w-6 h-6 rounded-full {{ $ready ? $stepActive : $stepInactive }} text-xs font-bold flex items-center justify-center">6</span>
                    {{ __('Custom line items') }}
                </h3>
                @if ($ready)
                    <button type="button" wire:click="addCustomItem"
                        class="text-sm font-medium text-primary-800 hover:text-primary-900">
                        <i class="ri-add-line"></i> {{ __('Add line item') }}
                    </button>
                @endif
            </div>

            @if (! $ready)
                <p class="text-sm text-gray-400">{{ __('Make your selection first.') }}</p>
            @elseif (empty($custom_items))
                <p class="text-sm text-gray-500 text-center py-3">{{ __('Add transport, preparation, admin fees, etc.') }}</p>
            @else
                {{-- Column captions only once the row is laid out in columns;
                     below sm the inputs stack and carry their own placeholders. --}}
                <div class="hidden sm:grid grid-cols-12 gap-2 text-xs text-gray-500 px-1 mb-1">
                    <div class="col-span-5">{{ __('Description') }}</div>
                    <div class="col-span-3 text-right">{{ __('Amount HT') }}</div>
                    <div class="col-span-2 text-right">{{ __('Disc %') }}</div>
                    <div class="col-span-1 text-right">{{ __('Cost') }}</div>
                    <div class="col-span-1"></div>
                </div>
                <div class="space-y-2">
                    @foreach ($custom_items as $i => $ci)
                        <div class="grid grid-cols-2 sm:grid-cols-12 gap-2 items-start" wire:key="ci-{{ $i }}">
                            <input type="text" placeholder="{{ __('Transport & preparation') }}" wire:model.live.debounce.500ms="custom_items.{{ $i }}.label"
                                class="col-span-2 sm:col-span-5 rounded border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800" />
                            <input type="number" step="0.01" placeholder="0.00" wire:model.live.debounce.300ms="custom_items.{{ $i }}.amount"
                                class="col-span-1 sm:col-span-3 rounded border-gray-300 text-sm text-right focus:border-primary-800 focus:ring-primary-800" />
                            <input type="number" min="0" max="100" step="0.5" placeholder="0" wire:model.live.debounce.300ms="custom_items.{{ $i }}.discount_pct"
                                class="col-span-1 sm:col-span-2 rounded border-gray-300 text-sm text-right focus:border-primary-800 focus:ring-primary-800" />
                            <input type="number" step="0.01" placeholder="—" wire:model.live.debounce.300ms="custom_items.{{ $i }}.cost"
                                class="col-span-1 sm:col-span-1 rounded border-gray-300 text-sm text-right focus:border-primary-800 focus:ring-primary-800" />
                            <button type="button" wire:click="removeCustomItem({{ $i }})"
                                class="col-span-1 sm:col-span-1 text-red-500 hover:text-red-700 text-center">
                                <i class="ri-delete-bin-line"></i>
                            </button>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        @if ($isBoat || $isEngine)
        {{-- Step 7: Trade-in — shown outright; a trade-in is part of the deal
             being discussed, not a concession held back. (Not on spare-parts quotes.) --}}
        <div class="rounded-2xl border border-gray-200 p-5 {{ $ready ? $cardEnabled : $cardDisabled }}">
            <div class="flex items-center gap-3 mb-3">
                <span class="w-6 h-6 rounded-full {{ $ready ? $stepActive : $stepInactive }} text-xs font-bold flex items-center justify-center">7</span>
                <h3 class="font-semibold text-gray-900">{{ __('Trade-in') }} <span class="text-xs text-gray-400 font-normal">{{ __('Optional') }}</span></h3>
                <label class="ml-auto inline-flex items-center gap-2 text-sm">
                    <input type="checkbox" wire:model.live="hasTradeIn" @disabled(! $ready) class="rounded text-primary-800 focus:ring-primary-800" />
                    {{ __('Include a trade-in') }}
                </label>
            </div>
            @if ($hasTradeIn && $ready)
                <div class="space-y-3">
                    <div class="flex items-center gap-3">
                        <label class="text-sm text-gray-700 w-28 shrink-0">{{ __('Trade-in name') }}</label>
                        <input type="text"
                            wire:model.live.debounce.500ms="trade_in_label"
                            class="flex-1 max-w-md rounded border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800" />
                    </div>
                    <div class="flex items-center gap-3">
                        <label class="text-sm text-gray-700 w-28 shrink-0">{{ __('Trade-in value') }}</label>
                        <span class="text-sm text-gray-500">€</span>
                        <input type="number" step="0.01" min="0" placeholder="0.00"
                            wire:model.live.debounce.300ms="trade_in_value"
                            class="flex-1 max-w-xs rounded border-gray-300 text-sm text-right focus:border-primary-800 focus:ring-primary-800" />
                        <span class="text-xs text-gray-500">{{ __('deducted from total') }}</span>
                    </div>
                </div>
            @endif
        </div>
        @endif  {{-- /trade-in (boat or engine quote) --}}

        {{-- Discounts sit behind "More options", collapsed by default: the
             dealer often has the buyer beside them, and showing what can be
             knocked off before any negotiation gives away ground for free.
             Auto-opened when the quote already carries a discount so an
             existing one can never hide off-screen. --}}
        @php
            $discountsInUse = ((float) ($boat_discount_pct ?: 0) > 0)
                || ((float) ($options_discount_pct ?: 0) > 0)
                || ((float) ($global_discount_pct ?: 0) > 0)
                || ((float) ($engines_discount_pct ?: 0) > 0)
                || ((float) ($boat_discount_amount ?: 0) > 0)
                || ((float) ($options_discount_amount ?: 0) > 0)
                || ((float) ($global_discount_amount ?: 0) > 0)
                || ((float) ($engines_discount_amount ?: 0) > 0);
        @endphp
        {{-- Inline rather than @push: a stack pushed from inside a Livewire
             component isn't re-emitted on subsequent updates, and the bundle
             carries no hover: variants to use instead. --}}
        <style>.nq-more-toggle:not(:disabled):hover { background-color: #f9fafb; }</style>
        <div x-data="{ open: @js($discountsInUse) }">
            <button type="button" x-on:click="open = ! open" @disabled(! $ready)
                class="nq-more-toggle w-full flex items-center gap-2 rounded-2xl border border-gray-200 px-5 py-3 text-sm font-medium text-gray-700 transition bg-white"
                @if (! $ready) style="opacity:.6;cursor:not-allowed" @endif>
                <i class="ri-price-tag-3-line text-gray-400"></i>
                <span>{{ __('More options') }}</span>
                <span class="text-xs text-gray-400">{{ __('discounts') }}</span>
                @if ($discountsInUse)
                    <span class="text-xs px-2 py-1 rounded bg-amber-50 text-amber-700">{{ __('in use') }}</span>
                @endif
                <i class="ri-arrow-down-s-line ml-auto text-gray-400 transition-transform" x-bind:style="open ? 'transform: rotate(180deg)' : ''"></i>
            </button>

            {{-- x-show, not @if: the inputs must stay in the DOM so Livewire
                 keeps their state while the panel is closed. Inline
                 display:none because the bundle has no [x-cloak] rule. --}}
            <div x-show="open" x-cloak style="display:none" class="mt-4">
        {{-- Step 8: Discounts (boat / options / engines / global). Block
             discounts are boat-only; engine & spare-parts quotes use per-line
             and the global discount. --}}
        <div class="rounded-2xl border border-gray-200 p-5 {{ $ready ? $cardEnabled : $cardDisabled }}">
            <h3 class="font-semibold text-gray-900 mb-3 flex items-center gap-2">
                <span class="w-6 h-6 rounded-full {{ $ready ? $stepActive : $stepInactive }} text-xs font-bold flex items-center justify-center">8</span>
                {{ __('Discounts') }}
            </h3>
            <div class="space-y-3">
                @if ($isBoat)
                <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                    <label class="w-full sm:w-auto sm:flex-1 min-w-0 text-sm text-gray-700 break-words">{{ __('Boat discount') }} <span class="text-xs text-gray-400">{{ __('(applies to base price only)') }}</span></label>
                    {{-- % / EUR switch: dealers negotiate both ways ("10% off"
                         vs "5000 EUR off"). Switching mode swaps which input is
                         live; the calculator converts a euro entry into the
                         equivalent percentage of whatever it discounts. --}}
                    <div class="inline-flex rounded overflow-hidden border border-gray-300">
                        <button type="button" wire:click="$set('boat_discount_mode', 'pct')" @disabled(! $ready)
                            class="px-2 py-1 text-xs font-semibold {{ $boat_discount_mode === 'pct' ? 'bg-primary-800 text-white' : 'bg-white text-gray-600 hover:bg-gray-100' }}">%</button>
                        <button type="button" wire:click="$set('boat_discount_mode', 'eur')" @disabled(! $ready)
                            class="px-2 py-1 text-xs font-semibold {{ $boat_discount_mode === 'eur' ? 'bg-primary-800 text-white' : 'bg-white text-gray-600 hover:bg-gray-100' }}">€</button>
                    </div>
                    @if ($boat_discount_mode === 'eur')
                        <input type="number" min="0" step="50" wire:model.live.debounce.300ms="boat_discount_amount" @disabled(! $ready)
                            class="w-24 text-right rounded border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800 disabled:bg-gray-100" />
                        <span class="text-sm text-gray-500 w-3">€</span>
                    @else
                        <input type="number" min="0" max="100" step="0.5" wire:model.live.debounce.300ms="boat_discount_pct" @disabled(! $ready)
                            class="w-24 text-right rounded border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800 disabled:bg-gray-100" />
                        <span class="text-sm text-gray-500 w-3">%</span>
                    @endif
                    <span class="flex-1 sm:flex-none sm:w-28 text-sm text-red-600 font-medium text-right">
                        @if ($t && ($t['boat_discount_amount'] ?? 0) > 0)
                            -{{ number_format($discShown('boat'), 0, ',', ' ') }} €
                            @if ($boat_discount_mode === 'eur' && ($t['boat_discount_pct'] ?? 0) > 0)
                                <span class="block text-xs text-gray-400">{{ trim($discRate($t['boat_discount_pct'])) }}</span>
                            @endif
                        @else — @endif
                    </span>
                </div>
                <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                    <label class="w-full sm:w-auto sm:flex-1 min-w-0 text-sm text-gray-700 break-words">{{ __('Options discount') }} <span class="text-xs text-gray-400">{{ __('(across all options)') }}</span></label>
                    {{-- % / EUR switch: dealers negotiate both ways ("10% off"
                         vs "5000 EUR off"). Switching mode swaps which input is
                         live; the calculator converts a euro entry into the
                         equivalent percentage of whatever it discounts. --}}
                    <div class="inline-flex rounded overflow-hidden border border-gray-300">
                        <button type="button" wire:click="$set('options_discount_mode', 'pct')" @disabled(! $ready)
                            class="px-2 py-1 text-xs font-semibold {{ $options_discount_mode === 'pct' ? 'bg-primary-800 text-white' : 'bg-white text-gray-600 hover:bg-gray-100' }}">%</button>
                        <button type="button" wire:click="$set('options_discount_mode', 'eur')" @disabled(! $ready)
                            class="px-2 py-1 text-xs font-semibold {{ $options_discount_mode === 'eur' ? 'bg-primary-800 text-white' : 'bg-white text-gray-600 hover:bg-gray-100' }}">€</button>
                    </div>
                    @if ($options_discount_mode === 'eur')
                        <input type="number" min="0" step="50" wire:model.live.debounce.300ms="options_discount_amount" @disabled(! $ready)
                            class="w-24 text-right rounded border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800 disabled:bg-gray-100" />
                        <span class="text-sm text-gray-500 w-3">€</span>
                    @else
                        <input type="number" min="0" max="100" step="0.5" wire:model.live.debounce.300ms="options_discount_pct" @disabled(! $ready)
                            class="w-24 text-right rounded border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800 disabled:bg-gray-100" />
                        <span class="text-sm text-gray-500 w-3">%</span>
                    @endif
                    <span class="flex-1 sm:flex-none sm:w-28 text-sm text-red-600 font-medium text-right">
                        @if ($t && ($t['options_discount_amount'] ?? 0) > 0)
                            -{{ number_format($discShown('options'), 0, ',', ' ') }} €
                            @if ($options_discount_mode === 'eur' && ($t['options_discount_pct'] ?? 0) > 0)
                                <span class="block text-xs text-gray-400">{{ trim($discRate($t['options_discount_pct'])) }}</span>
                            @endif
                        @else — @endif
                    </span>
                </div>
                <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                    <label class="w-full sm:w-auto sm:flex-1 min-w-0 text-sm text-gray-700 break-words">{{ __('Engines discount') }} <span class="text-xs text-gray-400">{{ __('(across all engines)') }}</span></label>
                    {{-- % / EUR switch: dealers negotiate both ways ("10% off"
                         vs "5000 EUR off"). Switching mode swaps which input is
                         live; the calculator converts a euro entry into the
                         equivalent percentage of whatever it discounts. --}}
                    <div class="inline-flex rounded overflow-hidden border border-gray-300">
                        <button type="button" wire:click="$set('engines_discount_mode', 'pct')" @disabled(! $ready)
                            class="px-2 py-1 text-xs font-semibold {{ $engines_discount_mode === 'pct' ? 'bg-primary-800 text-white' : 'bg-white text-gray-600 hover:bg-gray-100' }}">%</button>
                        <button type="button" wire:click="$set('engines_discount_mode', 'eur')" @disabled(! $ready)
                            class="px-2 py-1 text-xs font-semibold {{ $engines_discount_mode === 'eur' ? 'bg-primary-800 text-white' : 'bg-white text-gray-600 hover:bg-gray-100' }}">€</button>
                    </div>
                    @if ($engines_discount_mode === 'eur')
                        <input type="number" min="0" step="50" wire:model.live.debounce.300ms="engines_discount_amount" @disabled(! $ready)
                            class="w-24 text-right rounded border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800 disabled:bg-gray-100" />
                        <span class="text-sm text-gray-500 w-3">€</span>
                    @else
                        <input type="number" min="0" max="100" step="0.5" wire:model.live.debounce.300ms="engines_discount_pct" @disabled(! $ready)
                            class="w-24 text-right rounded border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800 disabled:bg-gray-100" />
                        <span class="text-sm text-gray-500 w-3">%</span>
                    @endif
                    <span class="flex-1 sm:flex-none sm:w-28 text-sm text-red-600 font-medium text-right">
                        @if ($t && ($t['engines_discount_amount'] ?? 0) > 0)
                            -{{ number_format($discShown('engines'), 0, ',', ' ') }} €
                            @if ($engines_discount_mode === 'eur' && ($t['engines_discount_pct'] ?? 0) > 0)
                                <span class="block text-xs text-gray-400">{{ trim($discRate($t['engines_discount_pct'])) }}</span>
                            @endif
                        @else — @endif
                    </span>
                </div>
                @endif  {{-- /boat-only block discounts (boat / options / engines) --}}
                <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                    <label class="w-full sm:w-auto sm:flex-1 min-w-0 text-sm text-gray-700 break-words">{{ __('Global discount') }} <span class="text-xs text-gray-400">{{ __('(applies to the entire quote)') }}</span></label>
                    {{-- % / EUR switch: dealers negotiate both ways ("10% off"
                         vs "5000 EUR off"). Switching mode swaps which input is
                         live; the calculator converts a euro entry into the
                         equivalent percentage of whatever it discounts. --}}
                    <div class="inline-flex rounded overflow-hidden border border-gray-300">
                        <button type="button" wire:click="$set('global_discount_mode', 'pct')" @disabled(! $ready)
                            class="px-2 py-1 text-xs font-semibold {{ $global_discount_mode === 'pct' ? 'bg-primary-800 text-white' : 'bg-white text-gray-600 hover:bg-gray-100' }}">%</button>
                        <button type="button" wire:click="$set('global_discount_mode', 'eur')" @disabled(! $ready)
                            class="px-2 py-1 text-xs font-semibold {{ $global_discount_mode === 'eur' ? 'bg-primary-800 text-white' : 'bg-white text-gray-600 hover:bg-gray-100' }}">€</button>
                    </div>
                    @if ($global_discount_mode === 'eur')
                        <input type="number" min="0" step="50" wire:model.live.debounce.300ms="global_discount_amount" @disabled(! $ready)
                            class="w-24 text-right rounded border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800 disabled:bg-gray-100" />
                        <span class="text-sm text-gray-500 w-3">€</span>
                    @else
                        <input type="number" min="0" max="100" step="0.5" wire:model.live.debounce.300ms="global_discount_pct" @disabled(! $ready)
                            class="w-24 text-right rounded border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800 disabled:bg-gray-100" />
                        <span class="text-sm text-gray-500 w-3">%</span>
                    @endif
                    <span class="flex-1 sm:flex-none sm:w-28 text-sm text-red-600 font-medium text-right">
                        @if ($t && ($t['global_discount_amount'] ?? 0) > 0)
                            -{{ number_format($discShown('global'), 0, ',', ' ') }} €
                            @if ($global_discount_mode === 'eur' && ($t['global_discount_pct'] ?? 0) > 0)
                                <span class="block text-xs text-gray-400">{{ trim($discRate($t['global_discount_pct'])) }}</span>
                            @endif
                        @else — @endif
                    </span>
                </div>
            </div>
        </div>
            </div>
        </div>

        {{-- Step 9: Quote settings + internal notes --}}
        <div class="rounded-2xl border border-gray-200 p-5 {{ $ready ? $cardEnabled : $cardDisabled }}">
            <h3 class="font-semibold text-gray-900 mb-3 flex items-center gap-2">
                <span class="w-6 h-6 rounded-full {{ $ready ? $stepActive : $stepInactive }} text-xs font-bold flex items-center justify-center">9</span>
                {{ __('Quote settings') }}
            </h3>
            {{-- No manual USD→EUR field: the rate is fetched live from the ECB
                 feed in totals() whenever a non-EUR price is involved, and
                 frozen onto the quote when it's saved. --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('VAT rate %') }}</label>
                    <input type="number" step="0.1" wire:model.live.debounce.300ms="vat_rate" @disabled(! $ready)
                        class="w-full rounded border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800 disabled:bg-gray-100" />
                    <label class="mt-2 flex items-start gap-2 cursor-pointer text-[11px] text-gray-600 leading-tight">
                        <input type="checkbox" wire:model.live="per_option_vat" @disabled(! $ready)
                            class="mt-0.5 rounded border-gray-300 text-primary-800 focus:ring-primary-800" />
                        <span>
                            {{ __('Apply per-option VAT separately') }}
                            <span class="block text-[10px] text-gray-400 mt-0.5">{{ __("When on, each option's own VAT rate (from import) is used instead of this one.") }}</span>
                        </span>
                    </label>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('Display mode') }}</label>
                    <select wire:model.live="display_mode" @disabled(! $ready)
                        class="w-full rounded border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800 disabled:bg-gray-100">
                        <option value="TTC">{{ __('TTC (incl. VAT)') }}</option>
                        <option value="HT">{{ __('HT (excl. VAT)') }}</option>
                    </select>
                    <span class="block text-[10px] text-gray-400 mt-1">
                        {{ __('Sets whether the price columns on the PDF print excl. or incl. VAT. The totals box always shows both.') }}
                    </span>
                </div>
            </div>
            {{-- Validity — printed on the PDF. 30 days by default; a custom
                 date can't be in the past (min below, re-checked on save). --}}
            <div class="mt-5 pt-4 border-t border-gray-100">
                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 mb-3">
                    {{ __('Quote valid until') }}
                    <span class="text-gray-400 normal-case font-normal">— {{ __('printed on the PDF') }}</span>
                </p>
                <div class="flex flex-wrap items-center gap-3">
                    <div class="inline-flex rounded-lg border border-gray-200 bg-gray-50 p-0.5 text-sm">
                        <button type="button" wire:click="$set('validity_mode', 'default')" @disabled(! $ready)
                            class="px-3 py-1.5 rounded-md font-medium {{ $validity_mode === 'default' ? 'bg-white shadow-sm text-primary-800' : 'text-gray-600 hover:text-gray-900' }}">
                            {{ __('30 days') }}
                        </button>
                        <button type="button" wire:click="$set('validity_mode', 'custom')" @disabled(! $ready)
                            class="px-3 py-1.5 rounded-md font-medium {{ $validity_mode === 'custom' ? 'bg-white shadow-sm text-primary-800' : 'text-gray-600 hover:text-gray-900' }}">
                            {{ __('Choose a date') }}
                        </button>
                    </div>
                    @if ($validity_mode === 'custom')
                        <input type="date" wire:model.live="valid_until" min="{{ now()->format('Y-m-d') }}" @disabled(! $ready)
                            class="rounded border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800 disabled:bg-gray-100" />
                    @else
                        <span class="text-sm text-gray-700">
                            <i class="ri-calendar-line text-gray-400"></i>
                            {{ __('Until :date', ['date' => \Carbon\Carbon::parse($valid_until)->format('d/m/Y')]) }}
                        </span>
                    @endif
                </div>
                @error('valid_until') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
            </div>

            {{-- Terms & conditions — printed on the PDF. Leave a field blank
                 to fall back to the system default for that line. --}}
            <div class="mt-5 pt-4 border-t border-gray-100">
                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 mb-3">
                    {{ __('Terms & conditions') }}
                    <span class="text-gray-400 normal-case font-normal">— {{ __('printed on the PDF') }}</span>
                </p>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('Payment') }}</label>
                        <input type="text" wire:model.live.debounce.500ms="terms_payment" @disabled(! $ready)
                            class="w-full rounded border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800 disabled:bg-gray-100" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('Delivery') }}</label>
                        <input type="text" wire:model.live.debounce.500ms="terms_delivery" @disabled(! $ready)
                            class="w-full rounded border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800 disabled:bg-gray-100" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('Warranty') }}</label>
                        <input type="text" wire:model.live.debounce.500ms="terms_warranty" @disabled(! $ready)
                            class="w-full rounded border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800 disabled:bg-gray-100" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('Notes') }}</label>
                        <input type="text" wire:model.live.debounce.500ms="terms_notes" @disabled(! $ready)
                            class="w-full rounded border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800 disabled:bg-gray-100" />
                    </div>
                </div>
            </div>

            <div class="mt-5 pt-4 border-t border-gray-100">
                <label class="text-xs font-medium text-gray-700 mb-1 flex items-center gap-2">
                    {{ __('Internal notes') }}
                    <span class="text-xs px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 border border-amber-200">
                        <i class="ri-lock-2-line"></i> {{ __('Never in PDF') }}
                    </span>
                </label>
                <textarea wire:model.live.debounce.500ms="internal_notes" rows="2" @disabled(! $ready)
                    class="w-full rounded border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800 disabled:bg-gray-100"></textarea>
            </div>
        </div>
    </div>

    {{-- RIGHT: live financial summary (§8.3)

         Below xl the page is a single column, so this panel would sit under
         nine cards of inputs — the running total would be off-screen for the
         whole time it is being changed, which is the one thing the builder
         exists to show. On a tablet and phone it becomes a bar pinned to the
         bottom of the viewport showing net payable, tapped to open the full
         panel. From xl it is the sticky side column it has always been. --}}
    <div class="xl:col-span-1" x-data="{ open: false }">
        {{-- Sticky on this wrapper, not on the panel inside it: sticky only
             moves within its parent, and the panel's parent was this wrapper,
             exactly as tall as the panel — so it never stuck. This wrapper's
             parent is the full-height grid column. --}}
        <div class="fixed bottom-0 right-0 left-0 z-20 xl:sticky xl:top-20 xl:z-auto">

            {{-- Collapsed bar — below xl only. --}}
            <button type="button" x-on:click="open = ! open"
                class="xl:hidden w-full flex items-center justify-between gap-3 bg-primary-900 text-white px-4 py-3 border-t border-primary-800 shadow-lg">
                <span class="text-xs uppercase tracking-wide text-white/70">{{ __('Net payable') }}</span>
                <span class="flex items-center gap-2">
                    <span class="text-lg font-bold">
                        {{ $t ? number_format($t['net_payable'], 2, ',', ' ') . ' €' : '—' }}
                    </span>
                    <i class="ri-arrow-up-s-line transition-transform" x-bind:class="open && 'rotate-180'"></i>
                </span>
            </button>

            {{-- The panel itself. Scrolls within the sheet on small screens so
                 a long summary can never push its own total out of reach. --}}
            <div x-bind:class="open ? 'block' : 'hidden xl:block'"
                class="bg-white border border-gray-200 max-h-[75vh] overflow-y-auto
                       xl:max-h-[calc(100vh-6rem)] xl:rounded-2xl">
            <div class="px-5 py-4 bg-primary-900 text-white">
                <div class="flex items-center justify-between">
                    <div>
                        <h3 class="font-semibold">{{ __('Summary') }}</h3>
                        <p class="text-xs text-white/70">{{ __('Live totals · updates as you edit') }}</p>
                    </div>
                    {{-- Vendor / Client view toggle --}}
                    <div class="inline-flex items-center bg-white/10 rounded-lg p-0.5 text-xs">
                        <button type="button" wire:click="$set('view_mode', 'vendor')"
                            class="px-3 py-1 rounded-md font-semibold transition {{ $view_mode === 'vendor' ? 'bg-white text-primary-900' : 'text-white/80 hover:text-white' }}">
                            {{ __('Vendor') }}
                        </button>
                        <button type="button" wire:click="$set('view_mode', 'client')"
                            class="px-3 py-1 rounded-md font-semibold transition {{ $view_mode === 'client' ? 'bg-white text-primary-900' : 'text-white/80 hover:text-white' }}">
                            {{ __('Client') }}
                        </button>
                    </div>
                </div>
            </div>

            @if (! $t)
                <div class="p-8 text-center text-sm text-gray-500">
                    <i class="ri-sailboat-line text-4xl text-gray-300 mb-3 block"></i>
                    @if ($isEngine)
                        {{ __('Add an engine to see totals.') }}
                    @elseif ($isSpare)
                        {{ __('Pick a boat model and its spare parts to see totals.') }}
                    @else
                        {{ __('Select a boat variant to see totals.') }}
                    @endif
                </div>
            @else
                @php
                    // The Display mode selector in step 9 drives what this panel
                    // shows. Previously it only affected the PDF, so flipping it
                    // changed nothing on screen and read as a dead control — and
                    // because every figure here was excl. VAT, editing the VAT
                    // rate appeared to do nothing too. $d() scales an excl.-VAT
                    // figure by the rate that actually applies to it: a line's
                    // own rate when per-option VAT is on, the quote rate
                    // otherwise. In HT mode it is a no-op.
                    // $showTtc / $qVat / $d come from the view header.
                    // Blocks of option/engine rows are summed at each row's own
                    // rate rather than a blended average, so mixed-VAT quotes
                    // still add up to the TTC total at the bottom.
                    $dRows = fn ($rows, $col) => collect($rows)->sum(fn ($r) => $d($r[$col] ?? 0, $r['line_vat_rate'] ?? null));
                    // Same rule as the PDF: a euro-entered discount shows the
                    // amount alone, and a percentage one is trimmed — a derived
                    // rate prints as 5.5555555555556% raw.
                    $discSuffix = function (string $key) use ($t) {
                        if (($t[$key . '_discount_mode'] ?? 'pct') === 'eur') {
                            return '';
                        }
                        return ' (' . rtrim(rtrim(number_format((float) ($t[$key . '_discount_pct'] ?? 0), 1), '0'), '.') . '%)';
                    };
                @endphp
                <dl class="p-5 space-y-2 text-sm">
                    <div class="flex justify-between items-center rounded-lg bg-gray-50 px-2 py-1 text-xs">
                        <dt class="text-gray-500">{{ __('Figures below') }}</dt>
                        <dd class="font-semibold text-gray-700">
                            {{ $showTtc ? __('incl. VAT') : __('excl. VAT') }}
                            @if ($showTtc)<span class="text-gray-400 font-normal">({{ $t['vat_rate'] }}%)</span>@endif
                        </dd>
                    </div>
                    {{-- Boat --}}
                    <div class="flex justify-between">
                        <dt class="text-gray-600">{{ $showTtc ? __('Base price (incl. VAT)') : __('Base price (excl. VAT)') }}</dt>
                        <dd class="text-right">
                            <div class="font-medium">{{ number_format($d($t['base_price_gross']), 2, ',', ' ') }} €</div>
                            @if (! empty($t['base_price_currency']) && $t['base_price_currency'] !== 'EUR' && ! empty($t['base_price_original']))
                                <div class="text-[11px] text-gray-500">({{ number_format($t['base_price_original'], 2, ',', ' ') }} {{ $t['base_price_currency'] === 'USD' ? '$' : $t['base_price_currency'] }})</div>
                            @endif
                        </dd>
                    </div>
                    @if ($t['boat_discount_amount'] > 0)
                        <div class="flex justify-between text-red-600 text-xs"><dt>{{ __('Boat discount') }}{{ $discSuffix('boat') }}</dt><dd>-{{ number_format($discShown('boat'), 2, ',', ' ') }} €</dd></div>
                    @endif

                    {{-- Options and engines are both option rows in the maths,
                         but the dealer reads them as different things — so
                         split the summary by source instead of lumping them. --}}
                    @php
                        // Kits and propellers ride in the engine block's amount;
                        // only the engines themselves are counted.
                        $inEngineBlock = fn ($r) => in_array($r['source'] ?? null, ['engine', 'accessory'], true);
                        $isExtra    = fn ($r) => ($r['source'] ?? null) === 'extra';
                        $engineRows = collect($t['options_rows'])->filter($inEngineBlock);
                        $extraRows  = collect($t['options_rows'])->filter($isExtra);
                        $optionOnly = collect($t['options_rows'])->reject($inEngineBlock)->reject($isExtra);
                        $customRows = collect($t['custom_items_rows'] ?? []);
                        $engineQty  = (int) $engineRows->where('source', 'engine')->sum('quantity');

                        // Show each block GROSS with its own discount underneath —
                        // line_after_cat is already net, so quoting that alone hid
                        // the per-line discounts the dealer had just typed in.
                        $optGross   = $dRows($optionOnly, 'line_gross');
                        $optDisc    = $optGross - $dRows($optionOnly, 'line_after_cat');
                        $engGross   = $dRows($engineRows, 'line_gross');
                        $engDisc    = $engGross - $dRows($engineRows, 'line_after_cat');
                        $extGross   = $dRows($extraRows, 'line_gross');
                        $extDisc    = $extGross - $dRows($extraRows, 'line_after_cat');
                        $custGross  = $d($customRows->sum('amount'));
                        $custDisc   = $custGross - $d($customRows->sum('line_after_cat'));

                        $totalDiscount = $discShown('boat')
                            + $optDisc + $engDisc + $extDisc + $custDisc
                            + $discShown('options')
                            + $discShown('engines')
                            + $discShown('global');
                    @endphp
                    <div class="flex justify-between pt-2 border-t border-gray-100"><dt class="text-gray-600">{{ __('Options') }} ({{ $optionOnly->count() }})</dt><dd class="font-medium">{{ number_format($optGross, 2, ',', ' ') }} €</dd></div>
                    @if ($optDisc > 0.005)
                        <div class="flex justify-between text-red-600 text-xs"><dt class="ml-4">{{ __('Discounts on options') }}</dt><dd>-{{ number_format($optDisc, 2, ',', ' ') }} €</dd></div>
                    @endif

                    @if ($engineRows->isNotEmpty())
                        <div class="flex justify-between"><dt class="text-gray-600">{{ __('Engines') }} ({{ $engineQty }})</dt><dd class="font-medium">{{ number_format($engGross, 2, ',', ' ') }} €</dd></div>
                        @if ($engDisc > 0.005)
                            <div class="flex justify-between text-red-600 text-xs"><dt class="ml-4">{{ __('Discounts on engines') }}</dt><dd>-{{ number_format($engDisc, 2, ',', ' ') }} €</dd></div>
                        @endif
                    @endif

                    @if ($t['options_discount_amount'] > 0)
                        <div class="flex justify-between text-red-600 text-xs"><dt>{{ __('Options discount') }}{{ $discSuffix('options') }}</dt><dd>-{{ number_format($discShown('options'), 2, ',', ' ') }} €</dd></div>
                    @endif
                    @if (($t['engines_discount_amount'] ?? 0) > 0)
                        <div class="flex justify-between text-red-600 text-xs"><dt>{{ __('Engines discount') }}{{ $discSuffix('engines') }}</dt><dd>-{{ number_format($discShown('engines'), 2, ',', ' ') }} €</dd></div>
                    @endif

                    @if ($extraRows->isNotEmpty())
                        <div class="flex justify-between pt-2 border-t border-gray-100"><dt class="text-gray-600">{{ __('Accessories') }} ({{ (int) $extraRows->sum('quantity') }})</dt><dd class="font-medium">{{ number_format($extGross, 2, ',', ' ') }} €</dd></div>
                        @if ($extDisc > 0.005)
                            <div class="flex justify-between text-red-600 text-xs"><dt class="ml-4">{{ __('Discounts on accessories') }}</dt><dd>-{{ number_format($extDisc, 2, ',', ' ') }} €</dd></div>
                        @endif
                    @endif

                    {{-- Custom items --}}
                    @if ($custGross > 0)
                        <div class="flex justify-between pt-2 border-t border-gray-100"><dt class="text-gray-600">{{ __('Custom items') }}</dt><dd class="font-medium">{{ number_format($custGross, 2, ',', ' ') }} €</dd></div>
                        @if ($custDisc > 0.005)
                            <div class="flex justify-between text-red-600 text-xs"><dt class="ml-4">{{ __('Discounts on custom items') }}</dt><dd>-{{ number_format($custDisc, 2, ',', ' ') }} €</dd></div>
                        @endif
                    @endif

                    {{-- Global discount --}}
                    @if ($t['global_discount_amount'] > 0)
                        <div class="flex justify-between text-red-600 text-xs pt-2 border-t border-gray-100"><dt>{{ __('Global discount') }}{{ $discSuffix('global') }}</dt><dd>-{{ number_format($discShown('global'), 2, ',', ' ') }} €</dd></div>
                    @endif

                    {{-- Everything granted, in one figure, right before the total. --}}
                    @if ($totalDiscount > 0.005)
                        <div class="flex justify-between items-center mt-2 rounded-lg bg-amber-50 px-2 py-1">
                            <dt class="font-semibold text-amber-900">{{ __('Total savings') }}</dt>
                            <dd class="font-semibold text-amber-700">-{{ number_format($totalDiscount, 2, ',', ' ') }} €</dd>
                        </div>
                    @endif

                    <div class="flex justify-between pt-2 border-t border-gray-100"><dt class="font-semibold">{{ __('Total excl. VAT') }}</dt><dd class="font-semibold">{{ number_format($t['total_ht'], 2, ',', ' ') }} €</dd></div>
                    @php
                        $bands = collect($t['vat_breakdown'] ?? [])->filter(fn ($amt) => $amt > 0.01);
                        $isMixed = $bands->count() > 1;
                    @endphp
                    <div class="flex justify-between" @if ($isMixed) title="{{ $bands->map(fn ($amt, $rate) => $rate . '% on €' . number_format($amt, 2, ',', ' '))->implode(' · ') }}" @endif>
                        <dt class="text-gray-600">
                            {{ __('VAT') }}
                            @if ($isMixed)
                                <span class="text-[10px] font-semibold text-amber-700 bg-amber-50 px-1.5 py-0.5 rounded ml-1">{{ __('mixed') }}</span>
                            @else
                                ({{ $t['vat_rate'] }}%)
                            @endif
                        </dt>
                        <dd class="font-medium">{{ number_format($t['vat_amount'], 2, ',', ' ') }} €</dd>
                    </div>
                    <div class="flex justify-between pt-2 border-t border-gray-100"><dt class="font-semibold">{{ __('Total incl. VAT') }}</dt><dd class="font-semibold">{{ number_format($t['total_ttc'], 2, ',', ' ') }} €</dd></div>
                    @if ($t['trade_in_deduction'] > 0)
                        <div class="flex justify-between text-amber-700 text-xs"><dt>{{ __('Trade-in deduction') }}</dt><dd>-{{ number_format($t['trade_in_deduction'], 2, ',', ' ') }} €</dd></div>
                    @endif
                    <div class="flex justify-between pt-3 border-t-2 border-gray-200">
                        <dt class="font-bold text-lg">{{ __('Net payable') }}</dt>
                        <dd class="font-bold text-lg text-primary-900">{{ number_format($t['net_payable'], 2, ',', ' ') }} €</dd>
                    </div>
                </dl>

                {{-- Margin block — only in Vendor view --}}
                @if ($view_mode === 'vendor')
                    <div class="px-5 py-3 bg-gray-50 border-t border-gray-100 text-xs">
                        <div class="flex items-center justify-between">
                            <span class="text-gray-600">{{ __('Margin') }}
                                @if ($t['margin_type'] === 'real')
                                    <span class="ml-1 px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-700 font-semibold">{{ __('REAL') }}</span>
                                @elseif ($t['margin_type'] === 'mixed')
                                    {{-- Some lines have a purchase price and some do not. Saying
                                         REAL here would claim more certainty than there is. --}}
                                    <span class="ml-1 px-1.5 py-0.5 rounded bg-blue-100 text-blue-700 font-semibold">{{ __('PARTLY REAL') }}</span>
                                @else
                                    <span class="ml-1 px-1.5 py-0.5 rounded bg-amber-100 text-amber-700 font-semibold">{{ __('ESTIMATED') }}</span>
                                @endif
                            </span>
                            <span class="font-semibold text-gray-900">{{ number_format($t['margin_amount'], 0, ',', ' ') }} € ({{ $t['margin_pct'] }}%)</span>
                        </div>
                        @if ($t['total_cost'])
                            <div class="flex items-center justify-between mt-1 text-gray-500">
                                <span>{{ match ($t['margin_type']) {
                                    'real'  => __('Purchase cost'),
                                    'mixed' => __('Cost, partly estimated'),
                                    default => __('Estimated cost'),
                                } }}</span>
                                <span class="font-medium">{{ number_format($t['total_cost'], 0, ',', ' ') }} €</span>
                            </div>
                        @endif
                        @if ($t['margin_type'] !== 'real')
                            <p class="mt-1 text-gray-400">
                                {{ $t['margin_type'] === 'mixed'
                                    ? __('Lines with no purchase price use your margin presets.')
                                    : __('No purchase price entered — from your margin presets.') }}
                            </p>
                        @endif
                        <p class="mt-1 text-gray-400">{{ __('Never shown to the client.') }}</p>
                    </div>
                @endif

                <div class="p-4 border-t border-gray-100">
                    <button type="button" wire:click="save" wire:loading.attr="disabled"
                        class="w-full inline-flex items-center justify-center gap-2 bg-primary-800 hover:bg-primary-900 text-white font-semibold px-4 py-3 rounded-lg transition disabled:opacity-50">
                        <span wire:loading.remove wire:target="save"><i class="ri-file-pdf-line"></i></span>
                        <span wire:loading wire:target="save"><i class="ri-loader-4-line animate-spin"></i></span>
                        {{ __('Save & Generate PDF') }}
                    </button>
                </div>
            @endif
            </div>
        </div>
    </div>

</div>

@once
@push('scripts')
<script>
    /**
     * Searchable MULTI-select engine picker. Client-side filter so typing
     * doesn't hit Livewire on every keystroke; ticking a row flips it in the
     * Livewire `selectedEngines` map via toggleEngine(). Multi-select because
     * twin/triple engine installations are common — quantities are then set
     * on the selected-engine rows above the picker. The accessories picker
     * reuses it with its own Livewire property and toggle method.
     */
    function engineDropdown(rows, initialIds, prop = 'selectedEngines', method = 'toggleEngine') {
        return {
            rows: rows || [],
            open: false,
            query: '',
            selectedIds: initialIds || [],

            init() {
                // The list is wire:ignore'd, so take the ticks from the server
                // state: an engine removed from its row unticks here too.
                this.$watch(
                    () => Object.keys(this.$wire[prop] || {}).join('\n'),
                    ids => { this.selectedIds = ids ? ids.split('\n') : []; }
                );
            },

            get filtered() {
                const q = this.query.trim().toLowerCase();
                if (! q) return this.rows;
                return this.rows.filter(r =>
                    (r.brand || '').toLowerCase().includes(q) ||
                    (r.code || '').toLowerCase().includes(q) ||
                    (r.label || '').toLowerCase().includes(q)
                );
            },

            isSelected(id) {
                return this.selectedIds.includes(id);
            },

            toggle(row) {
                // Optimistic local flip keeps the tick instant; Livewire
                // re-renders the rows above with the authoritative state.
                this.selectedIds = this.isSelected(row.id)
                    ? this.selectedIds.filter(id => id !== row.id)
                    : [...this.selectedIds, row.id];
                this.$wire[method](row.id);
                // Close once picked; the chosen line appears above. Reopen to
                // add another (twin engines: set the quantity on the line).
                this.open = false;
                this.query = '';
            },
        };
    }
</script>
@endpush
@endonce
