<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;

/**
 * Backup database ke file .sql.gz lewat koneksi Laravel. Sengaja tidak memakai mysqldump,
 * karena versi di komputer ini (MySQL 9) tidak sejalan dengan server MariaDB.
 */
class DatabaseBackup
{
    /** Data sementara: strukturnya disimpan, isinya tidak. */
    private const SKIP_DATA = ['sessions', 'cache', 'cache_locks'];

    private const ROWS_PER_INSERT = 200;

    /**
     * Tulis isi database ke file .sql.gz di $path.
     *
     * @param  callable(string $table, int $rows, int $percent): void  $onTable  dipanggil setiap satu tabel selesai
     */
    public function dump(string $path, callable $onTable): void
    {
        $db = DB::connection();
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            throw new RuntimeException('Backup hanya mendukung MySQL/MariaDB.');
        }

        $pdo = $db->getPdo();
        $gz  = gzopen($path, 'wb9');
        if (! $gz) {
            throw new RuntimeException("Tidak bisa menulis {$path}");
        }

        $total = 0;

        try {
            // Timestamp ditulis dalam UTC; satu snapshot supaya antar tabel tetap cocok
            $pdo->exec("SET time_zone = '+00:00'");
            $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');

            $this->write($gz, "-- Backup {$db->getDatabaseName()} " . now()->toDateTimeString() . "\n"
                . "SET NAMES utf8mb4;\nSET time_zone = '+00:00';\nSET FOREIGN_KEY_CHECKS = 0;\n"
                . "SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n");

            $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
            $expected = 0;
            foreach (array_diff($tables, self::SKIP_DATA) as $table) {
                $expected += (int) $pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
            }

            foreach ($tables as $table) {
                $rows = 0;
                $create = $pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_NUM)[1];
                $this->write($gz, "\nDROP TABLE IF EXISTS `{$table}`;\n{$create};\n");

                if (! in_array($table, self::SKIP_DATA, true)) {
                    $rows = $this->dumpRows($pdo, $gz, $table);
                    $total += $rows;
                }
                // 100% baru ditampilkan setelah file selesai diterima browser
                $onTable($table, $rows, min(99, intdiv($total * 100, max(1, $expected))));
            }

            $this->write($gz, "\nSET FOREIGN_KEY_CHECKS = 1;\n-- Selesai: {$total} baris\n");
        } finally {
            $pdo->exec('ROLLBACK');
            $closed = gzclose($gz);
        }

        if (! $closed) {
            throw new RuntimeException("Gagal menutup {$path}");
        }
    }

    private function dumpRows(PDO $pdo, $gz, string $table): int
    {
        // Kolom hitungan (total_value, net_amount) tidak boleh diisi saat restore
        $columns = collect($pdo->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC))
            ->reject(fn ($c) => preg_match('/\b(STORED|VIRTUAL|PERSISTENT)\b/i', $c['Extra']))
            ->map(fn ($c) => "`{$c['Field']}`")
            ->implode(', ');

        $rows = $pdo->query("SELECT {$columns} FROM `{$table}`")->fetchAll(PDO::FETCH_NUM);
        foreach (array_chunk($rows, self::ROWS_PER_INSERT) as $chunk) {
            $values = array_map(
                fn ($row) => '(' . implode(', ', array_map(
                    fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), $row
                )) . ')',
                $chunk
            );
            $this->write($gz, "INSERT INTO `{$table}` ({$columns}) VALUES\n" . implode(",\n", $values) . ";\n");
        }

        return count($rows);
    }

    private function write($gz, string $text): void
    {
        if (gzwrite($gz, $text) !== strlen($text)) {
            throw new RuntimeException('Gagal menulis file backup, periksa sisa ruang disk.');
        }
    }
}
