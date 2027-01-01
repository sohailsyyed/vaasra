<?php

require __DIR__.'/vendor/autoload.php';

$app = require __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

$root = storage_path('app/import/vaasra-flowers-ready');

$products = DB::table('products')
    ->where('type', 'simple')
    ->whereNotNull('parent_id')
    ->where('sku', 'like', 'RL-FL%')
    ->get();

if ($products->count() !== 23) {
    exit("ABORTED: Unexpected variant count.\n");
}

$plan = [];
$total = 0;

foreach ($products as $product) {
    $files = glob($root.'/'.$product->sku.'-*.jpg');
    sort($files);

    if (count($files) < 5 || count($files) > 6) {
        exit("ABORTED: Unexpected image count for ".$product->sku."\n");
    }

    $plan[] = [$product, $files];
    $total += count($files);

    echo $product->sku.' : '.count($files)." images\n";
}

if ($total !== 129) {
    exit("ABORTED: Unexpected total image count.\n");
}

$backup = getenv('HOME').'/Desktop/VAASRA-Backups/images-'.date('Ymd-His').'.json';

file_put_contents($backup, json_encode(
    DB::table('product_images')->get(),
    JSON_PRETTY_PRINT
));

$disk = Storage::disk('public');

DB::transaction(function () use ($plan, $disk) {
    foreach ($plan as [$product, $files]) {
        foreach ($files as $index => $file) {
            $path = 'product/'.$product->id.'/'.basename($file);

            if (!$disk->put($path, file_get_contents($file))) {
                throw new RuntimeException("Image copy failed: ".$path);
            }

            DB::table('product_images')->updateOrInsert(
                [
                    'product_id' => $product->id,
                    'path' => $path
                ],
                [
                    'type' => 'images',
                    'position' => $index + 1
                ]
            );
        }
    }
});

echo "\nSUCCESS: 129 variant photographs restored.\n";
echo "Backup: ".$backup."\n";
