<?php

namespace NinetyNineX\CraftCommerceReports\console\controllers;

use Craft;
use craft\db\Query;
use yii\console\Controller;
use yii\console\ExitCode;

/**
 * Seeds fake Commerce orders for testing the reports plugin.
 */
class SeedController extends Controller
{
    public int $orders = 800;
    public int $months = 12;

    public function options($actionID): array
    {
        return array_merge(parent::options($actionID), ['orders', 'months']);
    }

    /**
     * Seed fake orders.
     *
     * Usage:
     *   ./craft commerce-reports/seed/orders
     *   ./craft commerce-reports/seed/orders --orders=500 --months=6
     */
    public function actionOrders(): int
    {
        $db = Craft::$app->getDb();

        $this->stdout("Gathering DB state...\n");

        $siteId = (int)(new Query())->select('id')->from('{{%sites}}')->scalar();
        $storeId = (int)(new Query())->select('storeId')->from('{{%commerce_site_stores}}')->where(['siteId' => $siteId])->scalar();
        $statusId = (int)(new Query())->select('id')->from('{{%commerce_orderstatuses}}')->scalar();
        $taxCatId = (int)(new Query())->select('id')->from('{{%commerce_taxcategories}}')->scalar();

        if (!$siteId || !$storeId || !$statusId || !$taxCatId) {
            $this->stderr("Missing required base data (site/store/status/taxcategory).\n");
            return ExitCode::UNSPECIFIED_ERROR;
        }

        // ── Gateways ──────────────────────────────────────────────────────────
        $this->stdout("Seeding gateways...\n");
        $gateways = [
            ['Vipps',           'vipps',          'craft\\commerce\\gateways\\Manual'],
            ['Netaxept',        'netaxept',        'craft\\commerce\\gateways\\Manual'],
            ['PayEx Gift Card', 'payexGiftCard',   'craft\\commerce\\gateways\\Manual'],
            ['Qliro',           'qliro',           'craft\\commerce\\gateways\\Manual'],
            ['Invoice',         'invoicePayment',  'craft\\commerce\\gateways\\Manual'],
        ];
        $gatewayIds = [];
        foreach ($gateways as [$name, $handle, $type]) {
            $existing = (new Query())->select('id')->from('{{%commerce_gateways}}')->where(['handle' => $handle])->scalar();
            if ($existing) {
                $gatewayIds[] = (int)$existing;
                continue;
            }
            $db->createCommand()->insert('{{%commerce_gateways}}', [
                'type' => $type,
                'name' => $name,
                'handle' => $handle,
                'settings' => '{}',
                'paymentType' => 'purchase',
                'isFrontendEnabled' => '1',
                'isArchived' => 0,
                'sortOrder' => count($gatewayIds) + 1,
                'dateCreated' => date('Y-m-d H:i:s'),
                'dateUpdated' => date('Y-m-d H:i:s'),
                'uid' => \craft\helpers\StringHelper::UUID(),
            ])->execute();
            $gatewayIds[] = (int)$db->getLastInsertID();
        }

        // ── Shipping category ─────────────────────────────────────────────────
        $shipCatId = (int)(new Query())->select('id')->from('{{%commerce_shippingcategories}}')->scalar();
        if (!$shipCatId) {
            $db->createCommand()->insert('{{%commerce_shippingcategories}}', [
                'storeId' => $storeId,
                'name' => 'General',
                'handle' => 'general',
                'default' => 1,
                'dateCreated' => date('Y-m-d H:i:s'),
                'dateUpdated' => date('Y-m-d H:i:s'),
                'uid' => \craft\helpers\StringHelper::UUID(),
            ])->execute();
            $shipCatId = (int)$db->getLastInsertID();
        }

        // ── Product type (use first existing) ─────────────────────────────────
        $productTypeId = (int)(new Query())->select('id')->from('{{%commerce_producttypes}}')->scalar();

        // ── Products & Variants ───────────────────────────────────────────────
        $this->stdout("Seeding products & variants...\n");
        $productNames = [
            'Blomsterbuketter Klassisk' => 349,
            'Premium Roser' => 599,
            'Tulipaner Blanding' => 279,
            'Julebuketter' => 449,
            'Sommerbukett' => 329,
            'Miniplante Grønn' => 199,
            'Orkide Hvit' => 399,
            'Begravelseskrans' => 799,
            'Konfirmasjonsbuketter' => 549,
            'Valentinroser' => 649,
        ];

        $variantIds = [];
        foreach ($productNames as $name => $price) {
            $sku = 'SEED-' . strtoupper(substr(md5($name), 0, 6));

            // Check if already exists
            $existing = (new Query())->select('id')->from('{{%commerce_purchasables}}')->where(['sku' => $sku])->scalar();
            if ($existing) {
                $variantIds[] = [(int)$existing, $price];
                continue;
            }

            $now = date('Y-m-d H:i:s');
            $uid1 = \craft\helpers\StringHelper::UUID();
            $uid2 = \craft\helpers\StringHelper::UUID();

            // Product element
            $db->createCommand()->insert('{{%elements}}', [
                'type' => 'craft\\commerce\\elements\\Product',
                'enabled' => 1,
                'archived' => 0,
                'dateCreated' => $now,
                'dateUpdated' => $now,
                'uid' => $uid1,
            ])->execute();
            $productId = (int)$db->getLastInsertID();

            $db->createCommand()->insert('{{%elements_sites}}', [
                'elementId' => $productId,
                'siteId' => $siteId,
                'title' => $name,
                'slug' => \craft\helpers\StringHelper::toKebabCase($name),
                'enabled' => 1,
                'dateCreated' => $now,
                'dateUpdated' => $now,
                'uid' => \craft\helpers\StringHelper::UUID(),
            ])->execute();

            $db->createCommand()->insert('{{%commerce_products}}', [
                'id' => $productId,
                'typeId' => $productTypeId,
                'postDate' => $now,
                'defaultSku' => $sku,
                'defaultPrice' => $price,
                'dateCreated' => $now,
                'dateUpdated' => $now,
                'uid' => \craft\helpers\StringHelper::UUID(),
            ])->execute();

            // Variant element
            $db->createCommand()->insert('{{%elements}}', [
                'type' => 'craft\\commerce\\elements\\Variant',
                'enabled' => 1,
                'archived' => 0,
                'dateCreated' => $now,
                'dateUpdated' => $now,
                'uid' => $uid2,
            ])->execute();
            $variantId = (int)$db->getLastInsertID();

            $db->createCommand()->insert('{{%elements_sites}}', [
                'elementId' => $variantId,
                'siteId' => $siteId,
                'title' => $name,
                'slug' => \craft\helpers\StringHelper::toKebabCase($name) . '-variant',
                'enabled' => 1,
                'dateCreated' => $now,
                'dateUpdated' => $now,
                'uid' => \craft\helpers\StringHelper::UUID(),
            ])->execute();

            $db->createCommand()->insert('{{%commerce_variants}}', [
                'id' => $variantId,
                'primaryOwnerId' => $productId,
                'isDefault' => 1,
                'dateCreated' => $now,
                'dateUpdated' => $now,
                'uid' => \craft\helpers\StringHelper::UUID(),
            ])->execute();

            $db->createCommand()->insert('{{%commerce_purchasables}}', [
                'id' => $variantId,
                'sku' => $sku,
                'description' => $name,
                'taxCategoryId' => $taxCatId,
                'dateCreated' => $now,
                'dateUpdated' => $now,
                'uid' => \craft\helpers\StringHelper::UUID(),
            ])->execute();

            // Update product with defaultVariantId
            $db->createCommand()->update('{{%commerce_products}}', ['defaultVariantId' => $variantId], ['id' => $productId])->execute();

            $variantIds[] = [$variantId, $price];
        }

        // ── User IDs for customer assignment ──────────────────────────────────
        $userIds = (new Query())->select('id')->from('{{%users}}')->where(['active' => 1])->limit(100)->column();

        // ── Coupon codes ───────────────────────────────────────────────────────
        $coupons = ['WELCOME10', 'SUMMER20', 'VINTER15', 'FRIEND25', null, null, null];

        // ── Orders ────────────────────────────────────────────────────────────
        $this->stdout("Seeding {$this->orders} orders over {$this->months} months...\n");
        $now = time();
        $startTime = strtotime("-{$this->months} months");

        for ($i = 0; $i < $this->orders; $i++) {
            $orderDate = date('Y-m-d H:i:s', rand($startTime, $now));
            $gatewayId = $gatewayIds[array_rand($gatewayIds)];
            $customerId = (rand(0, 100) < 70) ? $userIds[array_rand($userIds)] : null;
            $couponCode = $coupons[array_rand($coupons)];
            $numItems = rand(1, 3);

            $orderTotal = 0;
            $orderDiscount = 0;
            $lineItemsData = [];

            for ($j = 0; $j < $numItems; $j++) {
                [$variantId, $price] = $variantIds[array_rand($variantIds)];
                $qty = rand(1, 3);
                $subtotal = $price * $qty;
                $discount = $couponCode ? round($subtotal * 0.1, 2) : 0;
                $total = $subtotal - $discount;

                $lineItemsData[] = [
                    'variantId' => $variantId,
                    'price' => $price,
                    'qty' => $qty,
                    'subtotal' => $subtotal,
                    'total' => $total,
                    'discount' => $discount,
                ];
                $orderTotal += $total;
                $orderDiscount += $discount;
            }

            $shipping = round(rand(49, 149), 0);
            $orderTotal += $shipping;

            // Order element
            $db->createCommand()->insert('{{%elements}}', [
                'type' => 'craft\\commerce\\elements\\Order',
                'enabled' => 1,
                'archived' => 0,
                'dateCreated' => $orderDate,
                'dateUpdated' => $orderDate,
                'uid' => \craft\helpers\StringHelper::UUID(),
            ])->execute();
            $orderId = (int)$db->getLastInsertID();

            $db->createCommand()->insert('{{%elements_sites}}', [
                'elementId' => $orderId,
                'siteId' => $siteId,
                'enabled' => 1,
                'dateCreated' => $orderDate,
                'dateUpdated' => $orderDate,
                'uid' => \craft\helpers\StringHelper::UUID(),
            ])->execute();

            $orderNumber = substr(md5(uniqid((string)$orderId, true)), 0, 32);
            $email = $customerId
                ? ((new Query())->select('email')->from('{{%users}}')->where(['id' => $customerId])->scalar() ?: 'guest@example.com')
                : 'guest' . rand(1000, 9999) . '@example.com';

            $db->createCommand()->insert('{{%commerce_orders}}', [
                'id' => $orderId,
                'storeId' => $storeId,
                'gatewayId' => $gatewayId,
                'customerId' => $customerId,
                'orderStatusId' => $statusId,
                'number' => $orderNumber,
                'reference' => 'REF-' . strtoupper(substr($orderNumber, 0, 7)),
                'couponCode' => $couponCode,
                'itemTotal' => $orderTotal - $shipping,
                'itemSubtotal' => $orderTotal - $shipping + $orderDiscount,
                'totalQty' => array_sum(array_column($lineItemsData, 'qty')),
                'total' => $orderTotal,
                'totalPrice' => $orderTotal,
                'totalPaid' => $orderTotal,
                'totalDiscount' => $orderDiscount,
                'totalShippingCost' => $shipping,
                'totalTax' => 0,
                'totalTaxIncluded' => 0,
                'paidStatus' => 'paid',
                'email' => $email,
                'orderCompletedEmail' => $email,
                'isCompleted' => 1,
                'dateOrdered' => $orderDate,
                'datePaid' => $orderDate,
                'dateFirstPaid' => $orderDate,
                'currency' => 'NOK',
                'paymentCurrency' => 'NOK',
                'orderLanguage' => 'nb-NO',
                'origin' => 'web',
                'recalculationMode' => 'none',
                'shippingMethodHandle' => 'standard',
                'shippingMethodName' => 'Standard Frakt',
                'orderSiteId' => $siteId,
                'dateCreated' => $orderDate,
                'dateUpdated' => $orderDate,
                'uid' => \craft\helpers\StringHelper::UUID(),
            ])->execute();

            // Line items
            foreach ($lineItemsData as $item) {
                $db->createCommand()->insert('{{%commerce_lineitems}}', [
                    'orderId' => $orderId,
                    'type' => 'purchasable',
                    'purchasableId' => $item['variantId'],
                    'taxCategoryId' => $taxCatId,
                    'shippingCategoryId' => $shipCatId,
                    'description' => 'Product',
                    'options' => '{}',
                    'optionsSignature' => md5('{}'),
                    'price' => $item['price'],
                    'promotionalAmount' => 0,
                    'salePrice' => $item['price'],
                    'sku' => 'SEED-' . substr(md5((string)$item['variantId']), 0, 6),
                    'weight' => 0,
                    'height' => 0,
                    'length' => 0,
                    'width' => 0,
                    'subtotal' => $item['subtotal'],
                    'total' => $item['total'],
                    'qty' => $item['qty'],
                    'dateCreated' => $orderDate,
                    'dateUpdated' => $orderDate,
                    'uid' => \craft\helpers\StringHelper::UUID(),
                ])->execute();
            }

            // Adjustments: shipping + optional discount
            $db->createCommand()->insert('{{%commerce_orderadjustments}}', [
                'orderId' => $orderId,
                'type' => 'shipping',
                'name' => 'Shipping',
                'description' => 'Standard Frakt',
                'amount' => $shipping,
                'included' => 0,
                'isEstimated' => 0,
                'dateCreated' => $orderDate,
                'dateUpdated' => $orderDate,
                'uid' => \craft\helpers\StringHelper::UUID(),
            ])->execute();

            if ($orderDiscount > 0) {
                $db->createCommand()->insert('{{%commerce_orderadjustments}}', [
                    'orderId' => $orderId,
                    'type' => 'discount',
                    'name' => 'Coupon: ' . $couponCode,
                    'description' => 'Coupon discount',
                    'amount' => -$orderDiscount,
                    'included' => 0,
                    'isEstimated' => 0,
                    'dateCreated' => $orderDate,
                    'dateUpdated' => $orderDate,
                    'uid' => \craft\helpers\StringHelper::UUID(),
                ])->execute();
            }

            // Transaction
            $db->createCommand()->insert('{{%commerce_transactions}}', [
                'orderId' => $orderId,
                'gatewayId' => $gatewayId,
                'userId' => $customerId,
                'hash' => substr(md5(uniqid('', true)), 0, 32),
                'type' => 'purchase',
                'amount' => $orderTotal,
                'paymentAmount' => $orderTotal,
                'currency' => 'NOK',
                'paymentCurrency' => 'NOK',
                'paymentRate' => 1,
                'status' => 'success',
                'reference' => 'TXN-' . strtoupper(substr(md5(uniqid('', true)), 0, 10)),
                'dateCreated' => $orderDate,
                'dateUpdated' => $orderDate,
                'uid' => \craft\helpers\StringHelper::UUID(),
            ])->execute();

            if (($i + 1) % 100 === 0) {
                $this->stdout("  {$i}/{$this->orders} orders created...\n");
            }
        }

        $this->stdout("Done! {$this->orders} orders seeded.\n");
        $this->stdout("Run: ./craft commerce-reports/aggregate/last-days --days=" . ($this->months * 31) . "\n");

        return ExitCode::OK;
    }

    /**
     * Remove all seeded data (orders, products, gateways created by this seeder).
     */
    public function actionClean(): int
    {
        $db = Craft::$app->getDb();
        $this->stdout("Cleaning seeded data...\n");

        // Find seeded purchasable IDs
        $skus = (new Query())
            ->select('id')
            ->from('{{%commerce_purchasables}}')
            ->where(['like', 'sku', 'SEED-%'])
            ->column();

        if ($skus) {
            // Line items for seeded variants
            $orderIds = (new Query())
                ->select('orderId')
                ->from('{{%commerce_lineitems}}')
                ->where(['purchasableId' => $skus])
                ->distinct()
                ->column();

            if ($orderIds) {
                $db->createCommand()->delete('{{%commerce_transactions}}', ['orderId' => $orderIds])->execute();
                $db->createCommand()->delete('{{%commerce_orderadjustments}}', ['orderId' => $orderIds])->execute();
                $db->createCommand()->delete('{{%commerce_lineitems}}', ['orderId' => $orderIds])->execute();
                $db->createCommand()->delete('{{%commerce_orders}}', ['id' => $orderIds])->execute();
                $db->createCommand()->delete('{{%elements_sites}}', ['elementId' => $orderIds])->execute();
                $db->createCommand()->delete('{{%elements}}', ['id' => $orderIds])->execute();
                $this->stdout("Removed " . count($orderIds) . " orders.\n");
            }

            // Variant & product elements
            $variantElementIds = (new Query())->select('id')->from('{{%commerce_purchasables}}')->where(['like', 'sku', 'SEED-%'])->column();
            $productIds = (new Query())->select('primaryOwnerId')->from('{{%commerce_variants}}')->where(['id' => $variantElementIds])->column();

            $db->createCommand()->delete('{{%commerce_purchasables}}', ['id' => $variantElementIds])->execute();
            $db->createCommand()->delete('{{%commerce_variants}}', ['id' => $variantElementIds])->execute();
            $db->createCommand()->delete('{{%elements_sites}}', ['elementId' => $variantElementIds])->execute();
            $db->createCommand()->delete('{{%elements}}', ['id' => $variantElementIds])->execute();

            if ($productIds) {
                $db->createCommand()->delete('{{%commerce_products}}', ['id' => $productIds])->execute();
                $db->createCommand()->delete('{{%elements_sites}}', ['elementId' => $productIds])->execute();
                $db->createCommand()->delete('{{%elements}}', ['id' => $productIds])->execute();
            }
        }

        // Remove seeded gateways
        $handles = ['vipps', 'netaxept', 'payexGiftCard', 'qliro', 'invoicePayment'];
        $db->createCommand()->delete('{{%commerce_gateways}}', ['handle' => $handles])->execute();

        // Clean report tables
        $db->createCommand()->truncateTable('{{%commerce_reports_daily_stats}}')->execute();
        $db->createCommand()->truncateTable('{{%commerce_reports_payment_stats}}')->execute();
        $db->createCommand()->truncateTable('{{%commerce_reports_category_stats}}')->execute();
        $db->createCommand()->truncateTable('{{%commerce_reports_customer_stats}}')->execute();
        $db->createCommand()->truncateTable('{{%commerce_reports_coupon_stats}}')->execute();

        $this->stdout("Clean complete.\n");
        return ExitCode::OK;
    }
}
