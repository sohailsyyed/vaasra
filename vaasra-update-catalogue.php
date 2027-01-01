<?php

require __DIR__.'/vendor/autoload.php';

$app = require __DIR__.'/bootstrap/app.php';

$app->make(
    Illuminate\Contracts\Console\Kernel::class
)->bootstrap();

$file = getenv('HOME').'/Desktop/VAASRA-catalogue-update.json';

$items = json_decode(
    file_get_contents($file),
    true,
    512,
    JSON_THROW_ON_ERROR
);

if (count($items) !== 23) {
    throw new RuntimeException('Expected 23 variations.');
}

$attributes = DB::table('attributes')
    ->whereIn('code', ['name', 'description'])
    ->pluck('id', 'code');

$apply = in_array('--apply', $argv, true);

DB::transaction(function () use ($items, $attributes, $apply) {

    foreach ($items as $item) {

        $id = $item['product_id'];

        $product = DB::table('products')
            ->where('id', $id)
            ->where('sku', $item['sku'])
            ->where('type', 'simple')
            ->first();

        if (!$product) {
            throw new RuntimeException('SKU mismatch: '.$item['sku']);
        }

        $escape = fn ($value) => htmlspecialchars(
            (string) $value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );

        $bullets = preg_split(
            '/(?=Bullet\s*Point\s*[1-5]\s*:)/i',
            trim($item['bullet_points']),
            -1,
            PREG_SPLIT_NO_EMPTY
        );

        if (count($bullets) !== 5) {
            throw new RuntimeException('Bullet count mismatch: '.$item['sku']);
        }

        $description = '<p>'.nl2br($escape($item['description'])).'</p>';

        $description .= '<h3>Key Features</h3><ul>';

        foreach ($bullets as $bullet) {
            $description .= '<li>'.$escape(trim($bullet)).'</li>';
        }

        $description .= '</ul><h3>Product Details</h3><ul>';

        $details = [
            'Colour' => $item['colour'],
            'Material' => $item['material'],
            'Length' => $item['length'].' '.$item['length_unit'],
            'Width' => $item['width'].' '.$item['width_unit'],
            'Depth' => $item['depth'].' '.$item['depth_unit'],
            'Weight' => $item['weight'].' '.$item['weight_unit']
        ];

        foreach ($details as $label => $value) {
            if (trim((string) $value) !== '') {
                $description .= '<li>'.$escape($label).': '.$escape($value).'</li>';
            }
        }

        $description .= '</ul>';

        $values = [
            'name' => $item['name'],
            'description' => $description
        ];

        foreach ($values as $code => $value) {

            $query = DB::table('product_attribute_values')
                ->where('product_id', $id)
                ->where('attribute_id', $attributes[$code]);

            if ($query->count() !== 1) {
                throw new RuntimeException(
                    'Attribute storage requires review: '.$item['sku'].' '.$code
                );
            }

            if ($apply) {
                $query->update(['text_value' => $value]);
            }
        }

        if ($apply) {
            DB::table('product_flat')
                ->where('product_id', $id)
                ->update($values);
        }

        echo ($apply ? 'UPDATED: ' : 'PREVIEW: ')
            .$item['sku'].PHP_EOL;
    }
});

echo $apply
    ? "SUCCESS: 23 variations updated.\n"
    : "SUCCESS: Preview completed. No database changes.\n";
