<?php

require __DIR__.'/vendor/autoload.php';

$app = require __DIR__.'/bootstrap/app.php';

$app->make(
    Illuminate\Contracts\Console\Kernel::class
)->bootstrap();

use Illuminate\Support\Facades\DB;

$prices = [
    'RL-FL04' => [799, 399],
    'RL-FL07' => [799, 399],
    'RL-FL09' => [799, 399],
    'RL-FL16' => [1199, 599],
    'RL-FL19' => [999, 499],
    'RL-FL22' => [799, 399],
];

$products = DB::table('products as p')
    ->join('products as parent', 'p.parent_id', '=', 'parent.id')
    ->whereIn('parent.sku', array_keys($prices))
    ->where('p.type', 'simple')
    ->select('p.id', 'p.sku', 'parent.sku as parent_sku')
    ->get();

if ($products->count() !== 23) {
    exit("STOP: Expected 23 variations.\n");
}

$attributes = DB::table('attributes')
    ->whereIn('code', ['price', 'special_price'])
    ->pluck('id', 'code');

$apply = in_array('--apply', $argv);

foreach ($products as $product) {
    [$mrp, $sale] = $prices[$product->parent_sku];

    printf(
        "%s | MRP: %s | Sale: %s\n",
        $product->sku, $mrp, $sale
    );
}

if (!$apply) {
    exit("PREVIEW ONLY: No changes made.\n");
}

$backup = DB::table('product_attribute_values')
    ->whereIn('product_id', $products->pluck('id'))
    ->whereIn('attribute_id', $attributes->values())
    ->get();

$folder = getenv('HOME').'/Desktop/VAASRA-Backups';

if (!is_dir($folder)) {
    mkdir($folder, 0755, true);
}

$path = $folder.'/prices-'.date('Ymd-His').'.json';

if (file_put_contents($path, json_encode($backup, JSON_PRETTY_PRINT)) === false) {
    exit("STOP: Backup failed.\n");
}

DB::transaction(function () use ($products, $prices) {
    foreach ($products as $product) {
        [$mrp, $sale] = $prices[$product->parent_sku];

        $repository = app(
            \Webkul\Product\Repositories\ProductRepository::class
        );

        $repository->update([
            'price' => $mrp,
            'special_price' => $sale,
        ], $product->id);
    }
});

echo "SUCCESS: 23 variation prices updated.\n";
echo "Backup: ".$path."\n";
