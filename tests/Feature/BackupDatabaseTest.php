<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DatabaseBackup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BackupDatabaseTest extends TestCase
{
    use RefreshDatabase;

    private function login(): void
    {
        $this->actingAs(User::create(['name' => 'Epul', 'username' => 'epul', 'email' => 'epul@example.com', 'password' => 'rahasia']));
    }

    private function backupLines(): array
    {
        $content = $this->postJson('/backup')->assertOk()->streamedContent();

        return array_map(fn ($line) => json_decode($line, true), explode("\n", trim($content)));
    }

    public function test_backup_butuh_login(): void
    {
        $this->post('/backup')->assertRedirect('/login');
        $this->postJson('/backup')->assertUnauthorized();
    }

    public function test_backup_mengirim_kemajuan_lalu_file(): void
    {
        $this->login();
        $this->mock(DatabaseBackup::class)->shouldReceive('dump')->once()
            ->andReturnUsing(function ($path, $onTable) {
                file_put_contents($path, 'isi');
                $onTable('periods', 1200, 40);
            });

        $this->get('/periods')->assertSee('Backup Database');
        $lines = $this->backupLines();
        $this->assertSame(['percent' => 40, 'log' => 'periods — 1.200 baris'], $lines[1]);
        $this->assertSame('isi', base64_decode($lines[2]['data']));
        $this->assertStringEndsWith('.sql.gz', $lines[2]['name']);
    }

    public function test_backup_gagal_menampilkan_pesan(): void
    {
        $this->login();

        // Tes berjalan di SQLite, yang tidak didukung backup
        $last = collect($this->backupLines())->last();
        $this->assertStringContainsString('Backup gagal', $last['error']);
    }
}
