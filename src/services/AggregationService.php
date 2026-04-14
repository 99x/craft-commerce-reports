<?php

namespace NinetyNineX\CraftCommerceReports\services;

use Craft;
use craft\base\Component;
use craft\db\Query;
use NinetyNineX\CraftCommerceReports\Plugin;
use yii\db\Expression;

class AggregationService extends Component
{
    private bool $initialized = false;

    public function init(): void
    {
        parent::init();
        $this->initialize();
    }

    private function initialize(): void
    {
        if ($this->initialized === true) {
            return;
        }
        // No settings or env vars to read for this service
        $this->initialized = true;
    }

    public function buildAggregatesForDateRange(string $startDate, string $endDate): void
    {
        $sites = array_map(fn($site) => $site->id, Craft::$app->getSites()->getAllSites());

        $transaction = Craft::$app->getDb()->beginTransaction();
        try {
            foreach ($sites as $siteId) {
                $this->buildDailyStatsForRange($startDate, $endDate, $siteId);
                $this->buildPaymentStatsForRange($startDate, $endDate, $siteId);
                $this->buildCategoryStatsForRange($startDate, $endDate, $siteId);
                $this->buildCustomerStatsForRange($startDate, $endDate, $siteId);
                $this->buildCouponStatsForRange($startDate, $endDate, $siteId);
            }
            $transaction->commit();
        } catch (\Throwable $e) {
            $transaction->rollBack();
            throw $e;
        }
    }

    public function buildCategoryStatsForDateRange(string $startDate, string $endDate): void
    {
        $sites = array_map(fn($site) => $site->id, Craft::$app->getSites()->getAllSites());

        $transaction = Craft::$app->getDb()->beginTransaction();
        try {
            foreach ($sites as $siteId) {
                $this->buildCategoryStatsForRange($startDate, $endDate, $siteId);
            }
            $transaction->commit();
        } catch (\Throwable $e) {
            $transaction->rollBack();
            throw $e;
        }
    }

    private function buildDailyStatsForRange(string $startDate, string $endDate, int $siteId): void
    {
        $startOfPeriod = $startDate . ' 00:00:00';
        $endOfPeriod = $endDate . ' 23:59:59';

        // Get general sales stats grouped by date
        $salesStats = (new Query())
            ->select([
                'date' => new Expression('DATE(o.dateOrdered)'),
                'totalOrders' => new Expression('COUNT(DISTINCT o.id)'),
                'totalSales' => new Expression('SUM(o.total)'),
                'totalActiveUserOrders' => new Expression('SUM(CASE WHEN o.customerId IS NOT NULL AND u.active = 1 THEN 1 ELSE 0 END)'),
                'totalInactiveUserOrders' => new Expression('SUM(CASE WHEN o.customerId IS NULL OR u.active = 0 THEN 1 ELSE 0 END)'),
                'totalActiveUserSales' => new Expression('SUM(CASE WHEN o.customerId IS NOT NULL AND u.active = 1 THEN o.total ELSE 0 END)'),
                'totalInactiveUserSales' => new Expression('SUM(CASE WHEN o.customerId IS NULL OR u.active = 0 THEN o.total ELSE 0 END)'),
            ])
            ->from(['o' => '{{%commerce_orders}}'])
            ->leftJoin(['u' => '{{%users}}'], 'o.customerId = u.id')
            ->innerJoin(['e' => '{{%elements}}'], 'e.id = o.id')
            ->where([
                'o.orderSiteId' => $siteId,
                'o.isCompleted' => true,
                'e.archived' => false,
                'e.dateDeleted' => null,
                'e.draftId' => null,
                'e.revisionId' => null,
            ])
            ->andWhere(['>=', 'o.dateOrdered', $startOfPeriod])
            ->andWhere(['<=', 'o.dateOrdered', $endOfPeriod])
            ->groupBy([new Expression('DATE(o.dateOrdered)')])
            ->all();

        // Get abandoned carts stats grouped by date
        $abandonedStats = (new Query())
            ->select([
                'date' => new Expression('DATE(o.dateUpdated)'),
                'totalAbandonedCarts' => new Expression('SUM(CASE WHEN o.isCompleted = FALSE AND o.total > 0 AND TIMESTAMPDIFF(HOUR, o.dateUpdated, NOW()) >= 24 THEN 1 ELSE 0 END)'),
                'totalAbandonedCartsValue' => new Expression('SUM(CASE WHEN o.isCompleted = FALSE AND o.total > 0 AND TIMESTAMPDIFF(HOUR, o.dateUpdated, NOW()) >= 24 THEN o.total ELSE 0 END)'),
                'totalCarts' => new Expression('COUNT(DISTINCT o.id)'),
            ])
            ->from(['o' => '{{%commerce_orders}}'])
            ->innerJoin(['e' => '{{%elements}}'], 'e.id = o.id')
            ->where([
                'o.orderSiteId' => $siteId,
                'e.archived' => false,
                'e.dateDeleted' => null,
                'e.draftId' => null,
                'e.revisionId' => null,
            ])
            ->andWhere(['>=', 'o.dateUpdated', $startOfPeriod])
            ->andWhere(['<=', 'o.dateUpdated', $endOfPeriod])
            ->groupBy([new Expression('DATE(o.dateUpdated)')])
            ->all();

        $combinedStats = [];

        foreach ($salesStats as $stat) {
            $date = $stat['date'];
            $combinedStats[$date] = $stat;
        }

        foreach ($abandonedStats as $stat) {
            $date = $stat['date'];
            if (!isset($combinedStats[$date])) {
                $combinedStats[$date] = [
                    'totalOrders' => 0,
                    'totalSales' => 0,
                    'totalActiveUserOrders' => 0,
                    'totalInactiveUserOrders' => 0,
                    'totalActiveUserSales' => 0,
                    'totalInactiveUserSales' => 0,
                ];
            }
            $combinedStats[$date] = array_merge($combinedStats[$date], $stat);
        }

        // Batch insert daily stats
        $this->batchInsertDailyStats($siteId, $combinedStats);
    }

    private function buildPaymentStatsForRange(string $startDate, string $endDate, int $siteId): void
    {
        $startOfPeriod = $startDate . ' 00:00:00';
        $endOfPeriod = $endDate . ' 23:59:59';

        $paymentStats = (new Query())
            ->select([
                'date' => new Expression('DATE(o.dateOrdered)'),
                'gatewayId' => 'g.id',
                'gatewayName' => 'g.name',
                'totalSales' => new Expression('SUM(o.total)'),
                'totalOrders' => new Expression('COUNT(o.id)'),
            ])
            ->from(['o' => '{{%commerce_orders}}'])
            ->innerJoin(['g' => '{{%commerce_gateways}}'], 'o.gatewayId = g.id')
            ->innerJoin(['e' => '{{%elements}}'], 'e.id = o.id')
            ->where([
                'o.orderSiteId' => $siteId,
                'o.isCompleted' => true,
                'e.archived' => false,
                'e.dateDeleted' => null,
                'e.draftId' => null,
                'e.revisionId' => null,
            ])
            ->andWhere(['>=', 'o.dateOrdered', $startOfPeriod])
            ->andWhere(['<=', 'o.dateOrdered', $endOfPeriod])
            ->groupBy(['DATE(o.dateOrdered)', 'g.id', 'g.name'])
            ->all();

        $this->batchInsertPaymentStats($siteId, $paymentStats);
    }

    private function buildCategoryStatsForRange(string $startDate, string $endDate, int $siteId): void
    {
        $settings = Plugin::getInstance()->getSettings();
        $categoryFieldHandle = $settings->salesByProductCategoryField;

        if (!$categoryFieldHandle) {
            return;
        }

        $field = Craft::$app->fields->getFieldByHandle($categoryFieldHandle);
        if (!$field) {
            return;
        }

        $startOfPeriod = $startDate . ' 00:00:00';
        $endOfPeriod = $endDate . ' 23:59:59';

        $categoryStats = (new Query())
            ->select([
                'date' => new Expression('DATE(o.dateOrdered)'),
                'categoryId' => 'c.id',
                'categoryTitle' => 'es.title',
                'totalSales' => new Expression('SUM(li.total)'),
                'totalOrders' => new Expression('COUNT(DISTINCT o.id)'),
                'totalDiscount' => new Expression('COALESCE(SUM(-CASE WHEN aj.amount < 0 THEN aj.amount ELSE 0 END), 0)'),
            ])
            ->from(['c' => '{{%categories}}'])
            ->innerJoin(['el_cat' => '{{%elements}}'], 'c.id = el_cat.id')
            ->innerJoin(['es' => '{{%elements_sites}}'], 'c.id = es.elementId AND es.siteId = :siteId', [':siteId' => $siteId])
            ->innerJoin(['r' => '{{%relations}}'], 'c.id = r.targetId AND (r.sourceSiteId = :siteId OR r.sourceSiteId IS NULL)', [':siteId' => $siteId])
            ->innerJoin(['p' => '{{%commerce_products}}'], 'r.sourceId = p.id')
            ->innerJoin(['el_prod' => '{{%elements}}'], 'p.id = el_prod.id')
            ->innerJoin(['v' => '{{%commerce_variants}}'], 'p.id = v.primaryOwnerId')
            ->innerJoin(['li' => '{{%commerce_lineitems}}'], 'v.id = li.purchasableId')
            ->innerJoin(['o' => '{{%commerce_orders}}'], 'li.orderId = o.id')
            ->innerJoin(['el_ord' => '{{%elements}}'], 'el_ord.id = o.id')
            ->leftJoin(['aj' => '{{%commerce_orderadjustments}}'], 'aj.lineItemId = li.id AND aj.type IN ("discount", "sale")')
            ->where([
                'r.fieldId' => $field->id,
                'el_cat.enabled' => 1,
                'el_prod.enabled' => 1,
                'es.enabled' => 1,
                'o.orderSiteId' => $siteId,
                'o.isCompleted' => true,
                'el_ord.archived' => false,
                'el_ord.dateDeleted' => null,
                'el_ord.draftId' => null,
                'el_ord.revisionId' => null,
            ])
            ->andWhere(['>=', 'o.dateOrdered', $startOfPeriod])
            ->andWhere(['<=', 'o.dateOrdered', $endOfPeriod])
            ->groupBy(['DATE(o.dateOrdered)', 'c.id', 'es.title'])
            ->all();

        $this->batchInsertCategoryStats($siteId, $categoryStats);
    }

    private function buildCustomerStatsForRange(string $startDate, string $endDate, int $siteId): void
    {
        $startOfPeriod = $startDate . ' 00:00:00';
        $endOfPeriod = $endDate . ' 23:59:59';

        $customerStats = (new Query())
            ->select([
                'date' => new Expression('DATE(o.dateOrdered)'),
                'customerId' => 'c.id',
                'customerName' => 'c.fullName',
                'totalSales' => new Expression('SUM(o.total)'),
                'totalOrders' => new Expression('COUNT(o.id)'),
            ])
            ->from(['o' => '{{%commerce_orders}}'])
            ->innerJoin(['c' => '{{%users}}'], 'o.customerId = c.id')
            ->innerJoin(['e' => '{{%elements}}'], 'e.id = o.id')
            ->where([
                'o.orderSiteId' => $siteId,
                'o.isCompleted' => true,
                'e.archived' => false,
                'e.dateDeleted' => null,
                'e.draftId' => null,
                'e.revisionId' => null,
            ])
            ->andWhere(['>=', 'o.dateOrdered', $startOfPeriod])
            ->andWhere(['<=', 'o.dateOrdered', $endOfPeriod])
            ->groupBy(['DATE(o.dateOrdered)', 'c.id', 'c.fullName'])
            ->all();

        $this->batchInsertCustomerStats($siteId, $customerStats);
    }

    private function batchInsertDailyStats(int $siteId, array $combinedStats): void
    {
        if (empty($combinedStats)) {
            return;
        }

        $db = Craft::$app->getDb();

        foreach ($combinedStats as $date => $data) {
            $totalOrders = (int)($data['totalOrders'] ?? 0);
            $totalSales = (float)($data['totalSales'] ?? 0);
            $totalCarts = (int)($data['totalCarts'] ?? 0);

            if ($totalOrders == 0 && $totalSales == 0 && $totalCarts == 0) {
                continue;
            }

            $params = [
                'siteId' => $siteId,
                'date' => $date,
                'totalOrders' => $totalOrders,
                'totalSales' => $totalSales,
                'totalActiveUserOrders' => (int)($data['totalActiveUserOrders'] ?? 0),
                'totalInactiveUserOrders' => (int)($data['totalInactiveUserOrders'] ?? 0),
                'totalActiveUserSales' => (float)($data['totalActiveUserSales'] ?? 0),
                'totalInactiveUserSales' => (float)($data['totalInactiveUserSales'] ?? 0),
                'totalAbandonedCarts' => (int)($data['totalAbandonedCarts'] ?? 0),
                'totalAbandonedCartsValue' => (float)($data['totalAbandonedCartsValue'] ?? 0),
                'totalCarts' => $totalCarts,
            ];

            $db->createCommand()
                ->upsert('{{%commerce_reports_daily_stats}}', $params, [
                    'totalOrders' => $params['totalOrders'],
                    'totalSales' => $params['totalSales'],
                    'totalActiveUserOrders' => $params['totalActiveUserOrders'],
                    'totalInactiveUserOrders' => $params['totalInactiveUserOrders'],
                    'totalActiveUserSales' => $params['totalActiveUserSales'],
                    'totalInactiveUserSales' => $params['totalInactiveUserSales'],
                    'totalAbandonedCarts' => $params['totalAbandonedCarts'],
                    'totalAbandonedCartsValue' => $params['totalAbandonedCartsValue'],
                    'totalCarts' => $params['totalCarts'],
                    'dateUpdated' => new Expression('NOW()'),
                ])
                ->execute();
        }
    }

    private function batchInsertPaymentStats(int $siteId, array $paymentStats): void
    {
        if (empty($paymentStats)) {
            return;
        }

        $db = Craft::$app->getDb();

        foreach ($paymentStats as $stat) {
            $totalSales = (float)($stat['totalSales'] ?? 0);
            $totalOrders = (int)($stat['totalOrders'] ?? 0);

            if ($totalSales == 0.0 && $totalOrders == 0) {
                continue;
            }

            $params = [
                'siteId' => $siteId,
                'gatewayId' => (int)$stat['gatewayId'],
                'gatewayName' => $stat['gatewayName'],
                'date' => $stat['date'],
                'totalSales' => $totalSales,
                'totalOrders' => $totalOrders,
            ];

            $db->createCommand()
                ->upsert('{{%commerce_reports_payment_stats}}', $params, [
                    'gatewayName' => $params['gatewayName'],
                    'totalSales' => $params['totalSales'],
                    'totalOrders' => $params['totalOrders'],
                    'dateUpdated' => new Expression('NOW()'),
                ])
                ->execute();
        }
    }

    private function batchInsertCategoryStats(int $siteId, array $categoryStats): void
    {
        if (empty($categoryStats)) {
            return;
        }

        $db = Craft::$app->getDb();

        foreach ($categoryStats as $stat) {
            $totalSales = (float)($stat['totalSales'] ?? 0);
            $totalOrders = (int)($stat['totalOrders'] ?? 0);
            $totalDiscount = (float)($stat['totalDiscount'] ?? 0);

            if ($totalSales == 0.0 && $totalOrders == 0 && $totalDiscount == 0.0) {
                continue;
            }

            $params = [
                'siteId' => $siteId,
                'categoryId' => (int)$stat['categoryId'],
                'categoryTitle' => $stat['categoryTitle'],
                'date' => $stat['date'],
                'totalSales' => $totalSales,
                'totalOrders' => $totalOrders,
                'totalDiscount' => $totalDiscount,
            ];

            $db->createCommand()
                ->upsert('{{%commerce_reports_category_stats}}', $params, [
                    'categoryTitle' => $params['categoryTitle'],
                    'totalSales' => $params['totalSales'],
                    'totalOrders' => $params['totalOrders'],
                    'totalDiscount' => $params['totalDiscount'],
                    'dateUpdated' => new Expression('NOW()'),
                ])
                ->execute();
        }
    }

    private function batchInsertCustomerStats(int $siteId, array $customerStats): void
    {
        if (empty($customerStats)) {
            return;
        }

        $db = Craft::$app->getDb();

        foreach ($customerStats as $data) {
            $totalSales = (float)($data['totalSales'] ?? 0);
            $totalOrders = (int)($data['totalOrders'] ?? 0);

            if ($totalSales == 0.0 && $totalOrders == 0) {
                continue;
            }

            $params = [
                'siteId' => $siteId,
                'customerId' => (int)$data['customerId'],
                'customerName' => $data['customerName'] ?? 'n/a',
                'date' => $data['date'],
                'totalSales' => $totalSales,
                'totalOrders' => $totalOrders,
            ];

            $db->createCommand()
                ->upsert('{{%commerce_reports_customer_stats}}', $params, [
                    'customerName' => $params['customerName'],
                    'totalSales' => $params['totalSales'],
                    'totalOrders' => $params['totalOrders'],
                    'dateUpdated' => new Expression('NOW()'),
                ])
                ->execute();
        }
    }

    public function cleanData(int $daysToDelete): void
    {
        $cutoffDate = date('Y-m-d', strtotime("-{$daysToDelete} days"));

        $tables = [
            '{{%commerce_reports_daily_stats}}',
            '{{%commerce_reports_payment_stats}}',
            '{{%commerce_reports_category_stats}}',
            '{{%commerce_reports_customer_stats}}',
            '{{%commerce_reports_coupon_stats}}',
        ];

        foreach ($tables as $table) {
            Craft::$app->getDb()->createCommand()
                ->delete($table, ['>=', 'date', $cutoffDate])
                ->execute();
        }
    }

    public function buildCouponStatsForRange(string $startDate, string $endDate, int $siteId): void
    {
        $startOfPeriod = $startDate . ' 00:00:00';
        $endOfPeriod = $endDate . ' 23:59:59';

        $ordersWithCoupons = (new Query())
            ->select([
                'date' => new Expression('DATE(o.dateOrdered)'),
                'couponCode' => 'o.couponCode',
                'totalOrders' => new Expression('COUNT(DISTINCT o.id)'),
                'totalSales' => new Expression('SUM(o.total)'),
                'totalDiscount' => new Expression('SUM(o.totalDiscount)'),
            ])
            ->from(['o' => '{{%commerce_orders}}'])
            ->innerJoin(['e' => '{{%elements}}'], 'e.id = o.id')
            ->where([
                'o.isCompleted' => true,
                'o.orderSiteId' => $siteId,
                'e.archived' => false,
                'e.dateDeleted' => null,
                'e.draftId' => null,
                'e.revisionId' => null,
            ])
            ->andWhere(['is not', 'o.couponCode', null])
            ->andWhere(['>=', 'o.dateOrdered', $startOfPeriod])
            ->andWhere(['<=', 'o.dateOrdered', $endOfPeriod])
            ->groupBy([new Expression('DATE(o.dateOrdered)'), 'o.couponCode'])
            ->all();

        Craft::$app->getDb()->createCommand()
            ->delete('{{%commerce_reports_coupon_stats}}', [
                'and',
                ['siteId' => $siteId],
                ['>=', 'date', $startDate],
                ['<=', 'date', $endDate],
            ])
            ->execute();

        // Insert new aggregated data
        foreach ($ordersWithCoupons as $data) {
            $this->insertCouponStats($siteId, $data);
        }
    }

    private function insertCouponStats(int $siteId, array $data): void
    {
        $now = new \DateTime();
        
        $totalSales = (float)($data['totalSales'] ?? 0);
        $totalOrders = (int)($data['totalOrders'] ?? 0);
        $totalDiscount = (float)($data['totalDiscount'] ?? 0);
        
        if ($totalSales == 0.0 && $totalOrders == 0) {
            return;
        }
        
        Craft::$app->getDb()->createCommand()
            ->insert('{{%commerce_reports_coupon_stats}}', [
                'siteId' => $siteId,
                'date' => $data['date'],
                'couponCode' => $data['couponCode'] ?? 'Unknown',
                'totalSales' => $totalSales,
                'totalDiscount' => $totalDiscount,
                'totalOrders' => $totalOrders,
                'dateCreated' => $now->format('Y-m-d H:i:s'),
                'dateUpdated' => $now->format('Y-m-d H:i:s'),
                'uid' => \Craft::$app->getSecurity()->generateRandomString(36),
            ])
            ->execute();
    }
}
