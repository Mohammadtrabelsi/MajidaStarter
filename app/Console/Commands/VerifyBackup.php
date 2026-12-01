<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;
use ZipArchive;

/**
 * Proves the newest backup on each destination disk is actually usable: it
 * exists, is recent, downloads, opens as a zip, passes a CRC read of every
 * entry and contains a database dump. A backup that was never opened is not
 * known to be restorable, so this runs on a schedule (see routes/console.php).
 */
class VerifyBackup extends Command
{
    protected $signature = 'backup:verify
        {--disk=* : Destination disk(s) to check (defaults to every configured backup disk)}
        {--max-age=2 : Fail when the newest backup is older than this many days}';

    protected $description = 'Open the newest backup on each disk and check it is a complete, restorable archive';

    public function handle(): int
    {
        $disks = $this->option('disk') ?: (array) config('backup.backup.destination.disks', []);
        $name = (string) config('backup.backup.name');
        $maxAge = (int) $this->option('max-age');
        $failed = false;

        foreach ($disks as $disk) {
            try {
                $problem = $this->check((string) $disk, $name, $maxAge);
            } catch (Throwable $e) {
                $problem = $e->getMessage();
            }

            if ($problem === null) {
                $this->info("[{$disk}] OK");
            } else {
                $failed = true;
                $this->error("[{$disk}] {$problem}");
            }
        }

        if ($disks === []) {
            $this->error('No backup disks are configured.');

            return self::FAILURE;
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return string|null a description of the problem, or null when the backup is sound
     */
    private function check(string $disk, string $name, int $maxAge): ?string
    {
        $storage = Storage::disk($disk);

        $newest = collect($storage->files($name))
            ->filter(fn (string $file) => str_ends_with($file, '.zip'))
            ->sortByDesc(fn (string $file) => $storage->lastModified($file))
            ->first();

        if ($newest === null) {
            return "no backup archives found under '{$name}'";
        }

        $ageDays = (time() - $storage->lastModified($newest)) / 86400;
        if ($ageDays > $maxAge) {
            return sprintf('newest backup %s is %.1f days old (limit %d)', $newest, $ageDays, $maxAge);
        }

        $local = tempnam(sys_get_temp_dir(), 'backup-verify-');

        try {
            $in = $storage->readStream($newest);
            if (! is_resource($in)) {
                return "could not read {$newest}";
            }
            $out = fopen($local, 'wb');
            stream_copy_to_stream($in, $out);
            fclose($in);
            fclose($out);

            return $this->inspect($local, $newest);
        } finally {
            @unlink($local);
        }
    }

    private function inspect(string $path, string $label): ?string
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CHECKCONS) !== true) {
            return "{$label} is not a valid zip archive";
        }

        $hasDump = false;

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);

                // Reading the entry verifies its CRC.
                $stream = $zip->getStream($stat['name']);
                if ($stream === false) {
                    return "{$label}: cannot read entry {$stat['name']}";
                }
                while (! feof($stream)) {
                    fread($stream, 1 << 20);
                }
                fclose($stream);

                if (str_starts_with($stat['name'], 'db-dumps/') && $stat['size'] > 0) {
                    $hasDump = true;
                }
            }
        } finally {
            $zip->close();
        }

        return $hasDump ? null : "{$label} contains no database dump";
    }
}
