@php
    // The editor is shared by create + edit. In create mode the entire page
    // is one form so versions / options / equipment all save together with
    // the boat. In edit mode each tab has its own per-row inline forms,
    // which is faster for one-off price tweaks.
    $isNew       = ! $model->exists;
    $headerLabel = $isNew
        ? __('Add boat')
        : (($model->brand?->name ? $model->brand->name . ' · ' : '') . $model->name);
@endphp
<x-app-layout :title="$isNew ? __('Add boat') : $model->name" :header="$headerLabel">

    {{-- Toast --}}
    @if (session('status') || $errors->any())
        <div class="fixed top-20 right-6 z-50 space-y-2 w-full max-w-sm">
            @if (session('status'))
                <div x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 4000)"
                    x-transition.opacity
                    class="rounded-lg border border-emerald-200 bg-white shadow-lg px-4 py-3 flex items-start gap-3">
                    <i class="ri-checkbox-circle-fill text-emerald-600 text-xl shrink-0"></i>
                    <p class="flex-1 text-sm text-gray-800">{{ session('status') }}</p>
                </div>
            @endif
            @if ($errors->any())
                <div x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 7000)"
                    x-transition.opacity
                    class="rounded-lg border border-red-200 bg-white shadow-lg px-4 py-3 flex items-start gap-3">
                    <i class="ri-error-warning-fill text-red-600 text-xl shrink-0"></i>
                    <p class="flex-1 text-sm text-gray-800">{{ $errors->first() }}</p>
                </div>
            @endif
        </div>
    @endif

    <div class="mb-4 flex items-center gap-3 text-sm text-gray-500">
        <a href="{{ route('catalogue.models') }}" class="hover:text-primary-800">
            <i class="ri-arrow-left-line"></i> {{ __('Back to catalogue') }}
        </a>
        @if (! $isNew)
            <span>·</span>
            <span class="font-mono px-1.5 py-0.5 rounded bg-gray-100 text-gray-700">{{ $model->code }}</span>
            @if ($variants->isEmpty())
                <span class="px-1.5 py-0.5 rounded bg-amber-50 text-amber-700 text-[11px] font-semibold">{{ __('Draft') }}</span>
            @else
                <span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 text-[11px] font-semibold">{{ __('Active') }}</span>
            @endif
        @endif
    </div>

@if ($isNew)
    {{-- ════════════════════════════════════════════════════════════════
         CREATE MODE: one form wraps everything. Single Save persists
         boat + versions + options (custom & library) + equipment.
         ════════════════════════════════════════════════════════════════ --}}
    <form method="POST" action="{{ route('catalogue.models.store') }}"
          x-data="boatCreator()"
          @input="if ($event.target.name === 'name') boatName = $event.target.value"
          class="space-y-4">
        @csrf

        <div x-data="{ tab: 'boat' }">
            {{-- Tabs --}}
            <div class="mb-4 border-b border-gray-200 flex items-center gap-1 overflow-x-auto">
                <button type="button" @click="tab = 'boat'"
                    :class="tab === 'boat' ? 'border-primary-800 text-primary-900' : 'border-transparent text-gray-500 hover:text-gray-900'"
                    class="px-4 py-2.5 text-sm font-semibold border-b-2 transition whitespace-nowrap">
                    <i class="ri-sailboat-line"></i> {{ __('Boat') }}
                </button>
                <button type="button" @click="tab = 'versions'"
                    :class="tab === 'versions' ? 'border-primary-800 text-primary-900' : 'border-transparent text-gray-500 hover:text-gray-900'"
                    class="px-4 py-2.5 text-sm font-semibold border-b-2 transition whitespace-nowrap">
                    <i class="ri-list-check-2"></i> {{ __('Versions') }}
                    <span class="text-xs text-gray-400">(<span x-text="versions.length"></span>)</span>
                </button>
                <button type="button" @click="tab = 'options'"
                    :class="tab === 'options' ? 'border-primary-800 text-primary-900' : 'border-transparent text-gray-500 hover:text-gray-900'"
                    class="px-4 py-2.5 text-sm font-semibold border-b-2 transition whitespace-nowrap">
                    <i class="ri-add-circle-line"></i> {{ __('Options') }}
                </button>
            </div>

            {{-- Boat tab --}}
            <section x-show="tab === 'boat'" class="bg-white rounded-2xl border border-gray-200 p-6 space-y-5">
                @include('catalogue.partials._boat-fields', ['model' => $model, 'brands' => $brands])
            </section>

            {{-- Versions tab — Alpine repeater --}}
            <section x-show="tab === 'versions'" x-cloak class="bg-white rounded-2xl border border-gray-200 p-6">
                <h2 class="text-base font-semibold text-gray-900 mb-1">{{ __('Versions') }}</h2>
                <p class="text-xs text-gray-500 mb-4">{{ __('A version is a specific configuration (e.g. "2× 200HP"). Add at least one so you can sell this boat.') }}</p>

                <template x-for="(v, i) in versions" :key="i">
                    <div class="border border-gray-200 rounded-lg p-3 mb-3">
                        <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                            <div class="md:col-span-5">
                                <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('Version name') }} *</label>
                                <input type="text" :name="`versions[${i}][name]`" x-model="v.name"
                                    placeholder="{{ __('e.g. 2x 200HP') }}"
                                    class="w-full rounded-lg border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800" />
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('Public HT') }} *</label>
                                <input type="number" step="0.01" min="0" :name="`versions[${i}][base_price]`" x-model="v.base_price"
                                    class="w-full rounded-lg border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800" />
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('Cost') }}</label>
                                <x-catalogue.cost-field row="v" index="i" price="base_price" prefix="versions" />
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('Currency') }}</label>
                                <select :name="`versions[${i}][currency]`" x-model="v.currency"
                                    class="w-full rounded-lg border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800">
                                    <option value="EUR">EUR</option>
                                    <option value="USD">USD</option>
                                </select>
                            </div>
                            <div class="md:col-span-1">
                                <button type="button" @click="versions.splice(i, 1)"
                                    class="w-full inline-flex items-center justify-center px-3 py-2 text-xs font-medium bg-red-50 hover:bg-red-100 text-red-700 rounded-lg">
                                    <i class="ri-delete-bin-line"></i>
                                </button>
                            </div>
                        </div>

                        {{-- Equipment chips + add button --}}
                        <div class="mt-3 pt-3 border-t border-gray-100">
                            <div class="flex items-center justify-between mb-2">
                                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">
                                    {{ __('Included equipment') }}
                                    <span class="text-gray-400 normal-case font-normal">(<span x-text="v.equipment.length"></span>)</span>
                                </p>
                                <button type="button" @click="openEquipmentModal(i)"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium bg-primary-50 hover:bg-primary-100 text-primary-800 rounded-lg">
                                    <i class="ri-add-line"></i> {{ __('Add equipment') }}
                                </button>
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                <template x-for="(eq, ei) in v.equipment" :key="ei + '-' + eq">
                                    <span class="inline-flex items-center gap-1 px-2 py-1 rounded-full bg-emerald-50 text-emerald-800 text-xs border border-emerald-200 group">
                                        <i class="ri-check-line text-emerald-600"></i>
                                        <span x-text="eq"></span>
                                        <input type="hidden" :name="`versions[${i}][equipment][]`" :value="eq" />
                                        <button type="button" @click="v.equipment.splice(ei, 1)"
                                            class="opacity-50 hover:opacity-100 text-emerald-700 hover:text-red-600 ml-1">
                                            <i class="ri-close-line"></i>
                                        </button>
                                    </span>
                                </template>
                                <template x-if="v.equipment.length === 0">
                                    <span class="text-xs text-gray-400 italic">{{ __('No equipment yet.') }}</span>
                                </template>
                            </div>
                        </div>
                    </div>
                </template>

                <button type="button" @click="addVersion()"
                    class="text-sm font-medium text-primary-800 hover:underline mt-2">
                    <i class="ri-add-line"></i> {{ __('Add version') }}
                </button>

                {{-- Equipment modal — pre-checked current items, sortable, with a paste box for new items. --}}
                <div x-show="equipmentModalOpen" x-cloak x-transition.opacity
                    @keydown.escape.window="closeEquipmentModal()"
                    class="fixed inset-0 z-50 bg-gray-900/70 flex items-center justify-center p-4">
                    <div @click.outside="closeEquipmentModal()"
                        class="bg-white rounded-2xl w-full max-w-lg overflow-hidden shadow-2xl flex flex-col max-h-[90vh]">
                        <div class="px-5 py-4 border-b border-gray-100 flex items-center gap-3">
                            <span class="w-9 h-9 rounded-lg bg-primary-50 text-primary-800 flex items-center justify-center shrink-0">
                                <i class="ri-tools-line"></i>
                            </span>
                            <div class="flex-1 min-w-0">
                                <h3 class="font-semibold text-gray-900">{{ __('Included equipment') }}</h3>
                                <p class="text-xs text-gray-500">{{ __('Drag to reorder · untick to remove · paste below to add more.') }}</p>
                            </div>
                            <button type="button" @click="closeEquipmentModal()"
                                class="w-8 h-8 inline-flex items-center justify-center text-gray-500 hover:bg-gray-100 rounded-lg">
                                <i class="ri-close-line text-xl"></i>
                            </button>
                        </div>

                        <div class="p-5 space-y-4 overflow-y-auto">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 mb-2">
                                    {{ __('Current items') }} <span class="text-gray-400 font-normal normal-case">(<span x-text="equipmentWorkingList.length"></span>)</span>
                                </p>
                                <template x-if="equipmentWorkingList.length === 0">
                                    <p class="text-xs text-gray-400 italic">{{ __('No items yet — paste some below.') }}</p>
                                </template>
                                <ul x-ref="equipmentSortableList" class="space-y-1.5">
                                    <template x-for="(item, i) in equipmentWorkingList" :key="item.id">
                                        <li class="flex items-center gap-2 px-2 py-1.5 rounded border border-gray-200 bg-white"
                                            :data-id="item.id">
                                            <span class="cursor-grab active:cursor-grabbing text-gray-400 hover:text-gray-700 eq-handle">
                                                <i class="ri-draggable text-lg"></i>
                                            </span>
                                            <input type="checkbox" x-model="item.checked"
                                                class="rounded border-gray-300 text-primary-800 focus:ring-primary-800" />
                                            <span class="text-sm text-gray-800 flex-1 truncate"
                                                :class="item.checked ? '' : 'line-through text-gray-400'"
                                                x-text="item.label"></span>
                                        </li>
                                    </template>
                                </ul>
                            </div>

                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 mb-2">
                                    {{ __('Add more') }}
                                </p>
                                <textarea x-model="equipmentPasteBuffer" @input="promoteBufferLines()" rows="4"
                                    placeholder="{{ __('Bathing platform') }}&#10;{{ __('Bimini top') }}&#10;{{ __('Bow rail') }}"
                                    class="w-full rounded-lg border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800 font-mono"></textarea>
                                <p class="text-xs text-gray-500 mt-1">{{ __('Press Enter after each item to add it to the list above.') }}</p>
                            </div>
                        </div>

                        <div class="px-5 py-4 border-t border-gray-100 bg-gray-50 flex items-center justify-end gap-2">
                            <button type="button" @click="closeEquipmentModal()"
                                class="px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-lg">
                                {{ __('Cancel') }}
                            </button>
                            <button type="button" @click="confirmEquipmentPaste()"
                                class="inline-flex items-center gap-1 px-4 py-1.5 text-sm font-semibold bg-primary-800 hover:bg-primary-900 text-white rounded-lg">
                                <i class="ri-check-line"></i> {{ __('OK') }}
                            </button>
                        </div>
                    </div>
                </div>
            </section>

            {{-- Options tab --}}
            <section x-show="tab === 'options'" x-cloak class="space-y-4">
                {{-- Import from file. The boat has no id yet, so the file is
                     parsed server-side and the rows pre-fill the repeater
                     below — they save together with the boat. --}}
                <div class="bg-white rounded-2xl border border-gray-200 p-5 flex items-center justify-between gap-4 flex-wrap">
                    <div>
                        <h3 class="text-sm font-semibold text-gray-900 mb-1">{{ __('Import options from file') }}</h3>
                        <p class="text-xs text-gray-500">{{ __('Upload a CSV or Excel file — the rows are added to the list below, then saved with the boat.') }}</p>
                    </div>
                    <button type="button" @click="openImport()"
                        class="inline-flex items-center gap-1 px-3 py-2 text-sm font-medium bg-primary-50 hover:bg-primary-100 text-primary-800 rounded-lg">
                        <i class="ri-upload-2-line"></i> {{ __('Import options from file') }}
                    </button>
                </div>

                {{-- Custom options repeater. Imported rows land here too. --}}
                <div class="bg-white rounded-2xl border border-gray-200 p-5">
                    <h3 class="text-sm font-semibold text-gray-900 mb-3">{{ __('Custom options') }}</h3>

                    <template x-for="(o, i) in newOptions" :key="i">
                        <div class="border border-gray-200 rounded-lg p-3 mb-2">
                            <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                                <div class="md:col-span-3">
                                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('Category') }} *</label>
                                    <input type="text" :name="`new_options[${i}][category]`" x-model="o.category"
                                        placeholder="{{ __('e.g. Electronics') }}"
                                        class="w-full rounded-lg border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800" />
                                </div>
                                <div class="md:col-span-4">
                                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('Label') }} *</label>
                                    <input type="text" :name="`new_options[${i}][label]`" x-model="o.label"
                                        class="w-full rounded-lg border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800" />
                                </div>
                                <div class="md:col-span-2">
                                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('Public HT') }} *</label>
                                    <input type="number" step="0.01" :name="`new_options[${i}][price]`" x-model="o.price"
                                        class="w-full rounded-lg border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800" />
                                </div>
                                <div class="md:col-span-2">
                                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('Cost') }}</label>
                                    <x-catalogue.cost-field row="o" index="i" price="price" prefix="new_options" />
                                </div>
                                <div class="md:col-span-1">
                                    <button type="button" @click="newOptions.splice(i, 1)"
                                        class="w-full inline-flex items-center justify-center px-3 py-2 text-xs font-medium bg-red-50 hover:bg-red-100 text-red-700 rounded-lg">
                                        <i class="ri-delete-bin-line"></i>
                                    </button>
                                </div>
                            </div>
                            <div class="mt-2 flex items-center gap-2">
                                <label class="text-xs font-medium text-gray-500 shrink-0">{{ __('Reference') }}</label>
                                <input type="text" :name="`new_options[${i}][code]`" x-model="o.code" placeholder="{{ __('optional code') }}"
                                    class="w-full max-w-xs rounded-lg border-gray-300 text-sm py-1.5 focus:border-primary-800 focus:ring-primary-800" />
                            </div>
                        </div>
                    </template>

                    <button type="button" @click="addOption()"
                        class="text-sm font-medium text-primary-800 hover:underline mt-2">
                        <i class="ri-add-line"></i> {{ __('Add custom option') }}
                    </button>
                </div>

                {{-- Import-options modal (create mode). Parses the file server-
                     side and appends the rows to newOptions — no nested form,
                     the file input is unnamed so it never posts with the boat. --}}
                <div x-show="importOpen" x-cloak x-transition.opacity
                    @keydown.escape.window="importOpen = false"
                    class="fixed inset-0 z-50 bg-gray-900/70 flex items-center justify-center p-4">
                    <div @click.outside="importOpen = false"
                        class="bg-white rounded-2xl shadow-xl w-full max-w-lg max-h-[85vh] overflow-y-auto">
                        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-200">
                            <h3 class="font-semibold text-gray-900">{{ __('Import options for this boat') }}</h3>
                            <button type="button" @click="importOpen = false" class="text-gray-400 hover:text-gray-600">
                                <i class="ri-close-line text-xl"></i>
                            </button>
                        </div>
                        <div class="p-5 space-y-4">
                            <p class="text-sm text-gray-600">
                                {{ __('Expected columns:') }}
                                <span class="font-mono text-xs">FAMILLE, DESIGNATION, DESCRIPTION, PA HT, PA CURRENCY, PV HT, PV CURRENCY, TVA</span>.
                                {{ __('Prices in USD are converted to EUR automatically.') }}
                            </p>
                            <a href="{{ route('catalogue.options.template') }}"
                                class="inline-flex items-center gap-1 text-sm font-medium text-primary-800 hover:underline">
                                <i class="ri-download-2-line"></i> {{ __('Download template') }}
                            </a>

                            <input type="file" x-ref="importFile" accept=".csv,.txt,.xlsx,.xlsm"
                                class="block w-full text-sm text-gray-700 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-sm file:font-medium file:bg-primary-50 file:text-primary-800 hover:file:bg-primary-100" />

                            <template x-if="importErrors.length">
                                <div class="rounded-lg border border-red-200 bg-red-50 p-3 text-xs text-red-700 space-y-1 max-h-40 overflow-y-auto">
                                    <template x-for="(e, i) in importErrors" :key="i">
                                        <div x-text="e"></div>
                                    </template>
                                </div>
                            </template>

                            <div class="flex items-center justify-end gap-2 pt-2">
                                <button type="button" @click="importOpen = false"
                                    class="px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-lg">{{ __('Cancel') }}</button>
                                <button type="button" @click="runImport()" :disabled="importing"
                                    class="inline-flex items-center gap-1 px-4 py-2 text-sm font-semibold bg-primary-800 hover:bg-primary-900 text-white rounded-lg disabled:opacity-50">
                                    <span x-show="!importing"><i class="ri-upload-2-line"></i> {{ __('Import') }}</span>
                                    <span x-show="importing" x-cloak><i class="ri-loader-4-line animate-spin"></i> {{ __('Importing…') }}</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {{-- Single global Save button --}}
            <div class="mt-4 flex items-center justify-end gap-2">
                <a href="{{ route('catalogue.models') }}" class="px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-lg">{{ __('Cancel') }}</a>
                <button type="submit" :disabled="! boatName.trim()"
                    :title="! boatName.trim() ? '{{ __('Enter a boat name first') }}' : ''"
                    class="inline-flex items-center gap-1 px-4 py-2 text-sm font-semibold bg-primary-800 hover:bg-primary-900 text-white rounded-lg disabled:opacity-50 disabled:cursor-not-allowed">
                    <i class="ri-save-line"></i> {{ __('Create boat') }}
                </button>
            </div>
        </div>
    </form>

@else
    {{-- ════════════════════════════════════════════════════════════════
         EDIT MODE: each tab has its own per-row forms (one per variant /
         option). Faster for tweaking a single price without re-saving
         the whole boat.
         ════════════════════════════════════════════════════════════════ --}}
    <div x-data="{ tab: (new URLSearchParams(window.location.search)).get('tab') || 'boat', importOpen: false, spImportOpen: false }">
        <div class="mb-4 border-b border-gray-200 flex items-center gap-1 overflow-x-auto">
            <button type="button" @click="tab = 'boat'"
                :class="tab === 'boat' ? 'border-primary-800 text-primary-900' : 'border-transparent text-gray-500 hover:text-gray-900'"
                class="px-4 py-2.5 text-sm font-semibold border-b-2 transition whitespace-nowrap">
                <i class="ri-sailboat-line"></i> {{ __('Boat') }}
            </button>
            <button type="button" @click="tab = 'versions'"
                :class="tab === 'versions' ? 'border-primary-800 text-primary-900' : 'border-transparent text-gray-500 hover:text-gray-900'"
                class="px-4 py-2.5 text-sm font-semibold border-b-2 transition whitespace-nowrap">
                <i class="ri-list-check-2"></i> {{ __('Versions') }} <span class="text-xs text-gray-400">({{ $variants->count() }})</span>
            </button>
            <button type="button" @click="tab = 'options'"
                :class="tab === 'options' ? 'border-primary-800 text-primary-900' : 'border-transparent text-gray-500 hover:text-gray-900'"
                class="px-4 py-2.5 text-sm font-semibold border-b-2 transition whitespace-nowrap">
                <i class="ri-add-circle-line"></i> {{ __('Options') }} <span class="text-xs text-gray-400">({{ $options->count() }})</span>
            </button>
            <button type="button" @click="tab = 'spare-parts'"
                :class="tab === 'spare-parts' ? 'border-primary-800 text-primary-900' : 'border-transparent text-gray-500 hover:text-gray-900'"
                class="px-4 py-2.5 text-sm font-semibold border-b-2 transition whitespace-nowrap">
                <i class="ri-tools-fill"></i> {{ __('Spare parts') }} <span class="text-xs text-gray-400">({{ $spareParts->count() }})</span>
            </button>
        </div>

        {{-- ════════ ONE form: saving persists boat + versions + options ════════ --}}
        <form method="POST" action="{{ route('catalogue.models.save-all', $model->_id) }}">
            @csrf @method('PATCH')
            <input type="hidden" name="active_tab" :value="tab" />

        {{-- Boat tab --}}
        <section x-show="tab === 'boat'" class="space-y-4">
            <div class="bg-white rounded-2xl border border-gray-200 p-6 space-y-5">
                @include('catalogue.partials._boat-fields', ['model' => $model, 'brands' => $brands])
            </div>
        </section>

        {{-- Versions tab — one form, bulk "Save versions" --}}
        @php
            $initialVersions = $variants->map(fn ($v) => [
                'id'         => (string) $v->_id,
                'name'       => $v->name,
                'base_price' => (float) $v->base_price,
                'cost'       => (float) ($v->cost ?? 0),
                'cost_mode'  => $v->cost_mode ?? 'amount',
                'cost_pct'   => $v->cost_pct !== null ? (float) $v->cost_pct : '',
                'currency'   => $v->currency ?? 'EUR',
                'equipment'  => collect($v->included_equipment ?? [])
                    ->map(fn ($e) => is_array($e) ? ($e['label'] ?? '') : (string) $e)
                    ->filter()->values()->all(),
            ])->values();
        @endphp
        <section x-show="tab === 'versions'" x-cloak class="space-y-4"
            x-data="versionsBulk(@js($initialVersions))">
            <div class="bg-white rounded-2xl border border-gray-200 p-6">
                <h2 class="text-base font-semibold text-gray-900 mb-1">{{ __('Versions') }}</h2>
                <p class="text-xs text-gray-500 mb-4">{{ __('Add the versions you sell and edit them inline. Everything is saved together with the Save button at the bottom.') }}</p>

                    <template x-for="(v, i) in versions" :key="i">
                        <div class="border border-gray-200 rounded-lg p-3 mb-3">
                            <input type="hidden" :name="`versions[${i}][id]`" :value="v.id" />
                            <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                                <div class="md:col-span-5">
                                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('Version name') }} *</label>
                                    <input type="text" :name="`versions[${i}][name]`" x-model="v.name" required
                                        placeholder="{{ __('e.g. 2x 200HP') }}"
                                        class="w-full rounded-lg border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800" />
                                </div>
                                <div class="md:col-span-2">
                                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('Public HT') }} *</label>
                                    <input type="number" step="0.01" min="0" :name="`versions[${i}][base_price]`" x-model="v.base_price" required
                                        class="w-full rounded-lg border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800" />
                                </div>
                                <div class="md:col-span-2">
                                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('Cost') }}</label>
                                    <x-catalogue.cost-field row="v" index="i" price="base_price" prefix="versions" />
                                </div>
                                <div class="md:col-span-2">
                                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('Currency') }}</label>
                                    <select :name="`versions[${i}][currency]`" x-model="v.currency"
                                        class="w-full rounded-lg border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800">
                                        <option value="EUR">EUR</option>
                                        <option value="USD">USD</option>
                                    </select>
                                </div>
                                <div class="md:col-span-1">
                                    <button type="button" @click="removeVersion(i)"
                                        class="w-full inline-flex items-center justify-center px-3 py-2 text-xs font-medium bg-red-50 hover:bg-red-100 text-red-700 rounded-lg"
                                        title="{{ __('Remove') }}">
                                        <i class="ri-delete-bin-line"></i>
                                    </button>
                                </div>
                            </div>

                            {{-- Equipment chips + add (hidden inputs post with the form) --}}
                            <div class="mt-3 pt-3 border-t border-gray-100">
                                <div class="flex items-center justify-between mb-2">
                                    <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">
                                        {{ __('Included equipment') }}
                                        <span class="text-gray-400 normal-case font-normal">(<span x-text="v.equipment.length"></span>)</span>
                                    </p>
                                    <button type="button" @click="openModal(i)"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium bg-primary-50 hover:bg-primary-100 text-primary-800 rounded-lg">
                                        <i class="ri-add-line"></i> {{ __('Add equipment') }}
                                    </button>
                                </div>
                                <div class="flex flex-wrap gap-1.5">
                                    <template x-for="(eq, ei) in v.equipment" :key="ei + '-' + eq">
                                        <span class="inline-flex items-center gap-1 px-2 py-1 rounded-full bg-emerald-50 text-emerald-800 text-xs border border-emerald-200">
                                            <i class="ri-check-line text-emerald-600"></i>
                                            <span x-text="eq"></span>
                                            <input type="hidden" :name="`versions[${i}][equipment][]`" :value="eq" />
                                            <button type="button" @click="v.equipment.splice(ei, 1)"
                                                class="opacity-50 hover:opacity-100 text-emerald-700 hover:text-red-600 ml-1">
                                                <i class="ri-close-line"></i>
                                            </button>
                                        </span>
                                    </template>
                                    <template x-if="v.equipment.length === 0">
                                        <span class="text-xs text-gray-400 italic">{{ __('No equipment yet.') }}</span>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </template>

                    <template x-if="versions.length === 0">
                        <p class="text-sm text-gray-500 italic mb-3">{{ __('No versions yet — add the first one below.') }}</p>
                    </template>

                    <button type="button" @click="addVersion()"
                        class="text-sm font-medium text-primary-800 hover:underline mt-1">
                        <i class="ri-add-line"></i> {{ __('Add version') }}
                    </button>
            </div>

            {{-- Shared equipment modal — single instance per section. Shows
                 the current items pre-checked + sortable, plus a paste box
                 for new entries. Commit overwrites the target's list with
                 the modal's working copy so reorders + removals are saved
                 together. --}}
            <div x-show="modalOpen" x-cloak x-transition.opacity
                @keydown.escape.window="closeModal()"
                class="fixed inset-0 z-50 bg-gray-900/70 flex items-center justify-center p-4">
                <div @click.outside="closeModal()"
                    class="bg-white rounded-2xl w-full max-w-lg overflow-hidden shadow-2xl flex flex-col max-h-[90vh]">
                    <div class="px-5 py-4 border-b border-gray-100 flex items-center gap-3">
                        <span class="w-9 h-9 rounded-lg bg-primary-50 text-primary-800 flex items-center justify-center shrink-0">
                            <i class="ri-tools-line"></i>
                        </span>
                        <div class="flex-1 min-w-0">
                            <h3 class="font-semibold text-gray-900">{{ __('Included equipment') }}</h3>
                            <p class="text-xs text-gray-500">{{ __('Drag to reorder · untick to remove · paste below to add more.') }}</p>
                        </div>
                        <button type="button" @click="closeModal()"
                            class="w-8 h-8 inline-flex items-center justify-center text-gray-500 hover:bg-gray-100 rounded-lg">
                            <i class="ri-close-line text-xl"></i>
                        </button>
                    </div>

                    <div class="p-5 space-y-4 overflow-y-auto">
                        {{-- Existing items, sortable --}}
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 mb-2">
                                {{ __('Current items') }} <span class="text-gray-400 font-normal normal-case">(<span x-text="workingList.length"></span>)</span>
                            </p>
                            <template x-if="workingList.length === 0">
                                <p class="text-xs text-gray-400 italic">{{ __('No items yet — paste some below.') }}</p>
                            </template>
                            <ul x-ref="sortableList" class="space-y-1.5">
                                <template x-for="(item, i) in workingList" :key="item.id">
                                    <li class="flex items-center gap-2 px-2 py-1.5 rounded border border-gray-200 bg-white"
                                        :data-id="item.id">
                                        <span class="cursor-grab active:cursor-grabbing text-gray-400 hover:text-gray-700 eq-handle">
                                            <i class="ri-draggable text-lg"></i>
                                        </span>
                                        <input type="checkbox" x-model="item.checked"
                                            class="rounded border-gray-300 text-primary-800 focus:ring-primary-800" />
                                        <span class="text-sm text-gray-800 flex-1 truncate"
                                            :class="item.checked ? '' : 'line-through text-gray-400'"
                                            x-text="item.label"></span>
                                    </li>
                                </template>
                            </ul>
                        </div>

                        {{-- Paste box for new items --}}
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 mb-2">
                                {{ __('Add more') }}
                            </p>
                            <textarea x-model="pasteBuffer" @input="promoteBufferLines()" rows="4"
                                placeholder="{{ __('Bathing platform') }}&#10;{{ __('Bimini top') }}&#10;{{ __('Bow rail') }}"
                                class="w-full rounded-lg border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800 font-mono"></textarea>
                            <p class="text-xs text-gray-500 mt-1">{{ __('Press Enter after each item to add it to the list above.') }}</p>
                        </div>
                    </div>

                    <div class="px-5 py-4 border-t border-gray-100 bg-gray-50 flex items-center justify-end gap-2">
                        <button type="button" @click="closeModal()"
                            class="px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-lg">
                            {{ __('Cancel') }}
                        </button>
                        <button type="button" @click="commit()"
                            class="inline-flex items-center gap-1 px-4 py-1.5 text-sm font-semibold bg-primary-800 hover:bg-primary-900 text-white rounded-lg">
                            <i class="ri-check-line"></i> {{ __('OK') }}
                        </button>
                    </div>
                </div>
            </div>
        </section>

        {{-- Options tab --}}
        <section x-show="tab === 'options'" x-cloak class="space-y-4">

            @php $importResult = session('import_result'); @endphp
            @if ($importResult && ! empty($importResult['errors']))
                <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    <p class="font-medium mb-2">
                        {{ __(':count row(s) could not be imported', ['count' => count($importResult['errors'])]) }}:
                    </p>
                    <ul class="list-disc list-inside space-y-0.5 text-xs">
                        @foreach (array_slice($importResult['errors'], 0, 20) as $err)
                            <li>{{ __('Row') }} {{ $err['row'] }} — {{ $err['message'] }}</li>
                        @endforeach
                        @if (count($importResult['errors']) > 20)
                            <li class="italic">{{ __('…and :count more', ['count' => count($importResult['errors']) - 20]) }}</li>
                        @endif
                    </ul>
                </div>
            @endif

            <div class="flex items-center justify-end gap-2">
                <a href="{{ route('catalogue.options.export-for-boat', $model->_id) }}"
                    class="inline-flex items-center gap-1 px-3 py-2 text-sm font-medium bg-white hover:bg-gray-50 text-gray-800 border border-gray-300 rounded-lg">
                    <i class="ri-download-2-line"></i> {{ __('Export options to file') }}
                </a>
                <button type="button" @click="importOpen = true"
                    class="inline-flex items-center gap-1 px-3 py-2 text-sm font-medium bg-white hover:bg-gray-50 text-gray-800 border border-gray-300 rounded-lg">
                    <i class="ri-upload-2-line"></i> {{ __('Import options from file') }}
                </button>
            </div>

            {{-- Import-options modal (scoped to this boat).
                 Teleported to <body> so it escapes any ancestor with a
                 transform / filter — otherwise position:fixed gets re-
                 anchored to that ancestor (Chromium behaviour) and the
                 overlay only covers part of the viewport. --}}
            <template x-teleport="body">
            <div x-show="importOpen" x-cloak x-transition.opacity
                @keydown.escape.window="importOpen = false"
                class="fixed inset-0 z-50 bg-gray-900/70 flex items-center justify-center p-4">
                <div @click.outside="importOpen = false"
                    class="bg-white rounded-2xl w-full max-w-lg overflow-hidden shadow-2xl">
                    <div class="px-5 py-4 border-b border-gray-100 flex items-center gap-3">
                        <span class="w-9 h-9 rounded-lg bg-primary-50 text-primary-800 flex items-center justify-center shrink-0">
                            <i class="ri-upload-2-line"></i>
                        </span>
                        <div class="flex-1 min-w-0">
                            <h3 class="font-semibold text-gray-900">{{ __('Import options for this boat') }}</h3>
                            <p class="text-xs text-gray-500 truncate">{{ $model->name }}</p>
                        </div>
                        <button type="button" @click="importOpen = false"
                            class="w-8 h-8 inline-flex items-center justify-center text-gray-500 hover:bg-gray-100 rounded-lg">
                            <i class="ri-close-line text-xl"></i>
                        </button>
                    </div>

                    <div class="p-5 space-y-4">
                        <div class="rounded-lg border border-primary-200 bg-primary-50/40 px-4 py-3">
                            <p class="text-sm font-semibold text-primary-900 mb-1">
                                <i class="ri-information-line"></i> {{ __('Need a template?') }}
                            </p>
                            <p class="text-xs text-gray-700 mb-2">
                                {{ __('Download the sample file, fill in your options, then upload it back here.') }}
                            </p>
                            <a href="{{ route('catalogue.options.template-for-boat', $model->_id) }}"
                                class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-semibold bg-white border border-primary-200 hover:bg-primary-50 text-primary-800 rounded-lg">
                                <i class="ri-download-2-line"></i> {{ __('Download template (XLSX)') }}
                            </a>
                        </div>

                        <form method="POST" action="{{ route('catalogue.options.import-for-boat', $model->_id) }}"
                            enctype="multipart/form-data"
                            class="space-y-3"
                            x-data="{ filename: '', submitting: false, helpOpen: false }"
                            @submit="submitting = true">
                            @csrf
                            <div>
                                <div class="flex items-center gap-1.5 mb-1">
                                    <label class="block text-sm font-medium text-gray-700">{{ __('File') }} <span class="text-red-500">*</span></label>
                                    <div class="relative" @mouseleave="helpOpen = false">
                                        <button type="button"
                                            @mouseenter="helpOpen = true"
                                            @click="helpOpen = !helpOpen"
                                            class="w-4 h-4 inline-flex items-center justify-center rounded-full bg-gray-200 hover:bg-primary-100 text-gray-600 hover:text-primary-800 text-[10px] font-bold transition"
                                            aria-label="{{ __('What columns does the file need?') }}">
                                            ?
                                        </button>
                                        <div x-show="helpOpen" x-cloak x-transition.opacity
                                            class="absolute left-0 top-6 z-10 w-80 bg-gray-900 text-white rounded-lg shadow-xl p-3 text-xs">
                                            <p class="font-semibold mb-1.5">{{ __('Expected columns') }}</p>
                                            <ul class="space-y-0.5 text-white/90">
                                                <li><span class="font-mono text-primary-200">FAMILLE</span> — {{ __('required, category') }}</li>
                                                <li><span class="font-mono text-primary-200">DESIGNATION</span> — {{ __('required, option name') }}</li>
                                                <li><span class="font-mono text-primary-200">DESCRIPTION</span> — {{ __('optional; omit the column to keep existing descriptions') }}</li>
                                                <li><span class="font-mono text-primary-200">PA HT</span> — {{ __('optional, purchase cost') }}</li>
                                                <li><span class="font-mono text-primary-200">PA CURRENCY</span> — {{ __('optional, EUR or USD (defaults EUR)') }}</li>
                                                <li><span class="font-mono text-primary-200">PV HT</span> — {{ __('required, selling price HT') }}</li>
                                                <li><span class="font-mono text-primary-200">PV CURRENCY</span> — {{ __('optional, EUR or USD (defaults EUR)') }}</li>
                                                <li><span class="font-mono text-primary-200">TVA</span> — {{ __('optional, defaults to 20') }}</li>
                                            </ul>
                                            <p class="text-white/70 mt-2 pt-2 border-t border-white/10">
                                                {{ __('USD amounts are converted to EUR at the current ECB rate. Re-uploading the same file with new prices updates existing options; renaming an option creates a new one.') }}
                                            </p>
                                        </div>
                                    </div>
                                </div>
                                <input type="file" name="file" required
                                    accept=".csv,.xlsx,.xlsm,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel"
                                    @change="filename = $event.target.files[0]?.name || ''"
                                    class="w-full text-sm file:mr-3 file:px-3 file:py-1.5 file:rounded-lg file:border-0 file:bg-primary-50 file:text-primary-800 file:font-semibold hover:file:bg-primary-100" />
                                <p class="text-xs text-gray-500 mt-1">{{ __('CSV or XLSX. Max 10 MB. Up to 5000 rows.') }}</p>
                                <x-input-error :messages="$errors->get('file')" class="mt-1" />
                            </div>

                            <div class="flex items-center justify-end gap-2 pt-2">
                                <button type="button" @click="importOpen = false"
                                    class="px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-lg">
                                    {{ __('Cancel') }}
                                </button>
                                <button type="submit" :disabled="submitting"
                                    class="inline-flex items-center gap-1 px-4 py-2 text-sm font-semibold bg-primary-800 hover:bg-primary-900 text-white rounded-lg disabled:opacity-50">
                                    <span x-show="!submitting"><i class="ri-upload-2-line"></i> {{ __('Import') }}</span>
                                    <span x-show="submitting" x-cloak><i class="ri-loader-4-line animate-spin"></i> {{ __('Importing…') }}</span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            </template>

            {{-- Per-boat options list — one form, bulk "Save options" --}}
            @php
                $initialOptions = $options->map(fn ($o) => [
                    'id'          => (string) $o->_id,
                    'category'    => $o->category,
                    'label'       => $o->label,
                    'code'        => $o->code ?? '',
                    'description' => $o->description ?? '',
                    'price'       => (float) $o->price,
                    'cost'        => (float) ($o->cost ?? 0),
                    'cost_mode'   => $o->cost_mode ?? 'amount',
                    'cost_pct'    => $o->cost_pct !== null ? (float) $o->cost_pct : '',
                    'currency'    => $o->currency ?? 'EUR',
                ])->values();
            @endphp
            <div class="bg-white rounded-2xl border border-gray-200 p-6" x-data="optionsBulk(@js($initialOptions))"
                 x-init="$nextTick(() => initSortable())">
                <h2 class="text-base font-semibold text-gray-900 mb-1">{{ __('Options on this boat') }}</h2>
                <p class="text-xs text-gray-500 mb-4">{{ __('Add options and set prices. Drag the handle to reorder. USD amounts convert to EUR on save. Everything is saved together with the Save button at the bottom.') }}</p>

                    {{-- Select-all + mass delete --}}
                    <div class="flex items-center justify-between mb-3" x-show="options.length > 0" x-cloak>
                        <label class="inline-flex items-center gap-2 text-sm text-gray-700 cursor-pointer">
                            <input type="checkbox" @change="toggleAll($event)" :checked="allChecked"
                                class="rounded border-gray-300 text-primary-800 focus:ring-primary-800" />
                            {{ __('Select all') }}
                        </label>
                        <button type="button" x-show="selected.length > 0" x-cloak @click="deleteSelected()"
                            class="inline-flex items-center gap-1 px-3 py-1.5 text-sm font-medium bg-red-50 hover:bg-red-100 text-red-700 rounded-lg">
                            <i class="ri-delete-bin-line"></i> {{ __('Delete selected') }} (<span x-text="selected.length"></span>)
                        </button>
                    </div>

                    <div x-ref="optionsList">
                    <template x-for="(o, i) in options" :key="o._k">
                        <div :data-k="o._k" class="border border-gray-200 rounded-lg p-3 mb-2 flex items-start gap-2">
                            <input type="checkbox" :value="o._k" x-model="selected" title="{{ __('Select') }}"
                                class="mt-7 shrink-0 rounded border-gray-300 text-primary-800 focus:ring-primary-800" />
                            <button type="button" tabindex="-1" title="{{ __('Drag to reorder') }}"
                                class="opt-handle cursor-grab text-gray-400 hover:text-gray-600 pt-7 shrink-0">
                                <i class="ri-draggable text-lg"></i>
                            </button>
                            {{-- Wrapper so the description can sit BELOW the field
                                 grid at full width. It used to be a grid child with
                                 md:col-span-12, but that class isn't in the compiled
                                 CSS bundle (col-span-12 is absent entirely), so it
                                 collapsed to a single narrow column. --}}
                            <div class="flex-1 min-w-0">
                            <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                                <input type="hidden" :name="`options[${i}][id]`" :value="o.id" />
                                <div class="md:col-span-3">
                                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('Category') }} *</label>
                                    <input type="text" :name="`options[${i}][category]`" x-model="o.category" required placeholder="{{ __('e.g. Electronics') }}"
                                        class="w-full rounded-lg border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800" />
                                </div>
                                <div class="md:col-span-3">
                                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('Label') }} *</label>
                                    <input type="text" :name="`options[${i}][label]`" x-model="o.label" required
                                        class="w-full rounded-lg border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800" />
                                </div>
                                <div class="md:col-span-2">
                                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('Public HT') }} *</label>
                                    <input type="number" step="0.01" :name="`options[${i}][price]`" x-model="o.price" required
                                        class="w-full rounded-lg border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800" />
                                </div>
                                <div class="md:col-span-2">
                                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('Cost') }}</label>
                                    <x-catalogue.cost-field row="o" index="i" price="price" prefix="options" />
                                </div>
                                <div class="md:col-span-1">
                                    <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('Currency') }}</label>
                                    <select :name="`options[${i}][currency]`" x-model="o.currency"
                                        class="w-full rounded-lg border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800">
                                        <option value="EUR">EUR</option>
                                        <option value="USD">USD</option>
                                    </select>
                                </div>
                                <div class="md:col-span-1">
                                    <button type="button" @click="removeOption(i)"
                                        class="w-full inline-flex items-center justify-center px-3 py-2 text-xs font-medium bg-red-50 hover:bg-red-100 text-red-700 rounded-lg"
                                        title="{{ __('Remove') }}">
                                        <i class="ri-delete-bin-line"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="mt-2 flex items-center gap-2">
                                <label class="text-xs font-medium text-gray-500 shrink-0">{{ __('Reference') }}</label>
                                <input type="text" :name="`options[${i}][code]`" x-model="o.code" placeholder="{{ __('optional code') }}"
                                    class="w-full max-w-xs rounded-lg border-gray-300 text-sm py-1.5 focus:border-primary-800 focus:ring-primary-800" />
                            </div>

                            {{-- Per-row description toggle. Most options don't
                                 need one, so the textarea stays collapsed until
                                 this row asks for it; rows that already carry
                                 text open expanded (see _showDesc seeding). When
                                 collapsed the textarea is only hidden, never
                                 removed, so its value still posts. --}}
                            <button type="button" @click="o._showDesc = ! o._showDesc"
                                :class="o._showDesc ? 'border-primary-200 bg-primary-50 text-primary-800' : 'border-gray-200 bg-white text-gray-600 hover:text-gray-900 hover:border-gray-300'"
                                class="mt-2 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border text-xs font-medium transition">
                                <i class="ri-file-text-line"></i>
                                <span x-text="o._showDesc
                                    ? @js(__('Hide description'))
                                    : ((o.description || '').trim().length ? @js(__('Edit description')) : @js(__('Add a description')))"></span>
                                {{-- Dot marks rows that already carry text while collapsed. --}}
                                <span x-show="! o._showDesc && (o.description || '').trim().length" x-cloak
                                    class="w-1.5 h-1.5 rounded-full bg-primary-800"></span>
                            </button>

                            <div class="mt-2" x-show="o._showDesc" x-cloak>
                                <textarea :name="`options[${i}][description]`" x-model="o.description" rows="3"
                                    placeholder="{{ __('Detail shown under this option on the quote — e.g. what the pack includes.') }}"
                                    class="block w-full rounded-lg border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800"></textarea>
                            </div>
                            </div>
                        </div>
                    </template>
                    </div>

                    <template x-if="options.length === 0">
                        <p class="text-sm text-gray-500 italic mb-3">{{ __('No options yet — import a file or add a custom one below.') }}</p>
                    </template>

                    <button type="button" @click="addOption()"
                        class="text-sm font-medium text-primary-800 hover:underline mt-1">
                        <i class="ri-add-line"></i> {{ __('Add custom option') }}
                    </button>
            </div>
        </section>

        {{-- Spare parts tab — after-sales replacement parts for this model. --}}
        <section x-show="tab === 'spare-parts'" x-cloak class="space-y-4">
            <div class="flex items-center justify-end gap-2">
                <a href="{{ route('catalogue.spare-parts.export-for-boat', $model->_id) }}"
                    class="inline-flex items-center gap-1 px-3 py-2 text-sm font-medium bg-white hover:bg-gray-50 text-gray-800 border border-gray-300 rounded-lg">
                    <i class="ri-download-2-line"></i> {{ __('Export spare parts') }}
                </a>
                <button type="button" @click="spImportOpen = true"
                    class="inline-flex items-center gap-1 px-3 py-2 text-sm font-medium bg-white hover:bg-gray-50 text-gray-800 border border-gray-300 rounded-lg">
                    <i class="ri-upload-2-line"></i> {{ __('Import spare parts') }}
                </button>
            </div>

            {{-- Import modal — its own form, posted straight to the server. --}}
            <template x-teleport="body">
            <div x-show="spImportOpen" x-cloak x-transition.opacity @keydown.escape.window="spImportOpen = false"
                class="fixed inset-0 z-50 bg-gray-900/70 flex items-center justify-center p-4">
                <div @click.outside="spImportOpen = false" class="bg-white rounded-2xl w-full max-w-lg overflow-hidden shadow-2xl">
                    <div class="px-5 py-4 border-b border-gray-100 flex items-center gap-3">
                        <span class="w-9 h-9 rounded-lg bg-primary-50 text-primary-800 flex items-center justify-center shrink-0"><i class="ri-upload-2-line"></i></span>
                        <div class="flex-1 min-w-0">
                            <h3 class="font-semibold text-gray-900">{{ __('Import spare parts') }}</h3>
                            <p class="text-xs text-gray-500 truncate">{{ $model->name }}</p>
                        </div>
                        <button type="button" @click="spImportOpen = false" class="w-8 h-8 inline-flex items-center justify-center text-gray-500 hover:bg-gray-100 rounded-lg"><i class="ri-close-line text-xl"></i></button>
                    </div>
                    <div class="p-5 space-y-4">
                        <div class="rounded-lg border border-primary-200 bg-primary-50/40 px-4 py-3">
                            <p class="text-sm font-semibold text-primary-900 mb-1"><i class="ri-information-line"></i> {{ __('Need a template?') }}</p>
                            <p class="text-xs text-gray-700 mb-2">{{ __('Columns: REFERENCE, DESIGNATION, CATEGORIE, PRIX ACHAT HT, PRIX VENTE HT, TVA, DEVISE. Rows matching a reference are updated.') }}</p>
                            <a href="{{ route('catalogue.spare-parts.template-for-boat', $model->_id) }}"
                                class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-semibold bg-white border border-primary-200 hover:bg-primary-50 text-primary-800 rounded-lg">
                                <i class="ri-download-2-line"></i> {{ __('Download template (XLSX)') }}
                            </a>
                        </div>
                        <form method="POST" action="{{ route('catalogue.spare-parts.import-for-boat', $model->_id) }}" enctype="multipart/form-data"
                            class="space-y-3" x-data="{ submitting: false }" @submit="submitting = true">
                            @csrf
                            <input type="file" name="file" required accept=".csv,.xlsx,.xlsm,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel"
                                class="w-full text-sm file:mr-3 file:px-3 file:py-1.5 file:rounded-lg file:border-0 file:bg-primary-50 file:text-primary-800 file:font-semibold hover:file:bg-primary-100" />
                            <p class="text-xs text-gray-500">{{ __('CSV or XLSX. Max 10 MB. Up to 5000 rows.') }}</p>
                            <x-input-error :messages="$errors->get('file')" class="mt-1" />
                            <div class="flex items-center justify-end gap-2 pt-2">
                                <button type="button" @click="spImportOpen = false" class="px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-lg">{{ __('Cancel') }}</button>
                                <button type="submit" :disabled="submitting" class="inline-flex items-center gap-1 px-4 py-2 text-sm font-semibold bg-primary-800 hover:bg-primary-900 text-white rounded-lg disabled:opacity-50">
                                    <span x-show="!submitting"><i class="ri-upload-2-line"></i> {{ __('Import') }}</span>
                                    <span x-show="submitting" x-cloak><i class="ri-loader-4-line animate-spin"></i> {{ __('Importing…') }}</span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            </template>

            @php
                $initialSpareParts = $spareParts->map(fn ($s) => [
                    'id'        => (string) $s->_id,
                    'reference' => $s->reference ?? '',
                    'label'     => $s->label,
                    'category'  => $s->category ?? '',
                    'price'     => (float) $s->price,
                    'cost'      => (float) ($s->cost ?? 0),
                    'cost_mode' => $s->cost_mode ?? 'amount',
                    'cost_pct'  => $s->cost_pct !== null ? (float) $s->cost_pct : '',
                    'currency'  => $s->currency ?? 'EUR',
                ])->values();
                $spareCategories = $spareParts->pluck('category')->map(fn ($c) => trim((string) $c))->filter()->unique()->values();
            @endphp
            <datalist id="sp-categories">@foreach ($spareCategories as $c)<option value="{{ $c }}">@endforeach</datalist>

            <div class="bg-white rounded-2xl border border-gray-200 p-6" x-data="sparePartsBulk(@js($initialSpareParts))">
                <h2 class="text-base font-semibold text-gray-900 mb-1">{{ __('Spare parts') }}</h2>
                <p class="text-xs text-gray-500 mb-4">{{ __('Replacement parts for this model. They appear in a spare-parts quote. Everything is saved together with the Save button at the bottom.') }}</p>

                <template x-for="(s, i) in parts" :key="s._k">
                    <div class="border border-gray-200 rounded-lg p-3 mb-2">
                        <input type="hidden" :name="`spare_parts[${i}][id]`" :value="s.id" />
                        <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                            <div class="md:col-span-2">
                                <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('Reference') }}</label>
                                <input type="text" :name="`spare_parts[${i}][reference]`" x-model="s.reference" placeholder="{{ __('part no.') }}"
                                    class="w-full rounded-lg border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800" />
                            </div>
                            <div class="md:col-span-4">
                                <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('Name') }} *</label>
                                <input type="text" :name="`spare_parts[${i}][label]`" x-model="s.label" required
                                    class="w-full rounded-lg border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800" />
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('Category') }}</label>
                                <input type="text" :name="`spare_parts[${i}][category]`" x-model="s.category" list="sp-categories"
                                    class="w-full rounded-lg border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800" />
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('Public HT') }} *</label>
                                <input type="number" step="0.01" :name="`spare_parts[${i}][price]`" x-model="s.price" required
                                    class="w-full rounded-lg border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800" />
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('Currency') }}</label>
                                <select :name="`spare_parts[${i}][currency]`" x-model="s.currency"
                                    class="w-full rounded-lg border-gray-300 text-sm focus:border-primary-800 focus:ring-primary-800">
                                    <option value="EUR">EUR</option>
                                    <option value="USD">USD</option>
                                </select>
                            </div>
                        </div>
                        <div class="mt-2 flex items-end gap-3">
                            <div class="w-full max-w-[220px]">
                                <label class="block text-xs font-medium text-gray-700 mb-1">{{ __('Cost') }}</label>
                                <x-catalogue.cost-field row="s" index="i" price="price" prefix="spare_parts" />
                            </div>
                            <button type="button" @click="removePart(i)" title="{{ __('Remove') }}"
                                class="ml-auto inline-flex items-center justify-center px-3 py-2 text-xs font-medium bg-red-50 hover:bg-red-100 text-red-700 rounded-lg">
                                <i class="ri-delete-bin-line"></i>
                            </button>
                        </div>
                    </div>
                </template>

                <template x-if="parts.length === 0">
                    <p class="text-sm text-gray-500 italic mb-3">{{ __('No spare parts yet — import a list or add one below.') }}</p>
                </template>

                <button type="button" @click="addPart()" class="text-sm font-medium text-primary-800 hover:underline mt-1">
                    <i class="ri-add-line"></i> {{ __('Add spare part') }}
                </button>
            </div>
        </section>

        {{-- Single Save for the whole boat (boat fields + versions + options). --}}
        <div class="mt-5 flex items-center justify-end gap-2">
            <a href="{{ route('catalogue.models') }}" class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-200 hover:bg-gray-100 rounded-lg">{{ __('Cancel') }}</a>
            <button type="submit" class="inline-flex items-center gap-1 px-5 py-2.5 text-sm font-semibold bg-primary-800 hover:bg-primary-900 text-white rounded-lg shadow">
                <i class="ri-save-line"></i> {{ __('Save') }}
            </button>
        </div>
        </form>

        {{-- Delete — kept outside the save form (private boats only). --}}
        @if ($model->source === 'private')
            <section x-show="tab === 'boat'" x-cloak class="mt-4">
                <div class="bg-white rounded-2xl border border-red-200 p-5">
                    <p class="text-sm text-gray-600 mb-3">{{ __('Delete this boat and all its versions/options. Existing quotes are preserved (snapshots).') }}</p>
                    <form method="POST" action="{{ route('catalogue.models.destroy', $model->_id) }}"
                        data-confirm="{{ __('Permanently delete «:name» and all its versions and options? This cannot be undone.', ['name' => $model->name]) }}"
                        data-confirm-danger="1">
                        @csrf @method('DELETE')
                        <button class="inline-flex items-center gap-1 px-3 py-2 text-sm font-medium bg-red-50 hover:bg-red-100 text-red-700 rounded-lg">
                            <i class="ri-delete-bin-line"></i> {{ __('Delete boat') }}
                        </button>
                    </form>
                </div>
            </section>
        @endif
    </div>
@endif

    @push('scripts')
    <script>
        // Brand typeahead — used in both create + edit modes by the Boat fields partial.
        function brandTypeahead(initialId, initialName) {
            return {
                selectedId: initialId || '',
                query: initialName || '',
                results: [],
                cursor: -1,
                open: false,
                adding: false,
                csrf: document.querySelector('meta[name="csrf-token"]')?.content,

                async init() {
                    if (this.selectedId && this.query) return;
                    await this.search();
                },
                async search() {
                    this.open = true;
                    this.cursor = -1;
                    let url = '{{ route('catalogue.brands.lookup') }}?q=' + encodeURIComponent(this.query);
                    let res = await fetch(url, { headers: { 'Accept': 'application/json' }});
                    this.results = await res.json();
                },
                select(item) {
                    this.selectedId = item.id;
                    this.query = item.name;
                    this.open = false;
                },
                async confirmFreeText() {
                    if (this.query.trim().length === 0) return;
                    await this.quickAdd();
                },
                async quickAdd() {
                    if (this.adding) return;
                    this.adding = true;
                    try {
                        let res = await fetch('{{ route('catalogue.brands.inline') }}', {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': this.csrf,
                            },
                            body: JSON.stringify({ name: this.query.trim() }),
                        });
                        if (!res.ok) throw new Error('Failed');
                        let item = await res.json();
                        this.select(item);
                    } catch (e) {
                        alert('{{ __('Could not add the brand. Try again or refresh the page.') }}');
                    } finally {
                        this.adding = false;
                    }
                },
            };
        }

        // Repeater state for the create-mode page (versions + custom options).
        // Each version owns its own `equipment` array — managed via the
        // equipment modal that shows current items (pre-checked, sortable)
        // plus a paste box for new ones.
        function boatCreator() {
            // Auto-increment id generator for working-list items so
            // SortableJS can match :key bindings stably.
            let eqIdCounter = 1;
            const nextEqId = () => `e${eqIdCounter++}`;

            return {
                // Tracks the boat-name field so the "Create boat" button can
                // stay disabled until a name is entered. Seeded from old()
                // so it's correct after a validation redirect.
                boatName: @js(old('name', '')),

                // Start with no versions — a boat can be created with just a
                // name; versions (and options) are optional and can be added
                // later from the editor.
                versions: [],
                newOptions: [],

                // Equipment modal state — single instance shared across rows.
                equipmentModalOpen: false,
                modalIndex: null,
                equipmentPasteBuffer: '',
                equipmentWorkingList: [],   // [{id, label, checked}]
                equipmentSortable: null,

                // Options-import modal state.
                importOpen: false,
                importing: false,
                importErrors: [],
                csrfToken: @js(csrf_token()),

                addVersion() {
                    this.versions.push({ name: '', base_price: '', cost: '', cost_mode: 'amount', cost_pct: '', currency: 'EUR', equipment: [] });
                },
                addOption() {
                    this.newOptions.push({ category: '', label: '', code: '', price: '', cost: '', cost_mode: 'amount', cost_pct: '' });
                },
                // Live preview of a %-based cost: selling price × (1 − %).
                costPreview(r) {
                    const p = parseFloat(r.base_price) || parseFloat(r.price) || 0;
                    const pct = parseFloat(r.cost_pct) || 0;
                    return (p * (1 - pct / 100)).toFixed(2);
                },

                openImport() {
                    this.importErrors = [];
                    if (this.$refs.importFile) this.$refs.importFile.value = '';
                    this.importOpen = true;
                },
                async runImport() {
                    const input = this.$refs.importFile;
                    if (!input || !input.files || !input.files.length) {
                        this.importErrors = ['{{ __('Please choose a file first.') }}'];
                        return;
                    }
                    this.importing = true;
                    this.importErrors = [];
                    try {
                        const fd = new FormData();
                        fd.append('file', input.files[0]);
                        fd.append('_token', this.csrfToken);
                        const res = await fetch('{{ route('catalogue.options.parse') }}', {
                            method: 'POST',
                            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                            body: fd,
                        });
                        const data = await res.json().catch(() => ({}));
                        if (!res.ok || !data.ok) {
                            this.importErrors = [data.message || '{{ __('Import failed. Check the file and try again.') }}'];
                            this.importing = false;
                            return;
                        }
                        (data.rows || []).forEach(r => this.newOptions.push({
                            category:    r.category ?? '',
                            label:       r.label ?? '',
                            code:        r.code ?? '',
                            description: r.description ?? '',
                            price:       r.price ?? '',
                            cost:        r.cost ?? '',
                            cost_mode:   'amount',
                            cost_pct:    '',
                        }));
                        // Keep the good rows; surface any per-row problems.
                        this.importErrors = (data.errors || []).map(e => `{{ __('Row') }} ${e.row}: ${e.message}`);
                        this.importing = false;
                        if (!this.importErrors.length) this.importOpen = false;
                    } catch (err) {
                        this.importErrors = ['{{ __('Import failed. Check the file and try again.') }}'];
                        this.importing = false;
                    }
                },

                async openEquipmentModal(i) {
                    this.modalIndex = i;
                    this.equipmentPasteBuffer = '';
                    // Seed the working list from the version's current equipment.
                    this.equipmentWorkingList = (this.versions[i].equipment || []).map(label => ({
                        id: nextEqId(),
                        label,
                        checked: true,
                    }));
                    this.equipmentModalOpen = true;
                    // Wait for DOM to render then attach SortableJS.
                    await this.$nextTick();
                    await this.ensureSortable();
                    if (this.equipmentSortable) this.equipmentSortable.destroy();
                    this.equipmentSortable = window.Sortable.create(this.$refs.equipmentSortableList, {
                        handle: '.eq-handle',
                        animation: 150,
                        ghostClass: 'opacity-50',
                        onEnd: (evt) => this.applySortableOrder(),
                    });
                },
                closeEquipmentModal() {
                    if (this.equipmentSortable) { this.equipmentSortable.destroy(); this.equipmentSortable = null; }
                    this.equipmentModalOpen = false;
                    this.modalIndex = null;
                    this.equipmentPasteBuffer = '';
                    this.equipmentWorkingList = [];
                },
                ensureSortable() {
                    if (window.Sortable) return Promise.resolve();
                    return new Promise((resolve, reject) => {
                        const s = document.createElement('script');
                        s.src = 'https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js';
                        s.onload = resolve;
                        s.onerror = reject;
                        document.head.appendChild(s);
                    });
                },
                applySortableOrder() {
                    // Read DOM order via data-id and re-shuffle the working list.
                    const ids = Array.from(this.$refs.equipmentSortableList.querySelectorAll('[data-id]')).map(el => el.dataset.id);
                    const byId = Object.fromEntries(this.equipmentWorkingList.map(r => [r.id, r]));
                    this.equipmentWorkingList = ids.map(id => byId[id]).filter(Boolean);
                },
                /**
                 * Called on every keystroke in the paste textarea. Any line
                 * that's terminated by a newline gets promoted to a ticked
                 * checkbox in the working list immediately; the unfinished
                 * tail stays in the buffer so the user can keep typing.
                 * Deduped case-insensitively against the existing list.
                 */
                promoteBufferLines() {
                    const buf = this.equipmentPasteBuffer;
                    const lastNl = Math.max(buf.lastIndexOf('\n'), buf.lastIndexOf('\r'));
                    if (lastNl < 0) return; // no completed line yet
                    const completed = buf.substring(0, lastNl);
                    const tail      = buf.substring(lastNl + 1);

                    const existing = new Set(this.equipmentWorkingList.map(r => r.label.toLowerCase()));
                    for (const raw of completed.split(/\r?\n/)) {
                        const line = raw.trim();
                        if (! line) continue;
                        if (existing.has(line.toLowerCase())) continue;
                        this.equipmentWorkingList.push({ id: nextEqId(), label: line, checked: true });
                        existing.add(line.toLowerCase());
                    }
                    this.equipmentPasteBuffer = tail;
                },
                confirmEquipmentPaste() {
                    if (this.modalIndex === null) return;
                    // Flush any trailing line still in the buffer (user
                    // didn't hit Enter before clicking OK).
                    if (this.equipmentPasteBuffer.trim()) {
                        this.equipmentPasteBuffer += '\n';
                        this.promoteBufferLines();
                    }
                    // Read DOM order one more time in case the user dragged.
                    this.applySortableOrder();

                    const kept = this.equipmentWorkingList
                        .filter(item => item.checked)
                        .map(item => item.label);

                    this.versions[this.modalIndex].equipment = kept;
                    this.closeEquipmentModal();
                },
            };
        }

        // Edit-mode Versions tab — one Alpine array + a single "Save versions"
        // form. Reuses the shared equipment paste modal (markup in the section).
        function versionsBulk(initial) {
            let eqId = 1;
            const nextEqId = () => `e${eqId++}`;

            return {
                versions: (initial || []).map(v => ({
                    id: v.id || '',
                    name: v.name ?? '',
                    base_price: v.base_price ?? '',
                    cost: v.cost ?? '',
                    cost_mode: v.cost_mode || 'amount',
                    cost_pct: v.cost_pct ?? '',
                    currency: v.currency || 'EUR',
                    equipment: Array.isArray(v.equipment) ? v.equipment : [],
                })),

                costPreview(r) {
                    const p = parseFloat(r.base_price) || parseFloat(r.price) || 0;
                    const pct = parseFloat(r.cost_pct) || 0;
                    return (p * (1 - pct / 100)).toFixed(2);
                },

                // Shared equipment modal state.
                modalOpen: false,
                modalIndex: null,
                pasteBuffer: '',
                workingList: [],   // [{id,label,checked}]
                sortable: null,

                addVersion() {
                    this.versions.push({ id: '', name: '', base_price: '', cost: '', cost_mode: 'amount', cost_pct: '', currency: 'EUR', equipment: [] });
                },
                removeVersion(i) {
                    this.versions.splice(i, 1);
                },

                async openModal(i) {
                    this.modalIndex = i;
                    this.pasteBuffer = '';
                    this.workingList = (this.versions[i].equipment || []).map(label => ({ id: nextEqId(), label, checked: true }));
                    this.modalOpen = true;
                    await this.$nextTick();
                    await this.ensureSortable();
                    if (this.sortable) this.sortable.destroy();
                    this.sortable = window.Sortable.create(this.$refs.sortableList, {
                        handle: '.eq-handle', animation: 150, ghostClass: 'opacity-50',
                        onEnd: () => this.applyOrder(),
                    });
                },
                closeModal() {
                    if (this.sortable) { this.sortable.destroy(); this.sortable = null; }
                    this.modalOpen = false; this.modalIndex = null; this.pasteBuffer = ''; this.workingList = [];
                },
                ensureSortable() {
                    if (window.Sortable) return Promise.resolve();
                    return new Promise((resolve, reject) => {
                        const s = document.createElement('script');
                        s.src = 'https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js';
                        s.onload = resolve; s.onerror = reject;
                        document.head.appendChild(s);
                    });
                },
                applyOrder() {
                    const ids = Array.from(this.$refs.sortableList.querySelectorAll('[data-id]')).map(el => el.dataset.id);
                    const byId = Object.fromEntries(this.workingList.map(r => [r.id, r]));
                    this.workingList = ids.map(id => byId[id]).filter(Boolean);
                },
                promoteBufferLines() {
                    const buf = this.pasteBuffer;
                    const lastNl = Math.max(buf.lastIndexOf('\n'), buf.lastIndexOf('\r'));
                    if (lastNl < 0) return;
                    const completed = buf.substring(0, lastNl);
                    const tail      = buf.substring(lastNl + 1);
                    const existing = new Set(this.workingList.map(r => r.label.toLowerCase()));
                    for (const raw of completed.split(/\r?\n/)) {
                        const line = raw.trim();
                        if (! line || existing.has(line.toLowerCase())) continue;
                        this.workingList.push({ id: nextEqId(), label: line, checked: true });
                        existing.add(line.toLowerCase());
                    }
                    this.pasteBuffer = tail;
                },
                commit() {
                    if (this.modalIndex === null) { this.closeModal(); return; }
                    if (this.pasteBuffer.trim()) { this.pasteBuffer += '\n'; this.promoteBufferLines(); }
                    this.applyOrder();
                    const kept = this.workingList.filter(i => i.checked).map(i => i.label);
                    this.versions[this.modalIndex].equipment = kept;
                    this.closeModal();
                },
            };
        }

        // Edit-mode Options tab — one Alpine array + a single "Save options" form.
        // Drag-and-drop reorders the array; on Save the new order is persisted
        // as each option's `position` (syncOptionRows stores position by index).
        function optionsBulk(initial) {
            let k = 1;
            return {
                // `_k` is a stable per-row key so Alpine's x-for and SortableJS
                // agree on identity while dragging (DB id may be blank for new rows).
                options: (initial || []).map(o => ({
                    _k: k++,
                    // Rows that already have text open expanded so the dealer
                    // sees it without hunting; empty ones stay collapsed.
                    _showDesc: (o.description ?? '').trim().length > 0,
                    id: o.id || '',
                    category: o.category ?? '',
                    label: o.label ?? '',
                    code: o.code ?? '',
                    description: o.description ?? '',
                    price: o.price ?? '',
                    cost: o.cost ?? '',
                    cost_mode: o.cost_mode || 'amount',
                    cost_pct: o.cost_pct ?? '',
                    currency: o.currency || 'EUR',
                })),
                sortable: null,

                costPreview(r) {
                    const p = parseFloat(r.base_price) || parseFloat(r.price) || 0;
                    const pct = parseFloat(r.cost_pct) || 0;
                    return (p * (1 - pct / 100)).toFixed(2);
                },

                // Mass-select / delete. `selected` holds the `_k` of ticked rows.
                selected: [],
                bulkDestroyUrl: @js($model->exists ? route('catalogue.options.bulk-destroy', $model->_id) : ''),
                get allChecked() {
                    return this.options.length > 0 && this.selected.length === this.options.length;
                },
                toggleAll(e) {
                    this.selected = e.target.checked ? this.options.map(o => o._k) : [];
                },
                async deleteSelected() {
                    if (this.selected.length === 0) return;
                    const ok = await window.nautiqsConfirm({
                        title: @js(__('Delete the selected options?')),
                        text: @js(__('This permanently removes them from this boat. This cannot be undone.')),
                        confirmText: @js(__('Delete')),
                        danger: true,
                    });
                    if (! ok) return;

                    const sel = this.selected.map(String);
                    // Persisted rows have a DB id; just-added rows don't and only
                    // need removing from the list.
                    const ids = this.options
                        .filter(o => sel.includes(String(o._k)) && o.id)
                        .map(o => o.id);

                    if (ids.length && this.bulkDestroyUrl) {
                        const res = await fetch(this.bulkDestroyUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content,
                            },
                            body: JSON.stringify({ ids }),
                        });
                        if (! res.ok) {
                            Swal.fire({ icon: 'error', title: @js(__('Could not delete the options. Please try again.')) });
                            return;
                        }
                    }

                    this.options = this.options.filter(o => ! sel.includes(String(o._k)));
                    this.selected = [];
                },
                addOption() {
                    this.options.push({ _k: k++, _showDesc: false, id: '', category: '', label: '', code: '', description: '', price: '', cost: '', cost_mode: 'amount', cost_pct: '', currency: 'EUR' });
                },
                removeOption(i) {
                    this.options.splice(i, 1);
                },
                initSortable() {
                    this.ensureSortable().then(() => {
                        if (! this.$refs.optionsList) return;
                        if (this.sortable) this.sortable.destroy();
                        this.sortable = window.Sortable.create(this.$refs.optionsList, {
                            handle: '.opt-handle',
                            animation: 150,
                            ghostClass: 'opacity-50',
                            onEnd: () => this.applyOrder(),
                        });
                    });
                },
                ensureSortable() {
                    if (window.Sortable) return Promise.resolve();
                    return new Promise((resolve, reject) => {
                        const s = document.createElement('script');
                        s.src = 'https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js';
                        s.onload = resolve; s.onerror = reject;
                        document.head.appendChild(s);
                    });
                },
                // Read the DOM order SortableJS produced (by data-k) and rebuild
                // the array to match, so Alpine re-renders rows + input names in
                // the new order.
                applyOrder() {
                    const ks = Array.from(this.$refs.optionsList.querySelectorAll('[data-k]')).map(el => el.dataset.k);
                    const byK = Object.fromEntries(this.options.map(o => [String(o._k), o]));
                    this.options = ks.map(kk => byK[kk]).filter(Boolean);
                },
            };
        }
        // Edit-mode Spare parts tab — one Alpine array saved with the boat.
        function sparePartsBulk(initial) {
            let k = 1;
            return {
                parts: (initial || []).map(s => ({
                    _k: k++,
                    id: s.id || '',
                    reference: s.reference ?? '',
                    label: s.label ?? '',
                    category: s.category ?? '',
                    price: s.price ?? '',
                    cost: s.cost ?? '',
                    cost_mode: s.cost_mode || 'amount',
                    cost_pct: s.cost_pct ?? '',
                    currency: s.currency || 'EUR',
                })),
                addPart() {
                    this.parts.push({ _k: k++, id: '', reference: '', label: '', category: '', price: '', cost: '', cost_mode: 'amount', cost_pct: '', currency: 'EUR' });
                },
                removePart(i) { this.parts.splice(i, 1); },
                costPreview(r) {
                    const p = parseFloat(r.base_price) || parseFloat(r.price) || 0;
                    const pct = parseFloat(r.cost_pct) || 0;
                    return (p * (1 - pct / 100)).toFixed(2);
                },
            };
        }
    </script>
    @endpush
</x-app-layout>
