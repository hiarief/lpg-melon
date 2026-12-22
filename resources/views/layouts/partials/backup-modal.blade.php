{{-- Modal proses backup database, dibuka lewat event `start-backup` --}}
<div class="backup-modal" x-data="backupModal" x-show="open" x-cloak
     @start-backup.window="start()" @keydown.escape.window="close()"
     role="dialog" aria-modal="true" aria-labelledby="backupTitle">
    <div class="do-modal-backdrop" @click="close()"></div>
    <div class="do-modal-panel backup-panel">
        <div class="do-modal-head">
            <div class="backup-head-text">
                <div id="backupTitle" class="do-modal-title">Backup Database</div>
                <div class="do-modal-sub" x-text="status" aria-live="polite"></div>
            </div>
            <div class="backup-percent" :class="error && 'is-error'" x-text="percent + '%'"></div>
        </div>
        <div class="do-modal-body">
            <div class="progress-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="percent">
                <div class="progress-fill backup-fill v-w" :class="error && 'is-error'" :style="`--v-w:${percent}%`"></div>
            </div>
            <div class="backup-log" x-ref="log" tabindex="0" aria-label="Log backup">
                <template x-for="(line, i) in logs" :key="i"><div x-text="line"></div></template>
            </div>
            <div class="backup-actions">
                <button type="button" class="btn-secondary btn-sm" x-show="error" @click="start()">Coba Lagi</button>
                <button type="button" class="btn-primary btn-sm" :disabled="busy" @click="close()" x-text="busy ? 'Memproses…' : 'Tutup'"></button>
            </div>
        </div>
    </div>
</div>
<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('backupModal', () => ({
        open: false, busy: false, error: false, percent: 0, status: '', logs: [],

        close() { if (!this.busy) this.open = false; },
        log(text) {
            this.logs.push(new Date().toLocaleTimeString('id-ID') + '  ' + text);
            this.$nextTick(() => { this.$refs.log.scrollTop = this.$refs.log.scrollHeight; });
        },
        async start() {
            if (this.busy) return;
            Object.assign(this, { open: true, busy: true, error: false, percent: 0, logs: [], status: 'Sedang berjalan, jangan tutup halaman ini.' });
            try {
                const res = await fetch(@js(route('backup')), {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) },
                });
                if (res.status === 401 || res.status === 419) throw new Error('Sesi login sudah habis. Muat ulang halaman lalu coba lagi.');
                if (!res.ok) throw new Error('Backup gagal dibuat. Coba lagi.');

                const reader = res.body.pipeThrough(new TextDecoderStream()).getReader();
                let buffer = '', file = null;
                for (;;) {
                    const { done, value } = await reader.read();
                    if (done) break;
                    const lines = (buffer + value).split('\n');
                    buffer = lines.pop();
                    for (const line of lines) {
                        const msg = JSON.parse(line);
                        if (msg.error) throw new Error(msg.error);
                        if (msg.data) { file = msg; continue; }
                        this.percent = msg.percent;
                        this.log(msg.log);
                    }
                }
                if (!file) throw new Error('Backup terputus sebelum selesai. Coba lagi.');
                this.download(file);
                this.percent = 100;
                this.status = 'Selesai. File diunduh ke folder Download.';
                this.log('✓ Selesai: ' + file.name);
            } catch (e) {
                this.error = true;
                this.status = 'Backup gagal.';
                this.log('✗ ' + (e instanceof TypeError || e instanceof SyntaxError ? 'Tidak bisa menghubungi aplikasi. Coba lagi.' : e.message));
            } finally { this.busy = false; }
        },
        download(file) {
            const bytes = Uint8Array.from(atob(file.data), c => c.charCodeAt(0));
            const link = document.createElement('a');
            link.href = URL.createObjectURL(new Blob([bytes], { type: 'application/gzip' }));
            link.download = file.name;
            document.body.append(link);
            link.click();
            link.remove();
            setTimeout(() => URL.revokeObjectURL(link.href), 10000);
        },
    }));
});
</script>
