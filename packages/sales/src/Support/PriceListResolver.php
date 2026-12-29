<?php

namespace Modules\Sales\Support;

use App\Contracts\PriceResolver;
use App\Models\CatalogItem;
use App\Models\Customer;
use Modules\Sales\Models\CustomerSalesSetting;
use Modules\Sales\Models\PriceList;
use Modules\Sales\Models\PriceListItem;

/**
 * Vale il primo listino in vigore che contiene la voce: quello del cliente,
 * poi quello del suo gruppo, poi il predefinito. Altrimenti il prezzo base.
 */
final class PriceListResolver implements PriceResolver
{
    public function resolve(CatalogItem $item, ?Customer $customer): array
    {
        $setting = $customer === null ? null : CustomerSalesSetting::query()->with('group')->where('customer_id', $customer->id)->first();

        $candidates = [
            $setting?->price_list_id,
            $setting?->group?->price_list_id,
            PriceList::query()->current()->where('is_default', true)->value('id'),
        ];

        foreach (array_filter($candidates) as $listId) {
            $row = PriceListItem::query()->where('price_list_id', $listId)->where('catalog_item_id', $item->id)
                ->whereIn('price_list_id', PriceList::query()->current()->select('id'))->first();

            if ($row !== null) {
                return ['unit_price' => (string) ($row->price ?? $item->base_price), 'discount_percent' => (string) $row->discount_percent];
            }
        }

        return ['unit_price' => (string) $item->base_price, 'discount_percent' => '0'];
    }
}
