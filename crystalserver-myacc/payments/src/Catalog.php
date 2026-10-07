<?php
declare(strict_types=1);
namespace Crystal\Payments;

final class Catalog
{
    public static function all(): array
    {
        $items = [];
        foreach (['coins' => [[100,1000],[300,3000],[500,5000],[1000,10000],[3200,30000],[5400,50000],[10900,100000],[27500,250000]], 'vip' => [[30,3600],[90,10200],[180,19400],[360,36700]]] as $type => $packages) {
            foreach ($packages as [$quantity,$amount]) {
                $items[] = ['product_id' => $type . '_' . $quantity, 'product_type' => $type, 'quantity' => $quantity, 'amount_cents' => $amount, 'currency' => 'BRL', 'catalog_version' => 1];
            }
        }
        return $items;
    }

    public static function get(string $productId): array
    {
        foreach (self::all() as $item) {
            if ($item['product_id'] === $productId) return $item;
        }
        throw new \DomainException('unknown_product');
    }
}
