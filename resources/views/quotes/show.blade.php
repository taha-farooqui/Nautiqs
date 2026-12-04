<x-app-layout :title="$quote->number" :header="$quote->number">
@php
    // Drives the Send button + modal copy. $sendType is computed in the
    // controller from the email log + quote status.
    $sendUi = match ($sendType ?? 'quote') {
        'order_confirmation' => [
            'button' => __('Send order confirmation'),
            'icon'   => 'ri-file-paper-2-line',
            'title'  => __('Send order confirmation'),
            'note'   => __('Order confirmation PDF is attached automatically.'),
        ],
        'follow_up' => [
            'button' => __('Send follow-up'),
            'icon'   => 'ri-mail-send-line',
            'title'  => __('Send follow-up'),
            'note'   => __('Original quote PDF is attached automatically.'),
        ],
        default => [
            'button' => __('Send by email'),
            'icon'   => 'ri-mail-send-line',
            // No number here: the heading appends the right reference for the
            // send type, and having it in both printed it twice.
            'title'  => __('Send quote'),
            'note'   => __('PDF is attached automatically.'),
        ],
    };
@endphp
<div x-data="{
        previewOpen: {{ request()->boolean('preview') ? 'true' : 'false' }},
        emailOpen: false,
        previewLoading: true,
        isTouch: window.matchMedia('(pointer: coarse)').matches,

        openPdf() {
            // A PDF inside an iframe is not reliably scrollable with a finger.
            // Safari on iPad renders the first page and ignores the gesture
            // entirely, and Chrome's device emulation will not pass a wheel or
            // a drag through to the plugin either — so on a tablet the embedded
            // viewer shows page one and nothing else. Hand the file to the
            // device's own viewer instead, where scrolling, pinch-zoom, sharing
            // and printing all work. A mouse keeps the in-page modal, which is
            // more convenient there and has never had the problem.
            if (window.matchMedia('(pointer: coarse)').matches) {
                window.open('{{ route('quotes.pdf', $quote->_id) }}?inline=1', '_blank', 'noopener');
                return;
            }
            this.previewOpen = true;
            this.previewLoading = true;
        },

        _lockY: 0,
        lockPage(on) {
            const body = document.body;
            const locked = body.style.position === 'fixed';
            if (on === locked) return;

            if (on) {
                this._lockY = window.scrollY;
                body.style.paddingRight = (window.innerWidth - document.documentElement.clientWidth) + 'px';
                body.style.position = 'fixed';
                body.style.top = `-${this._lockY}px`;
                body.style.left = '0';
                body.style.right = '0';
            } else {
                body.style.position = '';
                body.style.top = '';
                body.style.left = '';
                body.style.right = '';
                body.style.paddingRight = '';
                window.scrollTo(0, this._lockY);
            }
        }
    }"
    {{-- Freeze the page while a modal is open. Without this the document behind
         keeps scrolling, so dragging on the PDF moves the page underneath the
         overlay instead — which reads as "the preview won't scroll" when the
         viewer is working perfectly.

         overflow:hidden alone is not enough: it drops the page back to the top,
         so closing the modal loses your place. Pinning the body at a negative
         offset holds the view still and restores the exact position on close.
         The padding replaces the width the scrollbar gave up, so nothing jumps
         sideways either. --}}
    x-effect="lockPage(previewOpen || emailOpen)">

    @if (session('status'))
        <div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 text-emerald-800 px-4 py-3 text-sm">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 text-red-700 px-4 py-3 text-sm">{{ $errors->first() }}</div>
    @endif

    {{-- ===================== LIFECYCLE TIMELINE =====================
         Each step is one of: 'done' (filled), 'pending' (greyed), 'skipped'
         (used when the quote is Lost — won/order steps drop out). --}}
    @php
        $isLost  = $quote->status === \App\Models\Quote::STATUS_LOST;
        $isWon   = $quote->status === \App\Models\Quote::STATUS_WON;
        $isSent  = in_array($quote->status, [\App\Models\Quote::STATUS_SENT, \App\Models\Quote::STATUS_WON, \App\Models\Quote::STATUS_LOST], true);
        $hasEmail = (bool) $firstQuoteEmailAt;

        $steps = [
            [
                'label'  => __('Quote created'),
                'icon'   => 'ri-file-add-line',
                'date'   => $quote->created_at,
                'state'  => 'done',
            ],
            [
                'label'  => __('Marked sent'),
                'icon'   => 'ri-send-plane-line',
                'date'   => $quote->sent_at,
                'state'  => $isSent ? 'done' : 'pending',
            ],
            [
                'label'  => __('Email sent'),
                'icon'   => 'ri-mail-send-line',
                'date'   => $firstQuoteEmailAt,
                'state'  => $hasEmail ? 'done' : 'pending',
            ],
        ];

        if ($isLost) {
            $steps[] = ['label' => __('Lost'),  'icon' => 'ri-close-circle-line', 'date' => $quote->lost_at, 'state' => 'lost'];
        } else {
            $steps[] = [
                'label'  => __('Won'),
                'icon'   => 'ri-trophy-line',
                'date'   => $quote->won_at,
                'state'  => $isWon ? 'done' : 'pending',
            ];
            if ($isWon) {
                $steps[] = [
                    'label'  => __('Order confirmation sent'),
                    'icon'   => 'ri-file-paper-2-line',
                    'date'   => $firstOrderEmailAt,
                    'state'  => $firstOrderEmailAt ? 'done' : 'pending',
                ];
            }
        }
    @endphp

    <div class="mb-6 bg-white rounded-2xl border border-gray-200 p-5">
        <div class="flex items-center justify-between mb-4 gap-3">
            <div class="flex items-center gap-3 flex-wrap">
                <h3 class="font-semibold text-gray-900 text-sm">{{ __('Lifecycle') }}</h3>
                @if ($quote->creatorName())
                    <span class="text-xs text-gray-500">
                        <i class="ri-user-line"></i> {{ __('Created by') }}
                        <span class="font-medium text-gray-700">{{ $quote->creatorName() }}</span>
                    </span>
                @endif
                @if ($quote->duplicated_from)
                    <span class="text-xs text-gray-500">{{ __('Duplicated from') }} <span class="font-mono">{{ $quote->duplicated_from }}</span></span>
                @endif

                {{-- Email opens. Only meaningful once something was sent —
                     before that "never opened" would just be noise. --}}
                @if ($quote->sent_at || $firstQuoteEmailAt)
                    @php $opens = $quote->openCount(); @endphp
                    @if ($opens > 0)
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 text-xs font-semibold"
                            title="{{ __('Last opened') }}: {{ $quote->lastOpenedAt()?->translatedFormat('j M Y, H:i') }}">
                            <i class="ri-eye-line"></i>
                            {{ $opens }} {{ $opens === 1 ? __('open') : __('opens') }}
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1 text-xs text-gray-400"
                            title="{{ __('Opens are counted when the client loads the images in the email. Some mail apps block them.') }}">
                            <i class="ri-eye-off-line"></i> {{ __('Never opened') }}
                        </span>
                    @endif
                @endif
            </div>
        </div>

        @php $stepCount = count($steps); @endphp
        <ol class="grid gap-4 overflow-x-auto pb-1"
            style="grid-template-columns: repeat({{ $stepCount }}, minmax(140px, 1fr));">
            @foreach ($steps as $i => $s)
                @php
                    $isDone  = $s['state'] === 'done';
                    $isLostS = $s['state'] === 'lost';

                    $bullet  = $isDone   ? 'bg-primary-800 text-white border-primary-800'
                             : ($isLostS ? 'bg-red-500 text-white border-red-500'
                             :             'bg-white text-gray-400 border-gray-200');

                    // Connector line between this step and the next. Coloured
                    // by the *next* step's state so a "done → pending" transition
                    // shows half-bright/half-grey at the right place.
                    $nextDone = isset($steps[$i + 1]) && in_array($steps[$i + 1]['state'], ['done', 'lost'], true);
                    $line     = $nextDone ? 'bg-primary-800' : 'bg-gray-200';

                    $title   = $isDone   ? 'text-gray-900'
                             : ($isLostS ? 'text-red-700'
                             :             'text-gray-400');
                @endphp
                <li class="relative flex flex-col items-center text-center min-w-0">
                    {{-- connector to the next bullet — sits behind the bullet,
                         starts at the bullet's right edge and stops at the next
                         bullet's left edge so it never pokes through the icon --}}
                    @if ($i < $stepCount - 1)
                        <div class="pointer-events-none absolute top-5 left-1/2 right-[-50%] h-0.5 {{ $line }}"></div>
                    @endif

                    <div class="relative w-10 h-10 rounded-full border-2 {{ $bullet }} flex items-center justify-center shadow-sm">
                        <i class="{{ $s['icon'] }} text-base"></i>
                    </div>

                    <div class="mt-2 min-w-0 max-w-full">
                        <p class="text-sm font-semibold {{ $title }} truncate">{{ $s['label'] }}</p>
                        <p class="text-xs text-gray-500 truncate">
                            {{ $s['date'] ? \Illuminate\Support\Carbon::parse($s['date'])->translatedFormat('d M Y, H:i') : '—' }}
                        </p>
                    </div>
                </li>
            @endforeach
        </ol>
    </div>

    {{-- ===================== ACTION BAR ===================== --}}
    <div class="mb-6 flex flex-wrap items-center justify-end gap-2">
        <button type="button" @click="openPdf()"
            class="inline-flex items-center gap-2 bg-primary-800 hover:bg-primary-900 text-white font-semibold px-4 py-2 rounded-lg text-sm transition">
            <i class="ri-file-pdf-line"></i> {{ __('Preview PDF') }}
        </button>
        <button type="button" @click="emailOpen = true"
            class="inline-flex items-center gap-2 bg-white border border-gray-300 hover:bg-gray-50 text-gray-800 font-medium px-4 py-2 rounded-lg text-sm transition">
            <i class="{{ $sendUi['icon'] }}"></i> {{ $sendUi['button'] }}
        </button>

        @if ($quote->isEditable())
            <a href="{{ route('quotes.edit', $quote->_id) }}"
                class="inline-flex items-center gap-2 bg-gray-100 hover:bg-gray-200 text-gray-800 font-medium px-4 py-2 rounded-lg text-sm transition">
                <i class="ri-pencil-line"></i> {{ __('Edit') }}
            </a>
        @endif

        {{-- Mark Sent stays as a single button; Mark Won/Lost get unified
             into a single "Mark as ▾" dropdown that disappears once the
             quote leaves the Sent state. --}}
        @if ($quote->status === \App\Models\Quote::STATUS_DRAFT)
            <form method="POST" action="{{ route('quotes.mark-sent', $quote->_id) }}">
                @csrf
                <button class="inline-flex items-center gap-2 bg-blue-600 hover:bg-blue-700 text-white font-medium px-4 py-2 rounded-lg text-sm transition">
                    <i class="ri-send-plane-line"></i> {{ __('Mark Sent') }}
                </button>
            </form>
        @endif

        @if ($quote->status === \App\Models\Quote::STATUS_SENT)
            <div x-data="{ open: false }" class="relative">
                <button type="button" @click="open = !open" @click.outside="open = false"
                    class="inline-flex items-center gap-2 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold px-4 py-2 rounded-lg text-sm transition">
                    <i class="ri-flag-2-line"></i> {{ __('Mark as') }}
                    <i class="ri-arrow-down-s-line"></i>
                </button>
                <div x-show="open" x-cloak x-transition.opacity
                    class="absolute right-0 top-full mt-2 w-44 z-20 bg-white rounded-lg border border-gray-200 shadow-lg py-1">
                    <form method="POST" action="{{ route('quotes.mark-won', $quote->_id) }}">
                        @csrf
                        <button class="w-full text-left flex items-center gap-2 px-3 py-2 text-sm text-emerald-700 hover:bg-emerald-50">
                            <i class="ri-trophy-line"></i> {{ __('Won') }}
                        </button>
                    </form>
                    <form method="POST" action="{{ route('quotes.mark-lost', $quote->_id) }}">
                        @csrf
                        <button class="w-full text-left flex items-center gap-2 px-3 py-2 text-sm text-red-700 hover:bg-red-50">
                            <i class="ri-close-circle-line"></i> {{ __('Lost') }}
                        </button>
                    </form>
                </div>
            </div>
        @endif

        @if ($quote->status === \App\Models\Quote::STATUS_WON)
            <a href="{{ route('quotes.order-confirmation', $quote->_id) }}"
                class="inline-flex items-center gap-2 bg-amber-500 hover:bg-amber-600 text-white font-semibold px-4 py-2 rounded-lg text-sm transition">
                <i class="ri-file-paper-2-line"></i>
                {{ $quote->order_confirmation_number ? __('Re-download order') . ' (' . $quote->order_confirmation_number . ')' : __('Generate order confirmation') }}
            </a>
        @endif

        <form method="POST" action="{{ route('quotes.duplicate', $quote->_id) }}">
            @csrf
            <button class="inline-flex items-center gap-2 bg-white border border-gray-300 hover:bg-gray-50 text-gray-800 font-medium px-4 py-2 rounded-lg text-sm transition">
                <i class="ri-file-copy-line"></i> {{ __('Duplicate') }}
            </button>
        </form>

        <form method="POST" action="{{ route('quotes.destroy', $quote->_id) }}"
            data-confirm="{{ __('Move this quote to Trash?') }}">
            @csrf @method('DELETE')
            <button class="inline-flex items-center justify-center w-9 h-9 text-red-600 hover:bg-red-50 rounded-lg"
                title="{{ __('Move to Trash') }}">
                <i class="ri-delete-bin-line"></i>
            </button>
        </form>
    </div>

    @php
        // Quote type (Phase 2): boat = full flow; engine = engines/accessories,
        // no boat; spare_parts = a boat model's spare parts, no variant.
        $quoteType  = $quote->type ?? 'boat';
        $isSpareQt  = $quoteType === 'spare_parts';
        $isEngineQt = $quoteType === 'engine';
        $hasBoatQt  = ! empty($quote->variant_snapshot);
    @endphp
    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
        {{-- Main column --}}
        <div class="xl:col-span-2 space-y-6">
            {{-- Client + Boat --}}
            <div class="bg-white rounded-2xl border border-gray-200 p-6">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <h4 class="text-xs font-semibold uppercase tracking-wider text-gray-500 mb-2 flex items-center gap-2">
                            {{ __('Client') }}
                            @if ($isGuest)
                                <span class="px-1.5 py-0.5 rounded-full bg-amber-100 text-amber-700 text-[10px] font-bold">{{ __('GUEST') }}</span>
                            @endif
                        </h4>
                        @php $name = trim(($quote->client_snapshot['first_name'] ?? '') . ' ' . ($quote->client_snapshot['last_name'] ?? '')); @endphp
                        <p class="font-semibold text-gray-900">{{ $name ?: __('Not yet specified') }}</p>
                        @if (! empty($quote->client_snapshot['company_name']))
                            <p class="text-sm text-gray-700">{{ $quote->client_snapshot['company_name'] }}</p>
                        @endif
                        <p class="text-sm text-gray-600">{{ $quote->client_snapshot['email'] ?? '' }}</p>
                        <p class="text-sm text-gray-600">{{ $quote->client_snapshot['phone'] ?? '' }}</p>
                        <p class="text-sm text-gray-600 mt-1">
                            {{ $quote->client_snapshot['address_line'] ?? '' }}
                            @if (! empty($quote->client_snapshot['postal_code']) || ! empty($quote->client_snapshot['city']))
                                <br>{{ trim(($quote->client_snapshot['postal_code'] ?? '') . ' ' . ($quote->client_snapshot['city'] ?? '')) }}
                            @endif
                        </p>
                    </div>
                    <div>
                        @if ($isEngineQt)
                            <h4 class="text-xs font-semibold uppercase tracking-wider text-gray-500 mb-2">{{ __('Quote type') }}</h4>
                            <p class="font-semibold text-gray-900">{{ __('Engines & equipment') }}</p>
                            <p class="text-sm text-gray-500">{{ __('No boat on this quote.') }}</p>
                        @else
                            <h4 class="text-xs font-semibold uppercase tracking-wider text-gray-500 mb-2 flex items-center gap-2">
                                {{ __('Boat') }}
                                @if ($isSpareQt)
                                    <span class="px-1.5 py-0.5 rounded-full bg-primary-50 text-primary-800 text-[10px] font-bold">{{ __('SPARE PARTS') }}</span>
                                @endif
                            </h4>
                            <p class="font-semibold text-gray-900">{{ $quote->boatLabel() }}</p>
                            <p class="text-sm text-gray-700">{{ $quote->variant_snapshot['name'] ?? '' }}</p>
                            <p class="text-sm text-gray-500">{{ $quote->model_snapshot['brand'] ?? '' }}</p>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Included equipment (snapshot, or the version's current kit
                 when the snapshot is empty — matches the PDF exactly). --}}
            @php $quoteEquipment = $quote->equipmentForDisplay(); @endphp
            @if (! empty($quoteEquipment))
                <div class="bg-white rounded-2xl border border-gray-200 p-6">
                    <h4 class="text-xs font-semibold uppercase tracking-wider text-gray-500 mb-3">{{ __('Included equipment') }}</h4>
                    <ul class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-1 text-sm text-gray-700">
                        @foreach ($quoteEquipment as $eq)
                            <li class="flex items-center gap-2">
                                <i class="ri-check-line text-emerald-600"></i> {{ $eq['label'] ?? '' }}
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Options --}}
            @if (! empty($quote->options))
                <div class="bg-white rounded-2xl border border-gray-200 p-6">
                    <h4 class="text-xs font-semibold uppercase tracking-wider text-gray-500 mb-3">{{ $isSpareQt ? __('Spare parts') : ($isEngineQt ? __('Engines & equipment') : __('Selected options')) }}</h4>
                    {{-- Scrolls sideways on a narrow screen instead of squeezing the
                         columns, so the page itself never scrolls. --}}
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="text-xs text-gray-500">
                                <tr>
                                    <th class="text-left py-2">{{ __('Item') }}</th>
                                    <th class="text-right py-2">{{ __('Qty') }}</th>
                                    <th class="text-right py-2">{{ __('Unit') }}</th>
                                    <th class="text-right py-2">{{ __('Total HT') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($quote->options as $opt)
                                    @php $isAccessory = ($opt['source'] ?? null) === 'accessory'; @endphp
                                    <tr>
                                        {{-- A kit or propeller sits indented under its engine. --}}
                                        <td class="py-2 {{ $isAccessory ? 'pl-5' : '' }}">
                                            <div class="{{ $isAccessory ? 'text-gray-800' : 'font-medium text-gray-900' }}">{{ $opt['label'] ?? '' }}</div>
                                            @if (! empty($opt['reference']))
                                                <div class="text-xs text-gray-500">{{ __('Ref') }}: {{ $opt['reference'] }}</div>
                                            @endif
                                            @if (! empty($opt['brand']))
                                                <div class="text-xs text-gray-500">{{ $opt['brand'] }}</div>
                                            @endif
                                            @if (! empty($opt['description']))
                                                <div class="text-xs text-gray-600">{!! nl2br(e($opt['description'])) !!}</div>
                                            @endif
                                            <div class="text-xs text-gray-500">{{ $opt['category'] ?? '' }}</div>
                                        </td>
                                        <td class="py-2 text-right">{{ $opt['quantity'] ?? 1 }}</td>
                                        <td class="py-2 text-right">{{ number_format($opt['unit_price'] ?? 0, 2, ',', ' ') }} €</td>
                                        <td class="py-2 text-right font-medium">{{ number_format($opt['line_after_cat'] ?? 0, 2, ',', ' ') }} €</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            {{-- Custom items --}}
            @if (! empty($quote->custom_items))
                <div class="bg-white rounded-2xl border border-gray-200 p-6">
                    <h4 class="text-xs font-semibold uppercase tracking-wider text-gray-500 mb-3">{{ __('Custom items') }}</h4>
                    {{-- Scrolls sideways on a narrow screen instead of squeezing the
                         columns, so the page itself never scrolls. --}}
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($quote->custom_items as $ci)
                                    <tr>
                                        <td class="py-2 font-medium text-gray-900">{{ $ci['label'] ?? '' }}</td>
                                        <td class="py-2 text-right font-medium">{{ number_format($ci['line_after_cat'] ?? $ci['amount'] ?? 0, 2, ',', ' ') }} €</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            {{-- Trade-in --}}
            @if (! empty($quote->trade_in) && (($quote->trade_in['value'] ?? 0) > 0))
                <div class="bg-white rounded-2xl border border-gray-200 p-6 flex items-center justify-between">
                    <div>
                        <h4 class="text-xs font-semibold uppercase tracking-wider text-gray-500 mb-1">{{ __('Trade-in') }}</h4>
                        @if (! empty($quote->trade_in['description']))
                            <p class="text-sm font-medium text-gray-900">{{ $quote->trade_in['description'] }}</p>
                        @endif
                        <p class="text-sm text-gray-600">{{ __('Deducted from the total payable.') }}</p>
                    </div>
                    <div class="text-2xl font-bold text-amber-700">
                        -{{ number_format($quote->trade_in['value'], 2, ',', ' ') }} €
                    </div>
                </div>
            @endif

            {{-- Internal notes --}}
            @if ($quote->internal_notes)
                <div class="bg-amber-50 border border-amber-200 rounded-2xl p-6">
                    <div class="flex items-center gap-2 mb-2">
                        <i class="ri-lock-2-line text-amber-700"></i>
                        <h4 class="font-semibold text-amber-900 text-sm">{{ __('Internal notes') }}</h4>
                        <span class="ml-auto text-xs text-amber-700">{{ __('Never in PDF') }}</span>
                    </div>
                    <p class="text-sm text-amber-900 whitespace-pre-line">{{ $quote->internal_notes }}</p>
                </div>
            @endif
        </div>

        {{-- Side: totals --}}
        <div class="xl:col-span-1">
            <div class="sticky top-20 bg-white rounded-2xl border border-gray-200 overflow-hidden">
                <div class="px-5 py-4 bg-primary-900 text-white flex items-start justify-between gap-3">
                    <div>
                        <h3 class="font-semibold">{{ __('Totals') }}</h3>
                        <p class="text-xs text-white/70">{{ __('Snapshot at creation') }}</p>
                    </div>
                    <x-app.status-pill :status="$quote->status" />
                </div>
                @php $t = $quote->totals ?? []; @endphp
                <dl class="p-5 space-y-2 text-sm">
                    @if ($hasBoatQt)
                        <div class="flex justify-between"><dt class="text-gray-600">{{ __('Base (HT)') }}</dt><dd class="font-medium">{{ number_format($t['base_ht'] ?? 0, 2, ',', ' ') }} €</dd></div>
                    @endif
                    @php
                        // Engines are option rows in the maths; show them on
                        // their own line so the two read separately, each with
                        // its own discount underneath (line_after_cat is net).
                        // Kits and propellers count in the engine block.
                        $inEngineBlock = fn ($r) => in_array($r['source'] ?? null, ['engine', 'accessory'], true);
                        // Accessories (GPS, audio…) are a block of their own.
                        $isExtra    = fn ($r) => ($r['source'] ?? null) === 'extra';
                        // Spare parts (spare-parts quote) — their own block.
                        $isSpareRow = fn ($r) => ($r['source'] ?? null) === 'spare';
                        $engineRows = collect($t['options_rows'] ?? [])->filter($inEngineBlock);
                        $extraRows  = collect($t['options_rows'] ?? [])->filter($isExtra);
                        $spareRows  = collect($t['options_rows'] ?? [])->filter($isSpareRow);
                        $optionOnly = collect($t['options_rows'] ?? [])->reject($inEngineBlock)->reject($isExtra)->reject($isSpareRow);
                        $customRows = collect($t['custom_items_rows'] ?? []);
                        $optGross = $optionOnly->sum('line_gross');
                        $optDisc  = $optGross - $optionOnly->sum('line_after_cat');
                        $engGross = $engineRows->sum('line_gross');
                        $engDisc  = $engGross - $engineRows->sum('line_after_cat');
                        $extGross = $extraRows->sum('line_gross');
                        $extDisc  = $extGross - $extraRows->sum('line_after_cat');
                        $spGross  = $spareRows->sum('line_gross');
                        $spDisc   = $spGross - $spareRows->sum('line_after_cat');
                        $custDisc = $customRows->sum('amount') - $customRows->sum('line_after_cat');
                        // Block-level discounts, each shown as its own row below so
                        // the rows add up to the savings figure.
                        $dOptionsBlock = (float) ($t['options_discount_amount'] ?? 0);
                        $dEnginesBlock = (float) ($t['engines_discount_amount'] ?? 0);
                        $totalDiscount = (float) ($t['boat_discount_amount'] ?? 0)
                            + $optDisc + $engDisc + $extDisc + $spDisc + $custDisc
                            + $dOptionsBlock + $dEnginesBlock
                            + (float) ($t['global_discount_amount'] ?? 0);
                    @endphp
                    @if ($optionOnly->isNotEmpty() || $hasBoatQt)
                        <div class="flex justify-between"><dt class="text-gray-600">{{ __('Options') }} ({{ $optionOnly->count() }})</dt><dd class="font-medium">{{ number_format($optGross, 2, ',', ' ') }} €</dd></div>
                    @endif
                    @if ($optDisc > 0.005)
                        <div class="flex justify-between text-red-600 text-xs"><dt class="ml-4">{{ __('Discounts on options') }}</dt><dd>-{{ number_format($optDisc, 2, ',', ' ') }} €</dd></div>
                    @endif
                    @if ($spareRows->isNotEmpty())
                        <div class="flex justify-between"><dt class="text-gray-600">{{ __('Spare parts') }} ({{ (int) $spareRows->sum('quantity') }})</dt><dd class="font-medium">{{ number_format($spGross, 2, ',', ' ') }} €</dd></div>
                        @if ($spDisc > 0.005)
                            <div class="flex justify-between text-red-600 text-xs"><dt class="ml-4">{{ __('Discounts on spare parts') }}</dt><dd>-{{ number_format($spDisc, 2, ',', ' ') }} €</dd></div>
                        @endif
                    @endif
                    @if ($dOptionsBlock > 0.005)
                        <div class="flex justify-between text-red-600 text-xs"><dt class="ml-4">{{ __('Options discount') }}</dt><dd>-{{ number_format($dOptionsBlock, 2, ',', ' ') }} €</dd></div>
                    @endif
                    @if ($engineRows->isNotEmpty())
                        <div class="flex justify-between"><dt class="text-gray-600">{{ __('Engines') }} ({{ (int) $engineRows->where('source', 'engine')->sum('quantity') }})</dt><dd class="font-medium">{{ number_format($engGross, 2, ',', ' ') }} €</dd></div>
                        @if ($engDisc > 0.005)
                            <div class="flex justify-between text-red-600 text-xs"><dt class="ml-4">{{ __('Discounts on engines') }}</dt><dd>-{{ number_format($engDisc, 2, ',', ' ') }} €</dd></div>
                        @endif
                        @if ($dEnginesBlock > 0.005)
                            <div class="flex justify-between text-red-600 text-xs"><dt class="ml-4">{{ __('Engines discount') }}</dt><dd>-{{ number_format($dEnginesBlock, 2, ',', ' ') }} €</dd></div>
                        @endif
                    @endif
                    @if ($extraRows->isNotEmpty())
                        <div class="flex justify-between"><dt class="text-gray-600">{{ __('Accessories') }} ({{ (int) $extraRows->sum('quantity') }})</dt><dd class="font-medium">{{ number_format($extGross, 2, ',', ' ') }} €</dd></div>
                        @if ($extDisc > 0.005)
                            <div class="flex justify-between text-red-600 text-xs"><dt class="ml-4">{{ __('Discounts on accessories') }}</dt><dd>-{{ number_format($extDisc, 2, ',', ' ') }} €</dd></div>
                        @endif
                    @endif
                    @if ($customRows->isNotEmpty() || $hasBoatQt)
                        <div class="flex justify-between"><dt class="text-gray-600">{{ __('Custom (HT)') }}</dt><dd class="font-medium">{{ number_format($t['custom_items_ht'] ?? 0, 2, ',', ' ') }} €</dd></div>
                    @endif
                    @if (($t['global_discount_amount'] ?? 0) > 0)
                        <div class="flex justify-between text-red-600"><dt>{{ __('Global discount') }}</dt><dd class="font-medium">-{{ number_format($t['global_discount_amount'], 2, ',', ' ') }} €</dd></div>
                    @endif
                    @if ($totalDiscount > 0.005)
                        <div class="flex justify-between items-center mt-2 rounded-lg bg-amber-50 px-2 py-1">
                            <dt class="font-semibold text-amber-900">{{ __('Total savings') }}</dt>
                            <dd class="font-semibold text-amber-700">-{{ number_format($totalDiscount, 2, ',', ' ') }} €</dd>
                        </div>
                    @endif
                    <div class="flex justify-between pt-2 border-t border-gray-100"><dt class="font-semibold">{{ __('Total HT') }}</dt><dd class="font-semibold">{{ number_format($t['total_ht'] ?? 0, 2, ',', ' ') }} €</dd></div>
                    <div class="flex justify-between"><dt class="text-gray-600">{{ __('VAT') }} ({{ $t['vat_rate'] ?? 20 }}%)</dt><dd class="font-medium">{{ number_format($t['vat_amount'] ?? 0, 2, ',', ' ') }} €</dd></div>
                    <div class="flex justify-between pt-2 border-t border-gray-100"><dt class="font-semibold">{{ __('Total TTC') }}</dt><dd class="font-semibold">{{ number_format($t['total_ttc'] ?? 0, 2, ',', ' ') }} €</dd></div>
                    @if (($t['trade_in_deduction'] ?? 0) > 0)
                        <div class="flex justify-between text-gray-600"><dt>{{ __('Trade-in') }}</dt><dd>-{{ number_format($t['trade_in_deduction'], 2, ',', ' ') }} €</dd></div>
                    @endif
                    <div class="flex justify-between pt-3 border-t-2 border-gray-200">
                        <dt class="font-bold text-lg">{{ __('Net payable') }}</dt>
                        <dd class="font-bold text-lg text-primary-900">{{ number_format($t['net_payable'] ?? 0, 2, ',', ' ') }} €</dd>
                    </div>
                </dl>
                {{-- Margin is internal-only and hidden by default. Click to reveal.
                     (Never appears in the client PDF/email regardless.) --}}
                <div class="px-5 py-3 bg-gray-50 border-t border-gray-100 text-xs" x-data="{ showMargin: false }">
                    <div class="flex items-center justify-between gap-3">
                        <button type="button" @click="showMargin = ! showMargin"
                            class="inline-flex items-center gap-1 text-gray-500 hover:text-gray-800">
                            <i :class="showMargin ? 'ri-eye-off-line' : 'ri-eye-line'"></i>
                            <span x-show="! showMargin">{{ __('Show margin') }}</span>
                            <span x-show="showMargin" x-cloak>{{ __('Hide margin') }}</span>
                        </button>
                        <div x-show="showMargin" x-cloak class="flex items-center gap-2">
                            @if (($t['margin_type'] ?? '') === 'real')
                                <span class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-700 font-semibold">{{ __('REAL') }}</span>
                            @elseif (($t['margin_type'] ?? '') === 'mixed')
                                <span class="px-1.5 py-0.5 rounded bg-blue-100 text-blue-700 font-semibold">{{ __('PARTLY REAL') }}</span>
                            @else
                                <span class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-700 font-semibold">{{ __('ESTIMATED') }}</span>
                            @endif
                            <span class="font-semibold text-gray-900">{{ number_format($t['margin_amount'] ?? 0, 0, ',', ' ') }} € ({{ $t['margin_pct'] ?? 0 }}%)</span>
                        </div>
                    </div>
                    <p x-show="! showMargin" x-cloak class="text-gray-400 mt-1">{{ __('Internal only — never shown to the client.') }}</p>
                </div>
            </div>

            {{-- ──── Automatic follow-up (per-quote off-switch) ─────────── --}}
            @php $fuCompany = $quote->company; @endphp
            @if ($quote->status === \App\Models\Quote::STATUS_SENT && ($fuCompany?->follow_up_enabled ?? false))
                <div class="mt-4 bg-white rounded-2xl border border-gray-200 p-4">
                    <div class="flex items-start gap-3">
                        <span class="w-9 h-9 rounded-lg bg-primary-50 text-primary-800 flex items-center justify-center shrink-0">
                            <i class="ri-mail-send-line"></i>
                        </span>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-semibold text-gray-900">{{ __('Automatic follow-up') }}</p>
                            @if ($followUpSentAt ?? null)
                                <p class="text-xs text-emerald-700 mt-0.5">
                                    <i class="ri-checkbox-circle-fill"></i>
                                    {{ __('Follow-up sent on :date', ['date' => $followUpSentAt->translatedFormat('d M Y')]) }}
                                </p>
                            @elseif ($quote->follow_up_disabled)
                                <p class="text-xs text-gray-500 mt-0.5">{{ __('Disabled for this quote.') }}</p>
                            @else
                                @php
                                    $fuDue = $quote->sent_at?->copy();
                                    if ($fuDue) {
                                        $fuDue = match ($fuCompany->follow_up_delay_unit) {
                                            'days'   => $fuDue->addDays((int) $fuCompany->follow_up_delay_value),
                                            'weeks'  => $fuDue->addWeeks((int) $fuCompany->follow_up_delay_value),
                                            'months' => $fuDue->addMonths((int) $fuCompany->follow_up_delay_value),
                                            default  => null,
                                        };
                                    }
                                @endphp
                                @if (! $fuCompany->followUpAppliesTo($quote))
                                    <p class="text-xs text-gray-500 mt-0.5">{{ __('Not needed: the client opened this quote :count times.', ['count' => $quote->openCount()]) }}</p>
                                @elseif ($fuDue && $quote->sent_at >= $fuCompany->follow_up_enabled_at)
                                    <p class="text-xs text-gray-500 mt-0.5">
                                        {{ __('Automatic follow-up scheduled around :date', ['date' => $fuDue->translatedFormat('d M Y')]) }}
                                    </p>
                                @else
                                    <p class="text-xs text-gray-500 mt-0.5">{{ __('Not eligible (sent before follow-ups were activated).') }}</p>
                                @endif
                            @endif

                            @if (! ($followUpSentAt ?? null))
                                <form method="POST" action="{{ route('quotes.toggle-follow-up', $quote->_id) }}" class="mt-2">
                                    @csrf
                                    <button type="submit" class="text-xs font-medium {{ $quote->follow_up_disabled ? 'text-primary-800' : 'text-gray-500' }} hover:underline">
                                        @if ($quote->follow_up_disabled)
                                            <i class="ri-play-circle-line"></i> {{ __('Re-enable automatic follow-up') }}
                                        @else
                                            <i class="ri-pause-circle-line"></i> {{ __('Disable automatic follow-up for this quote') }}
                                        @endif
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </div>

    {{-- ──── PDF preview modal ──────────────────────────────────────── --}}
    <div x-show="previewOpen" x-transition.opacity
        class="fixed inset-0 z-50 bg-gray-900/70 flex items-center justify-center p-4"
        x-cloak
        @keydown.escape.window="previewOpen = false">
        <div class="bg-white rounded-2xl w-full max-w-5xl max-h-[92vh] flex flex-col overflow-hidden shadow-2xl"
            @click.outside="previewOpen = false">
            {{-- Modal header. Wraps below sm so the two actions drop to their
                 own line instead of crushing the quote reference. --}}
            <div class="flex flex-wrap items-center gap-3 px-5 py-4 border-b border-gray-100">
                <div class="w-10 h-10 rounded-lg bg-primary-50 text-primary-800 flex items-center justify-center shrink-0">
                    <i class="ri-file-pdf-line text-xl"></i>
                </div>
                <div class="flex-1 min-w-0">
                    <h3 class="font-semibold text-gray-900 truncate">{{ __('Quote') }} {{ $quote->number }}</h3>
                    <p class="text-xs text-gray-500 truncate">{{ $quote->client_snapshot['first_name'] ?? '' }} {{ $quote->client_snapshot['last_name'] ?? '' }} · {{ $quote->boatLabel() }}</p>
                </div>
                <a href="{{ route('quotes.pdf', $quote->_id) }}"
                    class="inline-flex items-center gap-2 bg-primary-800 hover:bg-primary-900 text-white font-semibold px-4 py-2 rounded-lg text-sm transition">
                    <i class="ri-download-line"></i> {{ __('Download') }}
                </a>
                <button type="button" @click="previewOpen = false; emailOpen = true"
                    class="inline-flex items-center gap-2 bg-white border border-gray-300 hover:bg-gray-50 text-gray-800 font-medium px-4 py-2 rounded-lg text-sm transition">
                    <i class="{{ $sendUi['icon'] }}"></i> {{ $sendUi['button'] }}
                </button>
                <button type="button" @click="previewOpen = false"
                    class="w-9 h-9 inline-flex items-center justify-center text-gray-500 hover:text-gray-900 hover:bg-gray-100 rounded-lg">
                    <i class="ri-close-line text-xl"></i>
                </button>
            </div>

            {{-- PDF iframe with loader. We set src lazily (x-bind:src) only
                 once the modal is actually open, so the `@load` event fires
                 *after* the user clicks Preview. Eagerly setting src on
                 page-load made the spinner stay forever because the iframe
                 had already loaded before previewLoading was ever reset. --}}
            <div class="flex-1 relative bg-gray-100 min-h-[60vh] overscroll-contain">
                <template x-if="isTouch">
                    <div class="absolute inset-0 flex flex-col items-center justify-center gap-4 px-6 text-center">
                        <i class="ri-file-pdf-line text-5xl text-gray-300"></i>
                        <p class="text-sm text-gray-600 max-w-sm">
                            {{ __('On a tablet the quote opens in its own PDF viewer, where you can scroll and zoom properly.') }}
                        </p>
                        <a href="{{ route('quotes.pdf', $quote->_id) }}?inline=1" target="_blank" rel="noopener"
                            class="inline-flex items-center gap-2 bg-primary-800 hover:bg-primary-900 text-white font-semibold px-5 py-2.5 rounded-lg text-sm">
                            <i class="ri-external-link-line"></i> {{ __('Open full screen') }}
                        </a>
                    </div>
                </template>

                <div x-show="previewLoading && ! isTouch" x-transition.opacity
                    class="absolute inset-0 flex flex-col items-center justify-center text-gray-500 z-10 bg-gray-100">
                    <svg class="animate-spin w-10 h-10 text-primary-800 mb-3" viewBox="0 0 24 24" fill="none">
                        <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" stroke-opacity="0.25"></circle>
                        <path d="M22 12a10 10 0 0 1-10 10" stroke="currentColor" stroke-width="3" stroke-linecap="round"></path>
                    </svg>
                    <p class="text-sm font-medium">{{ __('Generating PDF…') }}</p>
                </div>
                {{-- Only ever rendered for a mouse: see openPdf(). --}}
                <iframe x-show="! isTouch"
                    x-bind:src="(previewOpen && ! isTouch) ? '{{ route('quotes.pdf', $quote->_id) }}?inline=1' : ''"
                    @load="if (previewOpen) previewLoading = false"
                    class="absolute inset-0 w-full h-full"
                    title="{{ __('Quote') }} {{ $quote->number }}"></iframe>
            </div>
        </div>
    </div>

    {{-- ──── Send-by-email modal ────────────────────────────────────── --}}
    <div x-show="emailOpen" x-transition.opacity
        class="fixed inset-0 z-50 bg-gray-900/70 flex items-center justify-center p-4"
        x-cloak
        @keydown.escape.window="emailOpen = false">
        <form method="POST" action="{{ route('quotes.send-email', $quote->_id) }}"
            enctype="multipart/form-data"
            class="bg-white rounded-2xl w-full max-w-lg max-h-full flex flex-col overflow-hidden shadow-2xl"
            x-data
            @click.outside="emailOpen = false"
            @submit="$refs.messageInput.value = $refs.messageEditor.innerHTML">
            @csrf
            {{-- Header and footer stay put; only the middle scrolls, so Send is
                 always reachable however small the screen or long the attachments. --}}
            <div class="shrink-0 px-5 py-4 border-b border-gray-100 flex items-center gap-3">
                <div class="w-10 h-10 rounded-lg bg-primary-50 text-primary-800 flex items-center justify-center shrink-0">
                    <i class="{{ $sendUi['icon'] }} text-xl"></i>
                </div>
                <div class="flex-1 min-w-0">
                    <h3 class="font-semibold text-gray-900">{{ $sendUi['title'] }} {{ $sendType === 'order_confirmation' ? ($quote->order_confirmation_number ?? $quote->number) : $quote->number }}</h3>
                    <p class="text-xs text-gray-500">{{ $sendUi['note'] }}</p>
                </div>
                <button type="button" @click="emailOpen = false"
                    class="w-9 h-9 inline-flex items-center justify-center text-gray-500 hover:text-gray-900 hover:bg-gray-100 rounded-lg">
                    <i class="ri-close-line text-xl"></i>
                </button>
            </div>

            <div class="flex-1 min-h-0 overflow-y-auto overscroll-contain p-5 space-y-4">
                @if ($isGuest)
                    <div class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2.5 text-sm text-amber-800">
                        <p class="flex items-center gap-2 font-medium">
                            <i class="ri-information-line"></i>
                            {{ __('This is a guest quote — please enter the recipient\'s details.') }}
                        </p>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('First name') }} <span class="text-red-500">*</span></label>
                            <input type="text" name="first_name" required
                                value="{{ old('first_name', $quote->client_snapshot['first_name'] ?? '') }}"
                                class="w-full rounded-lg border-gray-300 focus:border-primary-800 focus:ring-primary-800" />
                            <x-input-error :messages="$errors->get('first_name')" class="mt-1" />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('Last name') }} <span class="text-red-500">*</span></label>
                            <input type="text" name="last_name" required
                                value="{{ old('last_name', $quote->client_snapshot['last_name'] ?? '') }}"
                                class="w-full rounded-lg border-gray-300 focus:border-primary-800 focus:ring-primary-800" />
                            <x-input-error :messages="$errors->get('last_name')" class="mt-1" />
                        </div>
                    </div>
                @endif

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('To') }} <span class="text-red-500">*</span></label>
                    <input type="email" name="email" required
                        value="{{ $quote->client_snapshot['email'] ?? '' }}"
                        class="w-full rounded-lg border-gray-300 focus:border-primary-800 focus:ring-primary-800"
                        placeholder="client@example.com" />
                    <x-input-error :messages="$errors->get('email')" class="mt-1" />
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('Subject') }}</label>
                    <input type="text" name="subject"
                        value="{{ $emailSubject ?? '' }}"
                        class="w-full rounded-lg border-gray-300 focus:border-primary-800 focus:ring-primary-800" />
                </div>
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="block text-sm font-medium text-gray-700">{{ __('Message') }}</label>
                        @php
                            $sendTemplateType = $quote->status === \App\Models\Quote::STATUS_WON
                                ? \App\Services\EmailTemplateService::TYPE_ORDER_CONFIRMATION
                                : \App\Services\EmailTemplateService::TYPE_QUOTE;
                        @endphp
                        <a href="{{ route('email-templates.edit', $sendTemplateType) }}"
                            target="_blank"
                            class="text-xs text-primary-800 hover:underline">
                            <i class="ri-edit-line"></i> {{ __('Edit template') }}
                        </a>
                    </div>
                    <div x-ref="messageEditor"
                        contenteditable="true"
                        class="w-full max-h-48 overflow-y-auto rounded-lg border border-gray-300 focus:border-primary-800 focus:ring-primary-800 focus:outline-none px-3 py-2 text-sm bg-white prose prose-sm max-w-none">{!! $emailBodyHtml ?? '' !!}</div>
                    <input type="hidden" name="message" x-ref="messageInput" value="{{ $emailBodyHtml ?? '' }}" />
                </div>

                {{-- Per-quote open tracking — only when the dealership enabled it in
                     settings. GDPR: tick only if the client agreed to be tracked. --}}
                @if ($quote->company?->track_email_opens && ($sendType ?? 'quote') !== 'order_confirmation')
                    <label class="flex items-center gap-3 rounded-lg border border-gray-200 p-3 cursor-pointer hover:border-primary-300 transition">
                        <input type="hidden" name="track_opens" value="0" />
                        <input type="checkbox" name="track_opens" value="1" @checked(old('track_opens', $quote->track_opens))
                            class="rounded border-gray-300 text-primary-800 focus:ring-primary-800" />
                        <span class="text-sm font-medium text-gray-700">{{ __('Track opening') }}</span>
                    </label>
                @endif

                {{-- Attachments. The quote PDF is generated and attached on its
                     own; these are the extras a dealer adds by hand — photos of
                     the boat, a brochure, a spec sheet.

                     The picked files live in Alpine and the input's FileList is
                     rebuilt from them through a DataTransfer. That is what makes
                     "add some more" and "drop just that one" possible at all: a
                     native file input replaces its whole selection on every pick
                     and offers no way to remove a single entry.

                     The running total is shown because the limit that bites is
                     the mail server's, and finding out at send time after
                     picking six photos is a poor way to learn it. --}}
                <div x-data="{
                        items: [],
                        maxTotal: {{ \App\Services\QuoteEmailSender::ATTACH_TOTAL_BYTES }},
                        maxFile: {{ \App\Services\QuoteEmailSender::ATTACH_MAX_BYTES }},
                        maxCount: {{ \App\Services\QuoteEmailSender::ATTACH_MAX_COUNT }},
                        allowed: @js(\App\Services\QuoteEmailSender::ATTACH_EXTENSIONS),
                        dragging: false,
                        notice: '',

                        add(fileList) {
                            const rejected = [];

                            for (const file of Array.from(fileList || [])) {
                                if (this.items.length >= this.maxCount) {
                                    rejected.push(@js(__('no room left')));
                                    break;
                                }
                                const ext = file.name.split('.').pop().toLowerCase();
                                if (! this.allowed.includes(ext)) {
                                    rejected.push(file.name + ' — ' + @js(__('unsupported type')));
                                    continue;
                                }
                                if (file.size > this.maxFile) {
                                    rejected.push(file.name + ' — ' + @js(__('too large')));
                                    continue;
                                }
                                // The same file picked twice is a slip, not an intent.
                                if (this.items.some(i => i.file.name === file.name && i.file.size === file.size)) {
                                    continue;
                                }
                                this.items.push({
                                    file: file,
                                    url: file.type.indexOf('image/') === 0 ? URL.createObjectURL(file) : null,
                                });
                            }

                            this.notice = rejected.join(' · ');
                            this.sync();
                        },

                        remove(index) {
                            const gone = this.items.splice(index, 1)[0];
                            if (gone && gone.url) URL.revokeObjectURL(gone.url);
                            this.notice = '';
                            this.sync();
                        },

                        clear() {
                            this.items.forEach(i => { if (i.url) URL.revokeObjectURL(i.url); });
                            this.items = [];
                            this.notice = '';
                            this.sync();
                        },

                        // Push the list back onto the real input, so the form posts
                        // exactly what is listed here — no more, no less.
                        sync() {
                            const dt = new DataTransfer();
                            this.items.forEach(i => dt.items.add(i.file));
                            this.$refs.picker.files = dt.files;
                        },

                        get total() { return this.items.reduce((n, i) => n + i.file.size, 0); },
                        get tooBig() { return this.total > this.maxTotal; },

                        human(b) {
                            if (b < 1024) return b + ' B';
                            if (b < 1048576) return Math.round(b / 1024) + ' KB';
                            return (b / 1048576).toFixed(1) + ' MB';
                        },
                        icon(name) {
                            const n = name.toLowerCase();
                            if (n.endsWith('.pdf')) return 'ri-file-pdf-2-line';
                            if (/[.](docx?|odt|txt)$/.test(n)) return 'ri-file-text-line';
                            if (/[.](xlsx?|csv|ods)$/.test(n)) return 'ri-file-excel-2-line';
                            if (/[.](pptx?|odp)$/.test(n)) return 'ri-file-ppt-2-line';
                            if (/[.](zip|rar|7z)$/.test(n)) return 'ri-folder-zip-line';
                            return 'ri-file-3-line';
                        },
                    }">
                    <div class="flex items-center justify-between gap-2 mb-1">
                        <label class="block text-xs font-medium text-gray-700">
                            {{ __('Attachments') }}
                            <span class="text-gray-400 font-normal">{{ __('(optional)') }}</span>
                        </label>
                        <button type="button" x-show="items.length > 1" x-cloak x-on:click="clear()"
                            class="text-xs text-gray-500 hover:text-red-600">
                            {{ __('Remove all') }}
                        </button>
                    </div>

                    {{-- The real input stays in the form so the files post natively,
                         but it is never the thing the dealer clicks. --}}
                    <input type="file" name="attachments[]" multiple class="hidden" x-ref="picker"
                        accept="{{ collect(\App\Services\QuoteEmailSender::ATTACH_EXTENSIONS)->map(fn ($e) => '.' . $e)->implode(',') }}"
                        x-on:change="add($event.target.files)" />

                    <div x-on:click="$refs.picker.click()"
                        x-on:dragover.prevent="dragging = true"
                        x-on:dragleave.prevent="dragging = false"
                        x-on:drop.prevent="dragging = false; add($event.dataTransfer.files)"
                        :class="dragging
                            ? 'border-primary-800 bg-primary-50'
                            : 'border-gray-300 bg-gray-50 hover:border-primary-800 hover:bg-primary-50'"
                        class="cursor-pointer rounded-lg border border-dashed px-4 py-4 text-center transition-colors">
                        <i class="ri-attachment-2 text-xl text-gray-400 pointer-events-none"></i>
                        <p class="text-sm text-gray-600 mt-1 pointer-events-none">
                            <span class="font-medium text-primary-800">{{ __('Choose files') }}</span>
                            <span class="hidden sm:inline">{{ __('or drop them here') }}</span>
                        </p>
                        <p class="text-xs text-gray-400 mt-0.5 pointer-events-none">
                            {{ __('Images and documents, :count files max, :size MB each.', [
                                'count' => \App\Services\QuoteEmailSender::ATTACH_MAX_COUNT,
                                'size'  => (int) (\App\Services\QuoteEmailSender::ATTACH_MAX_BYTES / 1024 / 1024),
                            ]) }}
                        </p>
                    </div>

                    <p x-show="notice" x-cloak x-text="notice" class="text-xs text-red-600 mt-1.5"></p>

                    <template x-if="items.length">
                        <div class="mt-2 space-y-1.5">
                            <template x-for="(item, i) in items" :key="item.file.name + '|' + item.file.size">
                                <div class="flex items-center gap-2.5 rounded-lg border border-gray-200 bg-white px-2.5 py-2">
                                    <template x-if="item.url">
                                        <img :src="item.url" alt=""
                                            class="shrink-0 w-9 h-9 rounded object-cover border border-gray-200" />
                                    </template>
                                    <template x-if="! item.url">
                                        <span class="shrink-0 w-9 h-9 rounded bg-gray-100 text-gray-500 flex items-center justify-center">
                                            <i :class="icon(item.file.name)"></i>
                                        </span>
                                    </template>

                                    <span class="min-w-0 flex-1">
                                        <span class="block text-xs font-medium text-gray-900 truncate" x-text="item.file.name"></span>
                                        <span class="block text-xs text-gray-400" x-text="human(item.file.size)"></span>
                                    </span>

                                    <button type="button" x-on:click="remove(i)"
                                        :aria-label="@js(__('Remove')) + ' ' + item.file.name"
                                        class="shrink-0 w-7 h-7 inline-flex items-center justify-center rounded-lg text-gray-400 hover:text-red-600 hover:bg-red-50">
                                        <i class="ri-close-line"></i>
                                    </button>
                                </div>
                            </template>

                            <div class="flex items-center justify-between gap-2 pt-1 text-xs">
                                <span class="text-gray-500"
                                    x-text="items.length + ' / ' + maxCount + ' ' + (items.length === 1 ? @js(__('file')) : @js(__('files')))"></span>
                                <span :class="tooBig ? 'text-red-600 font-semibold' : 'text-gray-500'"
                                    x-text="human(total) + ' / ' + human(maxTotal)"></span>
                            </div>

                            <p x-show="tooBig" x-cloak class="text-xs text-red-600">
                                {{ __('Too large to send. Remove a file or send it separately.') }}
                            </p>
                        </div>
                    </template>

                    <x-input-error :messages="$errors->get('attachments')" class="mt-1" />
                    <x-input-error :messages="$errors->get('attachments.0')" class="mt-1" />
                </div>
            </div>

            <div class="shrink-0 px-5 py-4 border-t border-gray-100 bg-gray-50 flex items-center justify-end gap-2">
                <button type="button" @click="emailOpen = false"
                    class="px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-lg">
                    {{ __('Cancel') }}
                </button>
                <button type="submit"
                    class="inline-flex items-center gap-2 bg-primary-800 hover:bg-primary-900 text-white font-semibold px-5 py-2 rounded-lg text-sm transition">
                    <i class="{{ $sendUi['icon'] }}"></i> {{ $sendUi['button'] }}
                </button>
            </div>
        </form>
    </div>

    <style>[x-cloak] { display: none !important; }</style>
</div>
</x-app-layout>
