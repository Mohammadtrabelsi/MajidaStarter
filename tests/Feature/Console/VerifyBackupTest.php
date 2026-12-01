<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class VerifyBackupTest extends TestCase
{
    private function putZip(string $path, array $entries): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive;
        $zip->open($tmp, ZipArchive::OVERWRITE);
        foreach ($entries as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        Storage::disk('backups')->put($path, file_get_contents($tmp));
        unlink($tmp);
    }

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('backups');
        config([
            'backup.backup.name' => 'app',
            'backup.backup.destination.disks' => ['backups'],
        ]);
    }

    public function test_a_complete_recent_backup_passes(): void
    {
        $this->putZip('app/2026-01-01.zip', ['db-dumps/database.sql' => 'CREATE TABLE x;', 'file.txt' => 'hi']);

        $this->artisan('backup:verify')->assertSuccessful();
    }

    public function test_missing_backups_fail(): void
    {
        $this->artisan('backup:verify')->assertFailed();
    }

    public function test_an_archive_without_a_database_dump_fails(): void
    {
        $this->putZip('app/2026-01-01.zip', ['file.txt' => 'hi']);

        $this->artisan('backup:verify')->assertFailed();
    }

    public function test_a_corrupt_archive_fails(): void
    {
        Storage::disk('backups')->put('app/2026-01-01.zip', 'not a zip');

        $this->artisan('backup:verify')->assertFailed();
    }
}
