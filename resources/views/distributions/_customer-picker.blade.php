{{--
    Pilih pelanggan dengan pencarian, plus daftar pelanggan baru tanpa keluar dari form.
    Dipasang di dalam elemen x-data="customerPicker(id)"; saat dipilih mengirim event "picked" {id, price}.
    $name = isi atribut nama input, boleh ekspresi Alpine.
--}}
<input type="hidden" :name="{{ $name }}" :value="value">
<input type="text" x-ref="q" x-model="text" class="field-input {{ $class ?? '' }}" placeholder="Ketik nama..."
    autocomplete="off" required role="combobox" :aria-expanded="open"
    x-effect="$el.setCustomValidity(text.trim() && !value ? 'Nama belum terdaftar. Pilih dari daftar, atau tekan tombol Daftarkan.' : '')"
    @focus="show(); $el.select()" @click="show()" @input="typed()" @blur="leave()"
    @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)"
    @keydown.enter.prevent="enter()" @keydown.escape="open = false"
    @scroll.window.capture="open && place()" @resize.window="open && place()">
<div x-show="open" x-cloak class="picker-list" :style="box" @mousedown.prevent>
    <template x-for="(c, n) in matches" :key="c.id">
        <button type="button" tabindex="-1" class="picker-item" :class="n === active && 'active'"
            @click="pick(c)" x-text="c.name + (c.contract ? ' ★' : '')"></button>
    </template>
    <div x-show="!matches.length" class="picker-note">Tidak ada nama yang cocok.</div>
    <button type="button" tabindex="-1" x-show="canAdd" class="picker-item picker-add" :disabled="busy"
        @click="add()" x-text="busy ? 'Menyimpan...' : '+ Daftarkan &quot;' + text.trim() + '&quot; sebagai pelanggan baru'"></button>
    <div x-show="error" x-text="error" class="picker-note u-c-danger"></div>
</div>
