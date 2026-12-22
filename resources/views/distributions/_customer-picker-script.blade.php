{{-- Daftar pelanggan bersama untuk semua _customer-picker di halaman. Butuh $customerOptions dan $period. --}}
<script>
document.addEventListener('alpine:init', () => {
    const url = @js(route('distributions.customers', ['period_id' => $period->id]));

    Alpine.store('customers', {
        list: @js($customerOptions),
        find(id) { return this.list.find(c => c.id == id); },
        // Ambil ulang dari master, supaya nama yang baru didaftarkan di tempat lain ikut muncul
        async refresh() {
            try {
                const res = await fetch(url, { headers: { Accept: 'application/json' } });
                if (!res.ok) return;
                const fresh = await res.json();
                // Pelanggan nonaktif milik catatan yang sedang diedit jangan hilang
                this.list = fresh.concat(this.list.filter(c => c.inactive && !fresh.some(f => f.id === c.id)));
            } catch (e) { /* tidak ada koneksi: pakai daftar yang sudah ada */ }
        },
    });

    Alpine.data('customerPicker', (id = '') => ({
        value: id || '', text: '', open: false, active: 0, filter: false, busy: false, error: '', box: '',

        init() { this.text = this.$store.customers.find(this.value)?.name ?? ''; },
        get key() { return this.text.trim().toLowerCase(); },
        get matches() {
            const list = this.$store.customers.list;
            if (!this.filter || !this.key) return list;
            const starts = c => c.name.toLowerCase().startsWith(this.key) ? 0 : 1;
            return list.filter(c => c.name.toLowerCase().includes(this.key)).sort((a, b) => starts(a) - starts(b));
        },
        get exact() { return this.$store.customers.list.filter(c => c.name.toLowerCase() === this.key); },
        get canAdd() { return this.filter && this.key !== '' && !this.exact.length; },

        show() {
            if (this.open) return;
            this.open = true; this.filter = this.text !== '' && !this.value; this.active = this.filter ? 0 : -1; this.error = '';
            this.place();
            this.$store.customers.refresh();
        },
        // Posisi fixed agar daftar tidak terpotong tabel yang bisa digeser
        place() {
            const r = this.$refs.q.getBoundingClientRect(), below = innerHeight - r.bottom - 8;
            const up = below < 180 && r.top > below, h = Math.min(260, up ? r.top - 8 : below);
            this.box = `--pk-x:${r.left}px;--pk-w:${r.width}px;--pk-h:${h}px;`
                + (up ? `--pk-b:${innerHeight - r.top + 4}px` : `--pk-t:${r.bottom + 4}px`);
        },
        typed() {
            this.show(); this.place(); this.filter = true; this.active = 0; this.error = '';
            if (this.value) { this.value = ''; this.$dispatch('picked', { id: '', price: null }); }
        },
        move(step) {
            this.show();
            const n = this.matches.length;
            if (n) this.active = this.active < 0 ? (step > 0 ? 0 : n - 1) : (this.active + step + n) % n;
            this.$nextTick(() => this.$root.querySelector('.picker-item.active')?.scrollIntoView({ block: 'nearest' }));
        },
        enter() {
            if (!this.open) return this.show();
            if (this.matches[this.active]) return this.pick(this.matches[this.active]);
            if (this.canAdd) this.add();
        },
        pick(c) {
            this.value = c.id; this.text = c.name; this.open = false; this.error = '';
            this.$dispatch('picked', { id: c.id, price: c.price });
        },
        // Nama yang diketik lengkap langsung terpilih tanpa harus diklik
        leave() {
            this.open = false;
            if (!this.value && this.exact.length === 1) this.pick(this.exact[0]);
        },
        async add() {
            if (this.busy) return;
            this.busy = true; this.error = '';
            try {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) },
                    body: JSON.stringify({ name: this.text.trim() }),
                });
                const data = await res.json();
                if (!res.ok) throw new Error(res.status === 422 ? data.message : 'Gagal menyimpan. Muat ulang halaman lalu coba lagi.');
                const list = this.$store.customers.list;
                if (!list.some(c => c.id === data.id)) this.$store.customers.list = [...list, data].sort((a, b) => a.name.localeCompare(b.name));
                this.pick(data);
            } catch (e) {
                this.error = e instanceof TypeError || e instanceof SyntaxError ? 'Tidak bisa menghubungi server. Coba lagi.' : e.message;
            } finally { this.busy = false; }
        },
    }));
});
</script>
