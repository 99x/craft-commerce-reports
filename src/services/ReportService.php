<?php

namespace NinetyNineX\CraftCommerceReports\services;

use Craft;
use craft\base\Component;
use craft\commerce\Plugin as Commerce;
use craft\db\Query;
use NinetyNineX\CraftCommerceReports\conditions\ReportFilterConditionSimple;
use NinetyNineX\CraftCommerceReports\Plugin;
use yii\db\Expression;

class ReportService extends Component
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

    /** @return array<string, array{name: string, label: string, url: string}> */
    public function getReportOptions(): array
    {
        $reportOptions = [
            'sales-by-volume' => [
                'name' => 'sales-by-volume',
                'label' => 'Sales by Volume',
                'url' => 'commerce-reports/sales-by-volume',
            ],
            'sales-by-value' => [
                'name' => 'sales-by-value',
                'label' => 'Sales by Value',
                'url' => 'commerce-reports/sales-by-value',
            ],
            'sales-by-category' => [
                'name' => 'sales-by-category',
                'label' => 'Sales by Category',
                'url' => 'commerce-reports/sales-by-category',
            ],
            'sales-by-payment' => [
                'name' => 'sales-by-payment',
                'label' => 'Sales by Payment method',
                'url' => 'commerce-reports/sales-by-payment',
            ],
            'sales-by-customer' => [
                'name' => 'sales-by-customer',
                'label' => 'Sales by Customer',
                'url' => 'commerce-reports/sales-by-customer',
            ],
            'sales-by-user-type' => [
                'name' => 'sales-by-user-type',
                'label' => 'Sales by User type',
                'url' => 'commerce-reports/sales-by-user-type',
            ],
            'abandoned-carts' => [
                'name' => 'abandoned-carts',
                'label' => 'Abandoned Carts',
                'url' => 'commerce-reports/abandoned-carts',
            ],
            'discounts-by-product-and-category' => [
                'name' => 'discounts-by-product-and-category',
                'label' => 'Discounts by Category',
                'url' => 'commerce-reports/discounts-by-product-and-category',
            ],
        ];
        return $reportOptions;
    }
    
    /** @return array<string, mixed> */
    public function getReportData(string $reportType, ReportFilterConditionSimple $filterCondition): array
    {
        $data = match ($reportType) {
            'sales-by-volume' => $this->getSalesByVolume($filterCondition),
            'sales-by-value' => $this->getSalesByValue($filterCondition),
            'sales-by-category' => $this->getSalesByCategory($filterCondition),
            'sales-by-payment' => $this->getSalesByPaymentMethod($filterCondition),
            'sales-by-customer' => $this->getSalesByCustomer($filterCondition),
            'sales-by-user-type' => $this->getSalesByUserType($filterCondition),
            'abandoned-carts' => $this->getAbandonedCarts($filterCondition),
            'discounts-by-product-and-category' => $this->getDiscountsByProductAndCategory($filterCondition),
            default => [],
        };

        return $data;
    }

    /** @return array<string, mixed> */
    public function getAbandonedCarts(ReportFilterConditionSimple $filterCondition): array
    {
        $siteId = $filterCondition->getSiteId();
        $startDate = $filterCondition->getStartDate();
        $endDate = $filterCondition->getEndDate();
        $period = $filterCondition->period ?? 'monthly';

        $periodConfig = match ($period) {
            'daily' => [
                'select' => [
                    'date' => new Expression('DATE([[commerce_orders.dateUpdated]])'),
                    'totalAbandoned' => new Expression('SUM(CASE WHEN [[commerce_orders.isCompleted]] = FALSE AND [[commerce_orders.total]] > 0 AND TIMESTAMPDIFF(HOUR, [[commerce_orders.dateUpdated]], NOW()) >= 24 THEN 1 ELSE 0 END)'),
                    'totalValue' => new Expression('SUM(CASE WHEN [[commerce_orders.isCompleted]] = FALSE AND [[commerce_orders.total]] > 0 AND TIMESTAMPDIFF(HOUR, [[commerce_orders.dateUpdated]], NOW()) >= 24 THEN [[commerce_orders.total]] ELSE 0 END)'),
                    'totalCarts' => new Expression('COUNT(DISTINCT [[commerce_orders.id]])'),
                ],
                'groupBy' => ['date'],
            ],
            'weekly' => [
                'select' => [
                    'year' => new Expression('YEAR([[commerce_orders.dateUpdated]])'),
                    'week' => new Expression('WEEK([[commerce_orders.dateUpdated]], 1)'),
                    'totalAbandoned' => new Expression('SUM(CASE WHEN [[commerce_orders.isCompleted]] = FALSE AND [[commerce_orders.total]] > 0 AND TIMESTAMPDIFF(HOUR, [[commerce_orders.dateUpdated]], NOW()) >= 24 THEN 1 ELSE 0 END)'),
                    'totalValue' => new Expression('SUM(CASE WHEN [[commerce_orders.isCompleted]] = FALSE AND [[commerce_orders.total]] > 0 AND TIMESTAMPDIFF(HOUR, [[commerce_orders.dateUpdated]], NOW()) >= 24 THEN [[commerce_orders.total]] ELSE 0 END)'),
                    'totalCarts' => new Expression('COUNT(DISTINCT [[commerce_orders.id]])'),
                ],
                'groupBy' => ['year', 'week'],
            ],
            'yearly' => [
                'select' => [
                    'year' => new Expression('YEAR([[commerce_orders.dateUpdated]])'),
                    'totalAbandoned' => new Expression('SUM(CASE WHEN [[commerce_orders.isCompleted]] = FALSE AND [[commerce_orders.total]] > 0 AND TIMESTAMPDIFF(HOUR, [[commerce_orders.dateUpdated]], NOW()) >= 24 THEN 1 ELSE 0 END)'),
                    'totalValue' => new Expression('SUM(CASE WHEN [[commerce_orders.isCompleted]] = FALSE AND [[commerce_orders.total]] > 0 AND TIMESTAMPDIFF(HOUR, [[commerce_orders.dateUpdated]], NOW()) >= 24 THEN [[commerce_orders.total]] ELSE 0 END)'),
                    'totalCarts' => new Expression('COUNT(DISTINCT [[commerce_orders.id]])'),
                ],
                'groupBy' => ['year'],
            ],
            default => [
                'select' => [
                    'year' => new Expression('YEAR([[commerce_orders.dateUpdated]])'),
                    'month' => new Expression('MONTH([[commerce_orders.dateUpdated]])'),
                    'totalAbandoned' => new Expression('SUM(CASE WHEN [[commerce_orders.isCompleted]] = FALSE AND [[commerce_orders.total]] > 0 AND TIMESTAMPDIFF(HOUR, [[commerce_orders.dateUpdated]], NOW()) >= 24 THEN 1 ELSE 0 END)'),
                    'totalValue' => new Expression('SUM(CASE WHEN [[commerce_orders.isCompleted]] = FALSE AND [[commerce_orders.total]] > 0 AND TIMESTAMPDIFF(HOUR, [[commerce_orders.dateUpdated]], NOW()) >= 24 THEN [[commerce_orders.total]] ELSE 0 END)'),
                    'totalCarts' => new Expression('COUNT(DISTINCT [[commerce_orders.id]])'),
                ],
                'groupBy' => ['year', 'month'],
            ],
        };

        $abandonedData = (new Query())
            ->select($periodConfig['select'])
            ->from(['commerce_orders' => '{{%commerce_orders}}'])
            ->innerJoin(['elements' => '{{%elements}}'], 'elements.id = commerce_orders.id')
            ->where(['and', ['>=', 'commerce_orders.dateUpdated', $startDate], ['<=', 'commerce_orders.dateUpdated', $endDate]])
            ->andWhere(['commerce_orders.orderSiteId' => $siteId])
            ->andWhere(['elements.archived' => false])
            ->andWhere(['elements.dateDeleted' => null])
            ->andWhere(['elements.draftId' => null])
            ->andWhere(['elements.revisionId' => null])
            ->groupBy($periodConfig['groupBy'])
            ->orderBy($this->getOrderByForPeriod($period))
            ->all();

        $labels = [];
        $abandonedCounts = [];
        $abandonedValues = [];
        $abandonedRates = [];

        foreach ($abandonedData as $row) {
            $labels[] = $this->formatPeriodLabel($row, $period);
            $abandonedCounts[] = (int)($row['totalAbandoned'] ?? 0);
            $abandonedValues[] = number_format($row['totalValue'] ?? 0, 2, '.', '');
            $abandonedRates[] = ($row['totalCarts'] ?? 0) > 0
                ? number_format(($row['totalAbandoned'] / $row['totalCarts']) * 100, 1, '.', '')
                : '0';
        }

        return [
            'labels' => $labels,
            'abandonedCounts' => $abandonedCounts,
            'abandonedValues' => $abandonedValues,
            'abandonedRates' => $abandonedRates,
            'filterLegend' => "From {$startDate} to {$endDate}",
        ];
    }

    /** @return array<string, mixed> */
    public function getSalesByCustomer(ReportFilterConditionSimple $filterCondition): array
    {
        $siteId = $filterCondition->getSiteId();
        $startDate = $filterCondition->getStartDate();
        $endDate = $filterCondition->getEndDate();
        $limit = 20;

        $query = (new Query())
            ->select([
                'customerName' => 'c.fullName',
                'totalSales' => new Expression('SUM(o.total)'),
            ])
            ->from(['o' => '{{%commerce_orders}}'])
            ->innerJoin(['c' => '{{%users}}'], 'o.customerId = c.id')
            ->innerJoin(['e' => '{{%elements}}'], 'e.id = o.id')
            ->where(['o.isCompleted' => true])
            ->andWhere(['e.archived' => false])
            ->andWhere(['e.dateDeleted' => null])
            ->andWhere(['e.draftId' => null])
            ->andWhere(['e.revisionId' => null])
            ->andWhere(['o.orderSiteId' => $siteId])
            ->andWhere(['>=', 'o.dateOrdered', $startDate])
            ->andWhere(['<=', 'o.dateOrdered', $endDate])
            ->groupBy(['c.id', 'c.fullName'])
            ->orderBy(['totalSales' => SORT_DESC])
            ->limit($limit);

        $rows = $query->all();

        return [
            'labels' => array_column($rows, 'customerName'),
            'totalSales' => array_column($rows, 'totalSales'),
            'filterLegend' => "From {$startDate} to {$endDate}",
        ];
    }

    /** @return array<string, mixed> */
    public function getSalesByUserType(ReportFilterConditionSimple $filterCondition): array
    {
        $siteId = $filterCondition->getSiteId();
        $startDate = $filterCondition->getStartDate();
        $endDate = $filterCondition->getEndDate();
        $period = $filterCondition->period ?? 'monthly';

        $baseSelections = [
            'activeUserSales' => new Expression('SUM(CASE WHEN [[commerce_orders.customerId]] IS NOT NULL AND [[users.active]] = 1 THEN [[commerce_orders.total]] ELSE 0 END)'),
            'inactiveUserSales' => new Expression('SUM(CASE WHEN [[commerce_orders.customerId]] IS NULL OR [[users.active]] = 0 THEN [[commerce_orders.total]] ELSE 0 END)'),
            'activeUserOrders' => new Expression('SUM(CASE WHEN [[commerce_orders.customerId]] IS NOT NULL AND [[users.active]] = 1 THEN 1 ELSE 0 END)'),
            'inactiveUserOrders' => new Expression('SUM(CASE WHEN [[commerce_orders.customerId]] IS NULL OR [[users.active]] = 0 THEN 1 ELSE 0 END)'),
        ];

        $periodConfig = match ($period) {
            'daily' => [
                'select' => array_merge(['date' => new Expression('DATE([[commerce_orders.dateOrdered]])')], $baseSelections),
                'groupBy' => ['date'],
            ],
            'weekly' => [
                'select' => array_merge([
                    'year' => new Expression('YEAR([[commerce_orders.dateOrdered]])'),
                    'week' => new Expression('WEEK([[commerce_orders.dateOrdered]], 1)'),
                ], $baseSelections),
                'groupBy' => ['year', 'week'],
            ],
            'yearly' => [
                'select' => array_merge([
                    'year' => new Expression('YEAR([[commerce_orders.dateOrdered]])'),
                ], $baseSelections),
                'groupBy' => ['year'],
            ],
            default => [
                'select' => array_merge([
                    'year' => new Expression('YEAR([[commerce_orders.dateOrdered]])'),
                    'month' => new Expression('MONTH([[commerce_orders.dateOrdered]])'),
                ], $baseSelections),
                'groupBy' => ['year', 'month'],
            ]
        };

        $salesData = (new Query())
            ->select($periodConfig['select'])
            ->from(['commerce_orders' => '{{%commerce_orders}}'])
            ->leftJoin(['users' => '{{%users}}'], 'commerce_orders.customerId = users.id')
            ->innerJoin(['elements' => '{{%elements}}'], 'elements.id = commerce_orders.id')
            ->where(['and', ['>=', 'commerce_orders.dateOrdered', $startDate], ['<=', 'commerce_orders.dateOrdered', $endDate]])
            ->andWhere([
                'commerce_orders.orderSiteId' => $siteId,
                'commerce_orders.isCompleted' => true,
                'elements.archived' => false,
                'elements.dateDeleted' => null,
                'elements.draftId' => null,
                'elements.revisionId' => null,
            ])
            ->groupBy($periodConfig['groupBy'])
            ->orderBy($this->getOrderByForPeriod($period))
            ->all();

        $processedData = [
            'labels' => [],
            'activeUserSales' => [],
            'inactiveUserSales' => [],
            'activeUserOrders' => [],
            'inactiveUserOrders' => [],
            'activeUserSalesPercentages' => [],
            'inactiveUserSalesPercentages' => [],
            'activeUserOrdersPercentages' => [],
            'inactiveUserOrdersPercentages' => [],
            'filterLegend' => "From {$startDate} to {$endDate}",
        ];

        foreach ($salesData as $row) {
            $processedData['labels'][] = $this->formatPeriodLabel($row, $period);

            $activeSales = (float)($row['activeUserSales'] ?? 0);
            $inactiveSales = (float)($row['inactiveUserSales'] ?? 0);
            $activeOrders = (int)($row['activeUserOrders'] ?? 0);
            $inactiveOrders = (int)($row['inactiveUserOrders'] ?? 0);

            $processedData['activeUserSales'][] = number_format($activeSales, 2, '.', '');
            $processedData['inactiveUserSales'][] = number_format($inactiveSales, 2, '.', '');
            $processedData['activeUserOrders'][] = $activeOrders;
            $processedData['inactiveUserOrders'][] = $inactiveOrders;


            $totalSales = $activeSales + $inactiveSales;
            $totalOrders = $activeOrders + $inactiveOrders;

            // Sales percentages
            if ($totalSales > 0) {
                $processedData['activeUserSalesPercentages'][] = round(($activeSales / $totalSales) * 100, 1);
                $processedData['inactiveUserSalesPercentages'][] = round(($inactiveSales / $totalSales) * 100, 1);
            } else {
                $processedData['activeUserSalesPercentages'][] = 0;
                $processedData['inactiveUserSalesPercentages'][] = 0;
            }

            // Orders percentages
            if ($totalOrders > 0) {
                $processedData['activeUserOrdersPercentages'][] = round(($activeOrders / $totalOrders) * 100, 1);
                $processedData['inactiveUserOrdersPercentages'][] = round(($inactiveOrders / $totalOrders) * 100, 1);
            } else {
                $processedData['activeUserOrdersPercentages'][] = 0;
                $processedData['inactiveUserOrdersPercentages'][] = 0;
            }
        }

        return $processedData;
    }

    /** @return array<string, mixed> */
    public function getSalesByPaymentMethod(ReportFilterConditionSimple $filterCondition): array
    {
        $siteId = $filterCondition->getSiteId();
        $startDate = $filterCondition->getStartDate();
        $endDate = $filterCondition->getEndDate();
        $limit = $filterCondition->limit;

        $query = (new Query())
            ->select([
                'gatewayName' => 'g.name',
                'totalSales' => new Expression('SUM(o.total)'),
            ])
            ->from(['o' => '{{%commerce_orders}}'])
            ->innerJoin(['g' => '{{%commerce_gateways}}'], 'o.gatewayId = g.id')
            ->innerJoin(['e' => '{{%elements}}'], 'e.id = o.id')
            ->where(['o.isCompleted' => true])
            ->andWhere(['e.archived' => false])
            ->andWhere(['e.dateDeleted' => null])
            ->andWhere(['e.draftId' => null])
            ->andWhere(['e.revisionId' => null])
            ->andWhere(['o.orderSiteId' => $siteId])
            ->andWhere(['>=', 'o.dateOrdered', $startDate])
            ->andWhere(['<=', 'o.dateOrdered', $endDate])
            ->groupBy(['g.id', 'g.name'])
            ->orderBy(['totalSales' => SORT_DESC])
            ->limit($limit);

        $results = $query->all();

        $labels = [];
        $sales = [];
        $percentages = [];
        $total = 0;
        foreach ($results as $row) {
            $total += (float)$row['totalSales'];
        }
        foreach ($results as $row) {
            $labels[] = $row['gatewayName'] ?? 'N/A';
            $sales[] = (float)$row['totalSales'];
            $percent = $total > 0 ? round(((float)$row['totalSales'] / $total) * 100, 2) : 0;
            $percentages[] = $percent;
        }
        return [
            'labels' => $labels,
            'sales' => $sales,
            'percentages' => $percentages,
            'total' => $total,
            'filterLegend' => "From {$startDate} to {$endDate}",
        ];
    }

    /** @return array<string, mixed> */
    public function getSalesByCategory(ReportFilterConditionSimple $filterCondition): array
    {
        $settings = Plugin::getInstance()->getSettings();
        $categoryFieldHandle = $settings->salesByProductCategoryField;
        if (!$categoryFieldHandle) {
            return [
                'labels' => [],
                'sales' => [],
            ];
        }
        $field = Craft::$app->fields->getFieldByHandle($categoryFieldHandle);
        if (!$field) {
            return [
                'labels' => [],
                'sales' => [],
            ];
        }
        $siteId = $filterCondition->getSiteId();
        $startDate = $filterCondition->getStartDate();
        $endDate = $filterCondition->getEndDate();
        $limit = $filterCondition->limit;

        $results = (new Query())
                ->select([
                    'c.id AS categoryId',
                    'es.title AS categoryTitle',
                    'COALESCE(SUM(li.total), 0) AS totalSales',
                ])
                ->from(['categories c'])
                ->innerJoin('elements el_cat', 'c.id = el_cat.id')
                ->innerJoin('elements_sites es', 'c.id = es.elementId and es.siteId = :siteId', [':siteId' => $siteId])
                ->innerJoin('relations r', 'c.id = r.targetId and (r.sourceSiteId = :siteId OR r.sourceSiteId IS NULL) ', [':siteId' => $siteId])
                ->innerJoin('commerce_products p', 'r.sourceId = p.id')
                ->innerJoin('elements el_prod', 'p.id = el_prod.id')
                ->innerJoin('commerce_variants v', 'p.id = v.primaryOwnerId')
                ->leftJoin('commerce_lineitems li', 'v.id = li.purchasableId')
                ->leftJoin('commerce_orders o', 'li.orderId = o.id')
                ->innerJoin('elements el_ord', 'el_ord.id = o.id')
                ->where([
                    'r.fieldId' => $field->id,
                    'el_cat.enabled' => 1,
                    'el_prod.enabled' => 1,
                    'es.enabled' => 1,
                ])
                ->andWhere(['>=', 'o.dateOrdered', $startDate])
                ->andWhere(['<=', 'o.dateOrdered', $endDate])
                ->andWhere(['o.orderSiteId' => $siteId])
                ->andWhere(['o.isCompleted' => true])
                ->andWhere(['el_ord.archived' => false])
                ->andWhere(['el_ord.dateDeleted' => null])
                ->andWhere(['el_ord.draftId' => null])
                ->andWhere(['el_ord.revisionId' => null])
                ->groupBy(['c.id', 'es.title'])
                ->orderBy(['totalSales' => SORT_DESC])
                ->limit($limit)
                ->all();
        $labels = [];
        $sales = [];
        $percentages = [];
        $total = 0;
        foreach ($results as $row) {
            $total += (float)$row['totalSales'];
        }
        foreach ($results as $row) {
            $labels[] = $row['categoryTitle'];
            $sales[] = round($row['totalSales'], 2);
            $percent = $total > 0 ? round(((float)$row['totalSales'] / $total) * 100, 2) : 0;
            $percentages[] = $percent;
        }
        return [
            'labels' => $labels,
            'sales' => $sales,
            'percentages' => $percentages,
            'filterLegend' => "From {$startDate} to {$endDate}",
        ];
    }

    /** @return array<string, mixed> */
    public function getDiscountsByProductAndCategory(ReportFilterConditionSimple $filterCondition): array
    {
        $settings = Plugin::getInstance()->getSettings();
        $categoryFieldHandle = $settings->salesByProductCategoryField;
        if (!$categoryFieldHandle) {
            return [
                'labels' => [],
                'discounts' => [],
                'percentages' => [],
            ];
        }
        $field = Craft::$app->fields->getFieldByHandle($categoryFieldHandle);
        if (!$field) {
            return [
                'labels' => [],
                'discounts' => [],
                'percentages' => [],
            ];
        }

        $siteId = $filterCondition->getSiteId();
        $startDate = $filterCondition->getStartDate();
        $endDate = $filterCondition->getEndDate();
        $limit = $filterCondition->limit;

        // Sum discounts from line-item level adjustments only (types: discount, sale). Amounts are negative => invert to positive.
        $rows = (new Query())
            ->select([
                'c.id AS categoryId',
                'es.title AS categoryTitle',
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
            ->innerJoin(['aj' => '{{%commerce_orderadjustments}}'], 'aj.lineItemId = li.id')
            ->where([
                'r.fieldId' => $field->id,
                'el_cat.enabled' => 1,
                'el_prod.enabled' => 1,
                'es.enabled' => 1,
                'o.isCompleted' => true,
            ])
            ->andWhere(['in', 'aj.type', ['discount', 'sale']])
            ->andWhere(['>=', 'o.dateOrdered', $startDate])
            ->andWhere(['<=', 'o.dateOrdered', $endDate])
            ->andWhere(['o.orderSiteId' => $siteId])
            ->andWhere(['el_ord.archived' => false])
            ->andWhere(['el_ord.dateDeleted' => null])
            ->andWhere(['el_ord.draftId' => null])
            ->andWhere(['el_ord.revisionId' => null])
            ->groupBy(['c.id', 'es.title'])
            ->orderBy(['totalDiscount' => SORT_DESC])
            ->limit($limit)
            ->all();

        $labels = [];
        $discounts = [];
        $percentages = [];
        $total = 0.0;
        foreach ($rows as $row) {
            $total += (float)($row['totalDiscount'] ?? 0);
        }
        foreach ($rows as $row) {
            $labels[] = $row['categoryTitle'];
            $discountValue = round((float)($row['totalDiscount'] ?? 0), 2);
            $discounts[] = $discountValue;
            $percentages[] = $total > 0 ? round(($discountValue / $total) * 100, 2) : 0;
        }

        return [
            'labels' => $labels,
            'discounts' => $discounts,
            'percentages' => $percentages,
            'filterLegend' => "From {$startDate} to {$endDate}",
        ];
    }

    /** @return array<string, mixed> */
    public function getSalesByVolume(ReportFilterConditionSimple $filterCondition): array
    {
        return $this->getSalesByPeriod($filterCondition, 'volume');
    }
    
    /** @return array<string, mixed> */
    public function getSalesByValue(ReportFilterConditionSimple $filterCondition): array
    {
        return $this->getSalesByPeriod($filterCondition, 'value');
    }

    private function getSalesByPeriod(ReportFilterConditionSimple $filterCondition, string $type): array
    {
        $siteId = $filterCondition->getSiteId();
        $startDate = $filterCondition->getStartDate();
        $endDate = $filterCondition->getEndDate();

        $query = (new Query())
            ->from(['commerce_orders' => '{{%commerce_orders}}'])
            ->innerJoin(['elements' => '{{%elements}}'], 'elements.id = commerce_orders.id')
            ->where(['and', ['>=', 'commerce_orders.dateOrdered', $startDate], ['<=', 'commerce_orders.dateOrdered', $endDate]])
            ->andWhere(['commerce_orders.orderSiteId' => $siteId])
            ->andWhere(['commerce_orders.isCompleted' => true])
            ->andWhere(['elements.archived' => false])
            ->andWhere(['elements.dateDeleted' => null])
            ->andWhere(['elements.draftId' => null])
            ->andWhere(['elements.revisionId' => null]);

        $this->applyOrderPeriodToQuery($query, $filterCondition->period, $type);

        $salesData = $query->all();

        $labels = [];
        $total = [];
        foreach ($salesData as $row) {
            $labels[] = match ($filterCondition->period) {
                'daily' => date('d/m/Y', strtotime($row['date'])),
                'weekly' => 'Week ' . $row['week'] . ' ' . $row['year'],
                'monthly' => date('F Y', strtotime("{$row['year']}-{$row['month']}-01")),
                'yearly' => $row['year'],
                default => '',
            };
            $total[] = (int)($type === 'volume' ? $row['totalOrders'] : $row['totalSales']);
        }

        return [
            'labels' => $labels,
            'totalSales' => $total,
            'filterLegend' => "From {$startDate} to {$endDate}",
        ];
    }

    private function applyOrderPeriodToQuery(Query $query, string $period, string $type = 'value'): void
    {
        $aggregation = $type === 'volume'
            ? ['totalOrders' => new Expression('COUNT([[commerce_orders.id]])')]
            : ['totalSales' => new Expression('SUM([[commerce_orders.total]])')];

        $periodConfig = match ($period) {
            'daily' => [
                'select' => ['date' => new Expression('DATE([[commerce_orders.dateOrdered]])')],
                'groupBy' => ['date'],
            ],
            'weekly' => [
                'select' => [
                    'year' => new Expression('YEAR([[commerce_orders.dateOrdered]])'),
                    'week' => new Expression('WEEK([[commerce_orders.dateOrdered]], 1)'),
                ],
                'groupBy' => ['year', 'week'],
            ],
            'yearly' => [
                'select' => ['year' => new Expression('YEAR([[commerce_orders.dateOrdered]])')],
                'groupBy' => ['year'],
            ],
            default => [
                'select' => [
                    'year' => new Expression('YEAR([[commerce_orders.dateOrdered]])'),
                    'month' => new Expression('MONTH([[commerce_orders.dateOrdered]])'),
                ],
                'groupBy' => ['year', 'month'],
            ]
        };

        $query->select(array_merge($periodConfig['select'], $aggregation))
            ->groupBy($periodConfig['groupBy'])
            ->orderBy($this->getOrderByForPeriod($period));
    }

    private function getOrderByForPeriod(string $period): array
    {
        return match ($period) {
            'daily' => ['date' => SORT_ASC],
            'weekly' => ['year' => SORT_ASC, 'week' => SORT_ASC],
            'yearly' => ['year' => SORT_ASC],
            default => ['year' => SORT_ASC, 'month' => SORT_ASC], // monthly
        };
    }

    private function formatPeriodLabel(array $row, string $period): string
    {
        return match ($period) {
            'daily' => isset($row['date']) ? date('Y-m-d', strtotime($row['date'])) : '',
            'weekly' => isset($row['week'], $row['year']) ? 'Week ' . $row['week'] . ' ' . $row['year'] : '',
            'yearly' => $row['year'] ?? '',
            default => (isset($row['year'], $row['month']) ? date('M Y', strtotime("{$row['year']}-{$row['month']}-01")) : ''),
        };
    }

    public function getCurrencySymbol(int $siteId): string
    {
        $cache = Craft::$app->getCache();
        $cacheKey = "currency_symbol_{$siteId}";
        $cached = $cache->get($cacheKey);
        
        if ($cached !== false) {
            return $cached;
        }

        try {
            $site = Craft::$app->sites->getSiteById($siteId);
            if (!$site) {
                throw new \Exception("Site not found ($siteId)");
            }

            $commerce = Commerce::getInstance();
            $store = $commerce->getStores()->getStoreByHandle($site->handle)
                ?? $commerce->getStores()->getPrimaryStore();
            if (!$store) {
                throw new \Exception("Store not found");
            }

            $currencyCode = $store->getCurrency()->getCode();
            $symbols = [
            'USD' => '$',
            'EUR' => '€',
            'NOK' => 'kr',
            'SEK' => 'kr',
            'DKK' => 'kr',
            'GBP' => '£',
            'JPY' => '¥',
            'CNY' => '¥',
            'CAD' => 'C$',
            'AUD' => 'A$',
            'CHF' => 'CHF',
            'INR' => '₹',
            'BRL' => 'R$',
        ];

            $symbol = $symbols[$currencyCode] ?? $currencyCode . ' ';
            $cache->set($cacheKey, $symbol, 3600);// 1 hour

            return $symbol;
        } catch (\Exception $e) {
            Plugin::getInstance()->helpers->logError('Error getting primary currency: ' . $e->getMessage(), __METHOD__);
            $fallback = 'USD';
            $cache->set($cacheKey, $fallback, 600);// Cache fallback for 10 minutes
            return $fallback;
        }
    }
}
