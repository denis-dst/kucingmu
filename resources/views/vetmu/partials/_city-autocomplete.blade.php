@php
    $fieldName = $fieldName ?? 'clinic_city';
    $fieldId = $fieldId ?? 'clinic_city_autocomplete';
    $label = $label ?? 'Kabupaten / Kota *';
    $initialValue = old($fieldName, $value ?? '');
@endphp

<div x-data="{
        open: false,
        query: @js($initialValue),
        selected: @js($initialValue),
        highlightedIndex: 0,
        regencies: @js($regencies),
        init() {
            this.syncValidity();
        },
        get filtered() {
            const q = (this.query || '').trim().toLowerCase();
            if (!q) {
                return this.regencies.slice(0, 40);
            }
            return this.regencies.filter(r => r.search.includes(q)).slice(0, 40);
        },
        openList() {
            this.open = true;
            this.highlightedIndex = 0;
        },
        selectItem(item) {
            this.selected = item.name;
            this.query = item.name;
            this.open = false;
            this.syncValidity();
        },
        clearSelection() {
            this.selected = '';
            this.query = '';
            this.open = true;
            this.highlightedIndex = 0;
            this.syncValidity();
            this.$nextTick(() => this.$refs.searchInput.focus());
        },
        handleInput() {
            const q = (this.query || '').trim().toLowerCase();
            const exact = this.regencies.find(r => r.name.toLowerCase() === q);
            this.selected = exact ? exact.name : '';
            this.open = true;
            this.highlightedIndex = 0;
            this.syncValidity();
        },
        moveDown() {
            if (!this.open) {
                this.openList();
                return;
            }
            if (this.highlightedIndex < this.filtered.length - 1) {
                this.highlightedIndex++;
            }
        },
        moveUp() {
            if (this.highlightedIndex > 0) {
                this.highlightedIndex--;
            }
        },
        pickHighlighted() {
            if (this.open && this.filtered[this.highlightedIndex]) {
                this.selectItem(this.filtered[this.highlightedIndex]);
            }
        },
        syncValidity() {
            if (!this.$refs.searchInput) return;
            if (!this.selected) {
                this.$refs.searchInput.setCustomValidity('Pilih Kabupaten atau Kota dari daftar wilayah Indonesia.');
            } else {
                this.$refs.searchInput.setCustomValidity('');
            }
        }
    }"
    @click.outside="open = false"
    @keydown.escape.window="open = false"
    class="relative">

    <label for="{{ $fieldId }}" class="form-label">{{ $label }}</label>
    <input type="hidden" name="{{ $fieldName }}" :value="selected">

    <div class="relative">
        <input
            id="{{ $fieldId }}"
            x-ref="searchInput"
            type="text"
            x-model="query"
            @focus="openList()"
            @input="handleInput()"
            @keydown.arrow-down.prevent="moveDown()"
            @keydown.arrow-up.prevent="moveUp()"
            @keydown.enter.prevent="if (open) { pickHighlighted(); } else { openList(); }"
            required
            autocomplete="off"
            role="combobox"
            aria-autocomplete="list"
            :aria-expanded="open"
            aria-controls="{{ $fieldId }}-listbox"
            placeholder="Ketik atau pilih Kabupaten / Kota..."
            class="form-input pr-16 text-sm min-h-[44px]">

        <div class="absolute inset-y-0 right-0 flex items-center gap-1 pr-2">
            <span x-show="query" x-cloak @click="clearSelection()" role="button" tabindex="0"
                @keydown.enter.prevent="clearSelection()" @keydown.space.prevent="clearSelection()"
                aria-label="Hapus pilihan Kabupaten atau Kota"
                class="w-7 h-7 flex items-center justify-center rounded-lg text-slate-600 hover:text-slate-900 hover:bg-slate-100 cursor-pointer text-xs font-bold">
                &times;
            </span>
            <span @click="open ? (open = false) : openList(); $refs.searchInput.focus();" aria-hidden="true"
                class="w-7 h-7 flex items-center justify-center rounded-lg text-slate-600 hover:text-slate-900 hover:bg-slate-100 cursor-pointer">
                <svg class="w-4 h-4 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                </svg>
            </span>
        </div>
    </div>

    <div class="mt-1 flex items-center justify-between text-[11px]">
        <span x-show="selected" x-cloak class="text-teal-800 font-semibold">
            Terpilih: <span x-text="selected"></span>
        </span>
        <span x-show="!selected && query" x-cloak class="text-amber-800 font-medium">
            Pilih salah satu Kabupaten/Kota dari daftar di bawah.
        </span>
        <span x-show="!selected && !query" class="text-slate-600">
            Ketik nama kota, kabupaten, atau provinsi untuk menyaring.
        </span>
    </div>

    <ul id="{{ $fieldId }}-listbox"
        x-show="open"
        x-cloak
        role="listbox"
        class="absolute z-40 mt-1 w-full max-h-60 overflow-y-auto rounded-xl border border-slate-300 bg-white shadow-lg py-1 text-xs">
        <template x-if="filtered.length === 0">
            <li class="px-3.5 py-3 text-slate-600 text-center">
                Wilayah tidak ditemukan. Coba kata kunci lain (misal: Sleman, Bandung, Surabaya).
            </li>
        </template>
        <template x-for="(item, idx) in filtered" :key="item.name + '-' + item.province">
            <li role="option"
                :aria-selected="selected === item.name"
                @click="selectItem(item)"
                @mouseenter="highlightedIndex = idx"
                :class="{
                    'bg-teal-50 text-teal-950 font-bold': selected === item.name,
                    'bg-slate-100 text-slate-900': selected !== item.name && highlightedIndex === idx,
                    'text-slate-800': selected !== item.name && highlightedIndex !== idx
                }"
                class="px-3.5 py-2.5 min-h-[40px] flex items-center justify-between gap-2 cursor-pointer transition">
                <span x-text="item.name" class="font-semibold"></span>
                <span x-text="item.province" class="text-[11px] text-slate-600 shrink-0"></span>
            </li>
        </template>
    </ul>
</div>
