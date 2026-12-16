<?php

namespace App\Console\Commands;

use App\Models\Product;
use Illuminate\Console\Command;

class DiagnoseProductImages extends Command
{
    protected $signature = 'products:diagnose-images {--broken : Only list products whose image does not resolve}';

    protected $description = 'Report how each product image value resolves to a public URL. Read-only, changes nothing.';

    public function handle(): int
    {
        // 1. storage symlink state -------------------------------------------------
        $link = public_path('storage');

        $this->newLine();
        $this->line('--- public/storage ---');

        if (!file_exists($link) && !is_link($link)) {
            $this->error('YOXDUR. İşlət: php artisan storage:link');
        } elseif (is_link($link)) {
            $target = readlink($link);
            $ok = is_dir($link);
            $this->line('symlink -> ' . $target . '  ' . ($ok ? '[OK]' : '[QIRIQ - php artisan storage:link]'));
        } elseif (is_dir($link)) {
            $this->warn('Adi qovluqdur, symlink deyil. Yeni yüklənən şəkillər burada görünməyəcək.');
            $this->warn('Düzəliş: bu qovluğu silib "php artisan storage:link" işlət.');
        } else {
            $this->error('Fayl kimi mövcuddur (yəqin ZIP açılarkən symlink pozulub). Sil və "php artisan storage:link" işlət.');
        }

        // 2. per-product resolution ------------------------------------------------
        $this->newLine();
        $this->line('--- məhsullar ---');

        $products = Product::orderBy('id')->get();

        if ($products->isEmpty()) {
            $this->warn('Heç bir məhsul yoxdur.');
            return self::SUCCESS;
        }

        $rows = [];
        $broken = 0;

        foreach ($products as $product) {

            $url = $product->image_url;

            if ($url === null) {
                $broken++;
            } elseif ($this->option('broken')) {
                continue;
            }

            $rows[] = [
                $product->id,
                mb_strimwidth($product->name, 0, 26, '…'),
                mb_strimwidth((string) $product->image, 0, 40, '…'),
                $url === null ? 'TAPILMADI' : $url,
            ];
        }

        if ($rows) {
            $this->table(['ID', 'Ad', 'DB-dəki image', 'Həll olunan URL'], $rows);
        }

        $this->newLine();
        $this->line('Cəmi: ' . $products->count() . '   Qırıq: ' . $broken);

        if ($broken > 0) {
            $this->newLine();
            $this->warn('Qırıq sətirlər üçün fayl nə public/, nə də storage/app/public/ altında tapılmadı.');
            $this->warn('Ya həmin məhsula admin paneldən yeni şəkil yüklə, ya da faylı düzgün qovluğa köçür.');
        }

        return self::SUCCESS;
    }
}
