<?php

namespace Webkul\Shop\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Webkul\Product\Helpers\Review;

class ProductCardResource extends JsonResource
{
    /**
     * Review helper instance.
     *
     * @var Review
     */
    protected $reviewHelper;

    /**
     * Create a new resource instance.
     *
     * @param  mixed  $resource
     */
    public function __construct($resource)
    {
        $this->reviewHelper = app(Review::class);

        parent::__construct($resource);
    }

    /**
     * Transform the resource into the slim array of {@see ProductResource} that listings and carousels render,
     * leaving out the description and gallery a product card never shows, to keep listing payloads small.
     *
     * @param  Request  $request
     * @return array
     */
    public function toArray($request)
    {
        $productTypeInstance = $this->getTypeInstance();

        $vaasraPrices = null;

        if ($this->type === 'configurable') {
            $pairs = [];

            foreach ($this->variants as $variant) {
                $type = $variant->getTypeInstance();

                if (! $type->isSaleable()) {
                    continue;
                }

                $pairs[] = [
                    'regular' => (float) $variant->price,
                    'final' => (float) $type->getFinalPrice(),
                ];
            }

            if (! empty($pairs)) {
                $first = $pairs[0];

                $uniform = collect($pairs)->every(
                    fn ($pair) => $pair === $first
                );

                if ($uniform && $first['regular'] > 0) {
                    $vaasraPrices = [
                        'regular' => [
                            'price' => $first['regular'],
                            'formatted_price' => core()->currency($first['regular']),
                        ],
                        'final' => [
                            'price' => $first['final'],
                            'formatted_price' => core()->currency($first['final']),
                        ],
                    ];
                }
            }
        } else {
            $vaasraPrices = $productTypeInstance->getProductPrices();
        }



        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'name' => $this->name,
            'url_key' => $this->url_key,
            'base_image' => product_image()->getProductBaseImage($this),
            'is_new' => (bool) $this->new,
            'is_featured' => (bool) $this->featured,
            'on_sale' => (bool) $productTypeInstance->haveDiscount(),
            'is_saleable' => (bool) $productTypeInstance->isSaleable(),
            'is_wishlist' => (bool) auth()->guard('customer')->user()?->wishlist_items
                ->where('channel_id', core()->getCurrentChannel()->id)
                ->where('product_id', $this->id)->count(),
            'min_price' => core()->formatPrice($productTypeInstance->getMinimalPrice()),
            'vaasra_prices' => $vaasraPrices,
            'price_html' => (
                isset($vaasraPrices['regular']['price'], $vaasraPrices['final']['price'])
                && $vaasraPrices['regular']['price'] > 0
                && $vaasraPrices['final']['price'] >= 0
                && $vaasraPrices['final']['price'] < $vaasraPrices['regular']['price']
            )
                ? '<span class="vs-card-selling">'.e($vaasraPrices['final']['formatted_price']).'</span>'
                    .' <span class="vs-card-mrp" style="text-decoration:line-through;font-size:13px;color:#918b83;">'.e($vaasraPrices['regular']['formatted_price']).'</span>'
                    .' <span class="vs-card-discount" style="font-size:11px;color:#536b4b;">'
                    .round((1 - $vaasraPrices['final']['price'] / $vaasraPrices['regular']['price']) * 100)
                    .'% OFF</span>'
                : $productTypeInstance->getPriceHtml(),
            'ratings' => [
                'average' => $this->reviewHelper->getAverageRating($this),
                'total' => $this->reviewHelper->getTotalRating($this),
            ],
            'reviews' => [
                'total' => $this->reviewHelper->getTotalReviews($this),
            ],
        ];
    }
}
