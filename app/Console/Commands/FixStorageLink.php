<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class FixStorageLink extends Command
{
    protected $signature = 'storage:fix-link';

    protected $description = 'Repair public/storage when it is a stray file or directory (common after extracting a zip on Windows), then recreate the symlink.';

    public function handle(): int
    {
        $link = public_path('storage');
        $target = storage_path('app/public');

        if (is_link($link)) {

            if (is_dir($link)) {
                $this->info('public/storage is already a working symlink. Nothing to do.');
                return self::SUCCESS;
            }

            $this->warn('Removing broken symlink...');
            @unlink($link);

        } elseif (is_file($link)) {

            $this->warn('public/storage is a FILE (zip extracted on Windows). Removing it...');
            @unlink($link);

        } elseif (is_dir($link)) {

            // Never delete a real directory that holds files: move them onto the
            // public disk first so nothing is lost.
            $files = File::allFiles($link);

            if (count($files)) {
                $this->warn('public/storage is a real directory with ' . count($files) . ' file(s). Copying them to storage/app/public first...');
                File::copyDirectory($link, $target);
            }

            File::deleteDirectory($link);
            $this->warn('Removed the stray directory.');

        }

        $this->call('storage:link');

        $ok = is_link($link) && is_dir($link);

        $this->newLine();
        $this->line($ok ? 'public/storage -> OK' : 'Still not a working symlink. On Windows run the terminal as Administrator, or enable Developer Mode.');
        $this->line('The app also serves /storage/... through a fallback route, so images work either way once the file exists.');

        return self::SUCCESS;
    }
}
