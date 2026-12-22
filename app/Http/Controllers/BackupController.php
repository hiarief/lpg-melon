<?php

namespace App\Http\Controllers;

use App\Services\DatabaseBackup;
use Illuminate\Support\Facades\File;
use Throwable;

class BackupController extends Controller
{
    /**
     * Buat backup sambil mengirim kemajuannya, satu JSON per baris: {percent, log} per tabel,
     * lalu {name, data} berisi file .sql.gz (base64), atau {error} jika gagal.
     */
    public function __invoke(DatabaseBackup $backup)
    {
        return response()->stream(function () use ($backup) {
            // Tetap berjalan sampai selesai walau halaman ditutup, supaya file sementara terhapus
            ignore_user_abort(true);
            $file = tempnam(sys_get_temp_dir(), 'backup');

            try {
                $this->send(['percent' => 0, 'log' => 'Menghubungi server database…']);
                $backup->dump($file, fn (string $table, int $rows, int $percent) => $this->send([
                    'percent' => $percent,
                    'log'     => $table . ' — ' . number_format($rows, 0, ',', '.') . ' baris',
                ]));
                $this->send([
                    'name' => 'backup-rekap-gas-' . now()->format('Y-m-d_His') . '.sql.gz',
                    'data' => base64_encode(File::get($file)),
                ]);
            } catch (Throwable $e) {
                report($e);
                $this->send(['error' => 'Backup gagal dibuat. Periksa koneksi ke server database lalu coba lagi.']);
            } finally {
                File::delete($file);
            }
        }, 200, [
            'Content-Type'      => 'application/x-ndjson',
            'Cache-Control'     => 'no-store',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    private function send(array $line): void
    {
        echo json_encode($line, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
        if (ob_get_level() > 0) {
            ob_flush();
        }
        flush();
    }
}
