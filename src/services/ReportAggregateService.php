<?php

namespace NinetyNineX\CraftCommerceReports\services;

use Craft;
use craft\base\Component;
use craft\db\Query;
use NinetyNineX\CraftCommerceReports\conditions\ReportFilterConditionSimple;
use NinetyNineX\CraftCommerceReports\conditions\rules\LimitConditionRule;
use yii\db\Expression;

class ReportAggregateService extends Component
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
      'sales-by-coupon' => [
        'name' => 'sales-by-coupon',
        'label' => 'Sales by Coupon',
        'url' => 'commerce-reports/sales-by-coupon',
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

    public function getFilterCondition(string $reportType, ?array $requestFilters = null): ReportFilterConditionSimple
    {
        $filterCondition = new ReportFilterConditionSimple();
        $filterCondition->id = 'report-filters';
        $filterCondition->name = 'filters';
        $filterCondition->reportType = $reportType;

        $currentUser = Craft::$app->getUser()->getIdentity();
        $userId = $currentUser ? $currentUser->id : 'guest';
      
        $cacheKey = 'commerce-report-filters-' . $userId . '-' . $reportType;
        $cacheDuration = 3600 * 24; // 24 hours

        if ($requestFilters) {
            Craft::$app->getCache()->set($cacheKey, $requestFilters, $cacheDuration);
            $filterConfig = $requestFilters;
        } else {
            $filterConfig = Craft::$app->getCache()->get($cacheKey);
        }

        if ($filterConfig) {
            $filterCondition->setConditionRules($filterConfig['conditionRules'] ?? []);
            $filterCondition->period = $filterConfig['period'] ?? $filterCondition->period;
            $filterCondition->reportType = $filterConfig['reportType'] ?? $reportType;
        }

        return $filterCondition;
    }

    /** @return array<string, mixed> */
    public function getReportData(string $reportType, ReportFilterConditionSimple $filterCondition): array
    {
        return match ($reportType) {
            'sales-by-volume' => $this->getSalesByVolume($filterCondition),
      'sales-by-value' => $this->getSalesByValue($filterCondition),
      'sales-by-category' => $this->getSalesByCategory($filterCondition),
      'sales-by-payment' => $this->getSalesByPayment($filterCondition),
      'sales-by-customer' => (function() use ($filterCondition) {
          $filterCondition->limit = 20;
          return $this->getSalesByCustomer($filterCondition);
      })(),
      'sales-by-user-type' => $this->getSalesByUserType($filterCondition),
      'abandoned-carts' => $this->getAbandonedCarts($filterCondition),
      'discounts-by-product-and-category' => (function() use ($filterCondition) {
          if (!$filterCondition->limit) {
              $filterCondition->limit = 10;
          }
          return $this->getDiscountsByProductAndCategory($filterCondition);
      })(),
      'sales-by-coupon' => (
          function() use ($filterCondition) {
              $filterCondition->limit = 20;
              return $this->getSalesByCoupon($filterCondition);
          }
      )(),
      default => throw new \Exception('Invalid report type: ' . $reportType)
        };
    }

    private function getSalesByVolume(ReportFilterConditionSimple $filterCondition): array
    {
        $siteId = $filterCondition->getSiteId();
        $dateRange = $this->getDateRangeFromCondition($filterCondition);
        $period = $filterCondition->period ?? 'monthly';

        $query = (new Query())
      ->from('{{%commerce_reports_daily_stats}}')
      ->where(['siteId' => $siteId])
      ->andWhere(['>=', 'date', $dateRange['start']])
      ->andWhere(['<=', 'date', $dateRange['end']]);

        $this->applyPeriodAggregation($query, $period, 'volume');

        $salesData = $query->all();

        $labels = [];
        $totalSales = [];

        foreach ($salesData as $row) {
            $labels[] = $this->formatPeriodLabel($row, $period);
            $totalSales[] = (int)$row['totalOrders'];
        }

        return [
      'labels' => $labels,
      'totalSales' => $totalSales,
      'filterLegend' => "From {$dateRange['start']} to {$dateRange['end']}",
    ];
    }

    private function getSalesByValue(ReportFilterConditionSimple $filterCondition): array
    {
        $siteId = $filterCondition->getSiteId();
        $dateRange = $this->getDateRangeFromCondition($filterCondition);
        $period = $filterCondition->period ?? 'monthly';

        $query = (new Query())
      ->from('{{%commerce_reports_daily_stats}}')
      ->where(['siteId' => $siteId])
      ->andWhere(['>=', 'date', $dateRange['start']])
      ->andWhere(['<=', 'date', $dateRange['end']]);

        $this->applyPeriodAggregation($query, $period, 'value');

        $salesData = $query->all();

        $labels = [];
        $totalSales = [];

        foreach ($salesData as $row) {
            $labels[] = $this->formatPeriodLabel($row, $period);
            $totalSales[] = (float)$row['totalSales'];
        }

        return [
      'labels' => $labels,
      'totalSales' => $totalSales,
      'filterLegend' => "From {$dateRange['start']} to {$dateRange['end']}",
    ];
    }

    private function getSalesByCategory(ReportFilterConditionSimple $filterCondition): array
    {
        $siteId = $filterCondition->getSiteId();
        $dateRange = $this->getDateRangeFromCondition($filterCondition);
        $limit = $this->getLimitFromCondition($filterCondition);

        $query = (new Query())
      ->select([
        'categoryTitle',
        'totalSales' => new Expression('SUM(totalSales)'),
      ])
      ->from('{{%commerce_reports_category_stats}}')
      ->where(['siteId' => $siteId])
      ->andWhere(['>=', 'date', $dateRange['start']])
      ->andWhere(['<=', 'date', $dateRange['end']])
      ->groupBy(['categoryId', 'categoryTitle'])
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
            $labels[] = $row['categoryTitle'];
            $sales[] = round($row['totalSales'], 2);
            $percent = $total > 0 ? round(((float)$row['totalSales'] / $total) * 100, 2) : 0;
            $percentages[] = $percent;
        }
        return [
      'labels' => $labels,
      'sales' => $sales,
      'percentages' => $percentages,
      'filterLegend' => "From {$dateRange['start']} to {$dateRange['end']}",
    ];
    }

    private function getSalesByPayment(ReportFilterConditionSimple $filterCondition): array
    {
        $siteId = $filterCondition->getSiteId();
        $dateRange = $this->getDateRangeFromCondition($filterCondition);
        $limit = $this->getLimitFromCondition($filterCondition);

        $query = (new Query())
      ->select([
        'gatewayName',
        'totalSales' => new Expression('SUM(totalSales)'),
      ])
      ->from('{{%commerce_reports_payment_stats}}')
      ->where(['siteId' => $siteId])
      ->andWhere(['>=', 'date', $dateRange['start']])
      ->andWhere(['<=', 'date', $dateRange['end']])
      ->groupBy(['gatewayId', 'gatewayName'])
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
            $labels[] = $row['gatewayName'];
            $sales[] = round($row['totalSales'], 2);
            $percent = $total > 0 ? round(((float)$row['totalSales'] / $total) * 100, 2) : 0;
            $percentages[] = $percent;
        }
        return [
      'labels' => $labels,
      'sales' => $sales,
      'percentages' => $percentages,
      'total' => $total,
      'filterLegend' => "From {$dateRange['start']} to {$dateRange['end']}",
    ];
    }

    private function getSalesByCustomer(ReportFilterConditionSimple $filterCondition): array
    {
        $siteId = $filterCondition->getSiteId();
        $dateRange = $this->getDateRangeFromCondition($filterCondition);
        $limit = $this->getLimitFromCondition($filterCondition);
        $customerIds = $filterCondition->getCustomerIds();

        $query = (new Query())
      ->select([
        'customerName',
        'totalSales' => new Expression('SUM(totalSales)'),
        'totalOrders' => new Expression('SUM(totalOrders)'),
      ])
      ->from('{{%commerce_reports_customer_stats}}')
      ->where(['siteId' => $siteId])
      ->andWhere(['>=', 'date', $dateRange['start']])
      ->andWhere(['<=', 'date', $dateRange['end']]);

        if (!empty($customerIds)) {
            $query->andWhere(['in', 'customerId', $customerIds]);
        }

        $query->groupBy(['customerId', 'customerName'])
      ->orderBy(['totalSales' => SORT_DESC])
      ->limit($limit);

        $customerData = $query->all();
        $labels = [];
        $totalSales = [];
        $totalOrders = [];
        foreach ($customerData as $row) {
            $labels[] = $row['customerName'];
            $totalSales[] = (float)$row['totalSales'];
            $totalOrders[] = (int)$row['totalOrders'];
        }
        return [
      'labels' => $labels,
      'totalSales' => $totalSales,
      'totalOrders' => $totalOrders,
      'filterLegend' => "From {$dateRange['start']} to {$dateRange['end']}",
    ];
    }

    private function getSalesByUserType(ReportFilterConditionSimple $filterCondition): array
    {
        $siteId = $filterCondition->getSiteId();
        $dateRange = $this->getDateRangeFromCondition($filterCondition);
        $period = $filterCondition->period ?? 'monthly';

        $periodConfig = match ($period) {
            'daily' => [
        'select' => ['date' => 'date'],
        'groupBy' => ['date'],
      ],
      'weekly' => [
        'select' => [
          'year' => new Expression('YEAR(date)'),
          'week' => new Expression('WEEK(date, 1)'),
        ],
        'groupBy' => ['year', 'week'],
      ],
      'yearly' => [
        'select' => ['year' => new Expression('YEAR(date)')],
        'groupBy' => ['year'],
      ],
      default => [
        'select' => [
          'year' => new Expression('YEAR(date)'),
          'month' => new Expression('MONTH(date)'),
        ],
        'groupBy' => ['year', 'month'],
      ]
        };

        $query = (new Query())
      ->select(array_merge($periodConfig['select'], [
        'activeUserSales' => new Expression('SUM(totalActiveUserSales)'),
        'inactiveUserSales' => new Expression('SUM(totalInactiveUserSales)'),
        'activeUserOrders' => new Expression('SUM(totalActiveUserOrders)'),
        'inactiveUserOrders' => new Expression('SUM(totalInactiveUserOrders)'),
      ]))
      ->from('{{%commerce_reports_daily_stats}}')
      ->where(['siteId' => $siteId])
      ->andWhere(['>=', 'date', $dateRange['start']])
      ->andWhere(['<=', 'date', $dateRange['end']])
      ->groupBy($periodConfig['groupBy'])
      ->orderBy($this->getOrderByForPeriod($period));

        $rows = $query->all();

        $labels = [];
        $activeUserSales = [];
        $inactiveUserSales = [];
        $activeUserOrders = [];
        $inactiveUserOrders = [];
        $activeUserSalesPercentages = [];
        $inactiveUserSalesPercentages = [];
        $activeUserOrdersPercentages = [];
        $inactiveUserOrdersPercentages = [];

        foreach ($rows as $row) {
            $labels[] = $this->formatPeriodLabel($row, $period);
            $activeSales = (float)($row['activeUserSales'] ?? 0);
            $inactiveSales = (float)($row['inactiveUserSales'] ?? 0);
            $activeOrders = (int)($row['activeUserOrders'] ?? 0);
            $inactiveOrders = (int)($row['inactiveUserOrders'] ?? 0);

            $activeUserSales[] = number_format($activeSales, 2, '.', '');
            $inactiveUserSales[] = number_format($inactiveSales, 2, '.', '');
            $activeUserOrders[] = $activeOrders;
            $inactiveUserOrders[] = $inactiveOrders;

            $totalSales = $activeSales + $inactiveSales;
            $totalOrders = $activeOrders + $inactiveOrders;

            // Sales percentages
            if ($totalSales > 0) {
                $activeUserSalesPercentages[] = round(($activeSales / $totalSales) * 100, 1);
                $inactiveUserSalesPercentages[] = round(($inactiveSales / $totalSales) * 100, 1);
            } else {
                $activeUserSalesPercentages[] = 0;
                $inactiveUserSalesPercentages[] = 0;
            }

            // Orders percentages
            if ($totalOrders > 0) {
                $activeUserOrdersPercentages[] = round(($activeOrders / $totalOrders) * 100, 1);
                $inactiveUserOrdersPercentages[] = round(($inactiveOrders / $totalOrders) * 100, 1);
            } else {
                $activeUserOrdersPercentages[] = 0;
                $inactiveUserOrdersPercentages[] = 0;
            }
        }

        return [
      'labels' => $labels,
      'activeUserSales' => $activeUserSales,
      'inactiveUserSales' => $inactiveUserSales,
      'activeUserOrders' => $activeUserOrders,
      'inactiveUserOrders' => $inactiveUserOrders,
      'activeUserSalesPercentages' => $activeUserSalesPercentages,
      'inactiveUserSalesPercentages' => $inactiveUserSalesPercentages,
      'activeUserOrdersPercentages' => $activeUserOrdersPercentages,
      'inactiveUserOrdersPercentages' => $inactiveUserOrdersPercentages,
      'filterLegend' => "From {$dateRange['start']} to {$dateRange['end']}",
    ];
    }

    private function getAbandonedCarts(ReportFilterConditionSimple $filterCondition): array
    {
        $siteId = $filterCondition->getSiteId();
        $dateRange = $this->getDateRangeFromCondition($filterCondition);
        $period = $filterCondition->period ?? 'monthly';

        $query = (new Query())
      ->from('{{%commerce_reports_daily_stats}}')
      ->where(['siteId' => $siteId])
      ->andWhere(['>=', 'date', $dateRange['start']])
      ->andWhere(['<=', 'date', $dateRange['end']]);

        $this->applyPeriodAggregation($query, $period, 'abandoned');

        $abandonedData = $query->all();
        $labels = [];
        $abandonedCounts = [];
        $abandonedValues = [];
        $abandonedRates = [];
        foreach ($abandonedData as $row) {
            $labels[] = $this->formatPeriodLabel($row, $period);
            $abandonedCounts[] = isset($row['totalAbandonedCarts']) ? (int)$row['totalAbandonedCarts'] : 0;
            $abandonedValues[] = isset($row['totalAbandonedCartsValue']) ? number_format((float)$row['totalAbandonedCartsValue'], 2, '.', '') : '0.00';
            $rate = (isset($row['totalCarts']) && $row['totalCarts'] > 0)
        ? round(($row['totalAbandonedCarts'] / $row['totalCarts']) * 100, 2)
        : 0;
            $abandonedRates[] = $rate;
        }

        return [
      'labels' => $labels,
      'abandonedCounts' => $abandonedCounts,
      'abandonedValues' => $abandonedValues,
      'abandonedRates' => $abandonedRates,
      'filterLegend' => "From {$dateRange['start']} to {$dateRange['end']}",
    ];
    }

    private function getLimitFromCondition(ReportFilterConditionSimple $filterCondition): int
    {
        foreach ($filterCondition->getConditionRules() as $rule) {
            if ($rule instanceof LimitConditionRule) {
                return max(1, min(100, (int) $rule->value));
            }
        }
        return $filterCondition->limit;
    }

    private function getDateRangeFromCondition(ReportFilterConditionSimple $filterCondition): array
    {
        $startDate = $filterCondition->getStartDate();
        $endDate = $filterCondition->getEndDate();

        if (!$startDate || !$endDate) {
            $period = $filterCondition->period ?? '30days';
            $startDate = match ($period) {
                '7days' => date('Y-m-d', strtotime('-7 days')),
        '30days' => date('Y-m-d', strtotime('-30 days')),
        '90days' => date('Y-m-d', strtotime('-90 days')),
        '365days' => date('Y-m-d', strtotime('-365 days')),
        default => date('Y-m-d', strtotime('-30 days'))
            };

            $endDate = date('Y-m-d');
        }

        return [
      'start' => $startDate,
      'end' => $endDate,
    ];
    }

    private function applyPeriodAggregation(Query $query, string $period, string $type): void
    {
        if ($type === 'abandoned') {
            $aggregation = [
        'totalAbandonedCarts' => new Expression('SUM(totalAbandonedCarts)'),
        'totalAbandonedCartsValue' => new Expression('SUM(totalAbandonedCartsValue)'),
        'totalCarts' => new Expression('SUM(totalCarts)'),
      ];
        } elseif ($type === 'volume') {
            $aggregation = [
        'totalOrders' => new Expression('SUM(totalOrders)'),
      ];
        } else {
            $aggregation = [
        'totalSales' => new Expression('SUM(totalSales)'),
      ];
        }

        $periodConfig = match ($period) {
            'daily' => [
        'select' => ['date' => 'date'],
        'groupBy' => ['date'],
      ],
      'weekly' => [
        'select' => [
          'year' => new Expression('YEAR(date)'),
          'week' => new Expression('WEEK(date, 1)'),
        ],
        'groupBy' => ['year', 'week'],
      ],
      'yearly' => [
        'select' => ['year' => new Expression('YEAR(date)')],
        'groupBy' => ['year'],
      ],
      default => [ // monthly
        'select' => [
          'year' => new Expression('YEAR(date)'),
          'month' => new Expression('MONTH(date)'),
        ],
        'groupBy' => ['year', 'month'],
      ]
        };

        $query->select(array_merge($periodConfig['select'], $aggregation))
      ->groupBy($periodConfig['groupBy'])
      ->orderBy($this->getOrderByForPeriod($period));
    }

    private function formatPeriodLabel(array $row, string $period): string
    {
        return match ($period) {
            'daily' => date('d/m/Y', strtotime($row['date'])),
      'weekly' => 'Week ' . $row['week'] . ' ' . $row['year'],
      'monthly' => date('F Y', strtotime("{$row['year']}-{$row['month']}-01")),
      'yearly' => $row['year'],
      default => date('d/m/Y', strtotime($row['date'])),
        };
    }

    private function getOrderByForPeriod(string $period): array
    {
        return match ($period) {
            'daily' => ['date' => SORT_ASC],
      'weekly' => ['year' => SORT_ASC, 'week' => SORT_ASC],
      'monthly' => ['year' => SORT_ASC, 'month' => SORT_ASC],
      'yearly' => ['year' => SORT_ASC],
      default => ['year' => SORT_ASC, 'month' => SORT_ASC],
        };
    }

    /** @return array<string, mixed> */
    public function getSalesByCoupon(ReportFilterConditionSimple $filterCondition): array
    {
        $siteId = $filterCondition->getSiteId();
        $dateRange = $this->getDateRangeFromCondition($filterCondition);
        $limit = $this->getLimitFromCondition($filterCondition);

        $query = (new Query())
      ->select([
        'couponCode',
        'totalSales' => new Expression('SUM(totalSales)'),
        'totalDiscount' => new Expression('SUM(totalDiscount)'),
        'totalOrders' => new Expression('SUM(totalOrders)'),
      ])
      ->from('{{%commerce_reports_coupon_stats}}')
      ->where(['siteId' => $siteId])
      ->andWhere(['>=', 'date', $dateRange['start']])
      ->andWhere(['<=', 'date', $dateRange['end']])
      ->groupBy(['couponCode'])
      ->orderBy(['totalSales' => SORT_DESC])
      ->limit($limit);

        $results = $query->all();
    
        return [
      'coupons' => array_map(function($row) {
          return [
          'couponCode' => $row['couponCode'],
          'totalSales' => (float)$row['totalSales'],
          'totalDiscount' => (float)$row['totalDiscount'],
          'totalOrders' => (int)$row['totalOrders'],
        ];
      }, $results),
      'filterLegend' => "From {$dateRange['start']} to {$dateRange['end']}",
    ];
    }

    /** @return array<string, mixed> */
    public function getDiscountsByProductAndCategory(ReportFilterConditionSimple $filterCondition): array
    {
        $siteId = $filterCondition->getSiteId();
        $dateRange = $this->getDateRangeFromCondition($filterCondition);
        $limit = $this->getLimitFromCondition($filterCondition);

        $query = (new Query())
      ->select([
        'categoryTitle',
        'totalDiscount' => new Expression('SUM(totalDiscount)'),
      ])
      ->from('{{%commerce_reports_category_stats}}')
      ->where(['siteId' => $siteId])
      ->andWhere(['>=', 'date', $dateRange['start']])
      ->andWhere(['<=', 'date', $dateRange['end']])
      ->groupBy(['categoryId', 'categoryTitle'])
      ->orderBy(['totalDiscount' => SORT_DESC])
      ->limit($limit);

        $results = $query->all();
        $labels = [];
        $discounts = [];
        $percentages = [];
        $total = 0;
        foreach ($results as $row) {
            $total += (float)$row['totalDiscount'];
        }

        foreach ($results as $row) {
            $labels[] = $row['categoryTitle'];
            $discountValue = round((float)$row['totalDiscount'], 2);
            $discounts[] = $discountValue;
            $percent = $total > 0 ? round(($discountValue / $total) * 100, 2) : 0;
            $percentages[] = $percent;
        }
        return [
      'labels' => $labels,
      'discounts' => $discounts,
      'percentages' => $percentages,
      'filterLegend' => "From {$dateRange['start']} to {$dateRange['end']}",
    ];
    }
}
