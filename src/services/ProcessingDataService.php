<?php

namespace NinetyNineX\CraftCommerceReports\services;

use Craft;
use craft\base\Component;
use craft\db\Query;
use DateTime;
use NinetyNineX\CraftCommerceReports\jobs\BuildMonthlyAggregatesJob;
use NinetyNineX\CraftCommerceReports\Plugin;

class ProcessingDataService extends Component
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

    private const CACHE_KEY_PROCESSING = 'commerce-reports-processing-status';
    private const CACHE_KEY_LOCK = 'commerce-reports-processing-lock';
    private const CACHE_DURATION = 86400 * 30; // 30 days
    private const LOCK_TTL = 60;          // 60 seconds — auto-expires if process dies

    //Status types for different import scenarios
    private const STATUS_TYPE_INITIAL = 'initial';
    private const STATUS_TYPE_RECENT = 'recent';

    public function queueInitialDataProcessing(): void
    {
        $earliestOrderDate = $this->getEarliestOrderDate();
        if (!$earliestOrderDate) {
            Plugin::getInstance()->helpers->logInfo('No orders found, skipping initial data processing', __METHOD__);
            return;
        }

        $monthsToProcess = $this->calculateMonthsToProcess($earliestOrderDate);
        if (empty($monthsToProcess)) {
            Plugin::getInstance()->helpers->logInfo('No months to process', __METHOD__);
            return;
        }

        $this->startProcessing(self::STATUS_TYPE_INITIAL, count($monthsToProcess), $monthsToProcess);
        $this->queueMonthlyJobs($monthsToProcess);

        Plugin::getInstance()->helpers->logInfo("Queued " . count($monthsToProcess) . " jobs for initial data processing", __METHOD__);
    }

    public function checkAndProcessRecentData(): void
    {
        // Atomic lock: cache->add() only succeeds if the key does not yet exist,
        // preventing a race condition where two concurrent requests both pass
        // isProcessing() before either sets the processing status.
        $cache = Craft::$app->getCache();
        if (!$cache->add(self::CACHE_KEY_LOCK, 1, self::LOCK_TTL)) {
            return;
        }

        try {
            if ($this->isProcessing()) {
                return;
            }

            $lastProcessedDate = $this->getLastProcessedDate();
            $mostRecentOrderDate = $this->getMostRecentOrderDate();

            if (!$mostRecentOrderDate || ($lastProcessedDate && $mostRecentOrderDate <= $lastProcessedDate)) {
                return;
            }

            $missingDays = $this->calculateMissingDays($lastProcessedDate, $mostRecentOrderDate);
            if (empty($missingDays)) {
                return;
            }

            $this->startProcessing(self::STATUS_TYPE_RECENT, count($missingDays), $missingDays);
            $this->queueDailyJobs($missingDays);

            Plugin::getInstance()->helpers->logInfo("Queued " . count($missingDays) . " jobs for recent data processing", __METHOD__);
        } finally {
            $cache->delete(self::CACHE_KEY_LOCK);
        }
    }

    private function startProcessing(string $type, int $total, array $periods): void
    {
        $status = [
            'type' => $type,
            'total' => $total,
            'completed' => 0,
            'startedAt' => time(),
            'status' => 'processing',
            'periods' => $periods,
            'error' => null,
        ];

        Craft::$app->getCache()->set(self::CACHE_KEY_PROCESSING, $status, self::CACHE_DURATION);
    }

    public function updateProgress(int $completed, ?string $error = null): void
    {
        $status = $this->getProcessingStatus();
        if (!$status) {
            return;
        }

        $status['completed'] = $completed;

        if ($error) {
            $status['error'] = $error;
            $status['status'] = 'error';
        } elseif ($completed >= $status['total']) {
            $status['status'] = 'completed';
            $status['completedAt'] = time();
        }

        Craft::$app->getCache()->set(self::CACHE_KEY_PROCESSING, $status, self::CACHE_DURATION);
    }

    public function markProcessingComplete(): void
    {
        $status = $this->getProcessingStatus();
        if (!$status) {
            return;
        }

        $status['status'] = 'completed';
        $status['completedAt'] = time();
        $status['completed'] = $status['total'];
        Craft::$app->getCache()->set(self::CACHE_KEY_PROCESSING, $status, self::CACHE_DURATION);
    }

    /** @return array<string, mixed>|null */
    public function getProcessingStatus(): ?array
    {
        $status = Craft::$app->getCache()->get(self::CACHE_KEY_PROCESSING);
        return $status !== false ? $status : null;
    }

    public function isProcessing(): bool
    {
        $status = $this->getProcessingStatus();
        return $status !== null && $status['status'] === 'processing';
    }

    public function isProcessingComplete(): bool
    {
        $status = $this->getProcessingStatus();
        return $status !== null && $status['status'] === 'completed';
    }

    private function queueMonthlyJobs(array $months): void
    {
        $currentMonth = 0;
        foreach ($months as $monthData) {
            $currentMonth++;
            $job = new BuildMonthlyAggregatesJob([
                'startDate' => $monthData['startDate'],
                'endDate' => $monthData['endDate'],
                'monthLabel' => $monthData['label'],
                'currentMonth' => $currentMonth,
                'totalMonths' => count($months),
                'processingType' => self::STATUS_TYPE_INITIAL,
            ]);
            Craft::$app->getQueue()->push($job);
        }
    }

    private function queueDailyJobs(array $days): void
    {
        $currentDay = 0;
        foreach ($days as $dayData) {
            $currentDay++;
            $job = new BuildMonthlyAggregatesJob([
                'startDate' => $dayData['date'],
                'endDate' => $dayData['date'],
                'monthLabel' => $dayData['label'],
                'currentMonth' => $currentDay,
                'totalMonths' => count($days),
                'processingType' => self::STATUS_TYPE_RECENT,
            ]);
            Craft::$app->getQueue()->push($job);
        }
    }

    private function calculateMissingDays(?string $lastProcessedDate, string $mostRecentOrderDate): array
    {
        $days = [];
        $startDate = $lastProcessedDate ?
            date('Y-m-d', strtotime($lastProcessedDate . ' +1 day')) :
            $this->getEarliestOrderDate();

        if (!$startDate) {
            return [];
        }

        $endDate = min($mostRecentOrderDate, date('Y-m-d', strtotime('-1 day')));
        $currentDate = new DateTime($startDate);
        $finalDate = new DateTime($endDate);

        while ($currentDate <= $finalDate) {
            $dateStr = $currentDate->format('Y-m-d');
            $days[] = [
                'date' => $dateStr,
                'label' => $currentDate->format('d/m/Y'),
            ];
            $currentDate->modify('+1 day');
        }

        return $days;
    }

    private function getMostRecentOrderDate(): ?string
    {
        $mostRecentOrder = (new Query())
            ->select(['dateOrdered'])
            ->from(['{{%commerce_orders}}'])
            ->innerJoin(['{{%elements}}'], '{{%elements}}.id = {{%commerce_orders}}.id')
            ->where([
                'isCompleted' => true,
                '{{%elements}}.archived' => false,
                '{{%elements}}.dateDeleted' => null,
                '{{%elements}}.draftId' => null,
                '{{%elements}}.revisionId' => null,
            ])
            ->orderBy(['dateOrdered' => SORT_DESC])
            ->limit(1)
            ->scalar();

        return $mostRecentOrder ? date('Y-m-d', strtotime($mostRecentOrder)) : null;
    }

    private function getLastProcessedDate(): ?string
    {
        $lastProcessed = (new Query())
            ->select(['date'])
            ->from(['{{%commerce_reports_daily_stats}}'])
            ->orderBy(['date' => SORT_DESC])
            ->limit(1)
            ->scalar();

        return $lastProcessed ?: null;
    }

    private function getEarliestOrderDate(): ?string
    {
        $earliestOrder = (new Query())
            ->select(['dateOrdered'])
            ->from(['{{%commerce_orders}}'])
            ->innerJoin(['{{%elements}}'], '{{%elements}}.id = {{%commerce_orders}}.id')
            ->where([
                'isCompleted' => true,
                '{{%elements}}.archived' => false,
                '{{%elements}}.dateDeleted' => null,
                '{{%elements}}.draftId' => null,
                '{{%elements}}.revisionId' => null,
            ])
            ->orderBy(['dateOrdered' => SORT_ASC])
            ->limit(1)
            ->scalar();

        return $earliestOrder ? date('Y-m-d', strtotime($earliestOrder)) : null;
    }

    private function calculateMonthsToProcess(string $earliestOrderDate): array
    {
        $months = [];
        $currentDate = new DateTime();
        $startDate = new DateTime($earliestOrderDate);

        $startDate->modify('first day of this month');

        while ($currentDate >= $startDate) {
            $monthStart = $currentDate->format('Y-m-01');
            $monthEnd = $currentDate->format('Y-m-t');
            $monthLabel = $currentDate->format('F Y');

            if ($monthStart <= date('Y-m-d')) {
                $months[] = [
                    'startDate' => $monthStart,
                    'endDate' => min($monthEnd, date('Y-m-d')),
                    'label' => $monthLabel,
                ];
            }
            $currentDate->modify('first day of previous month');
        }

        return array_reverse($months);
    }

    public function clearProcessingStatus(): void
    {
        Craft::$app->getCache()->delete(self::CACHE_KEY_PROCESSING);
    }

    public function forceSyncRecentData(): void
    {
        Craft::$app->getCache()->delete('commerce-reports-last-sync-check');
        $this->checkAndProcessRecentData();
    }

    public function reprocessCategoryData(): void
    {
        if ($this->isProcessing()) {
            throw new \Exception('Another processing is already running. Please wait for it to complete.');
        }

        $this->clearCategoryStats();
        $earliestOrderDate = $this->getEarliestOrderDate();
        if (!$earliestOrderDate) {
            Plugin::getInstance()->helpers->logInfo('No orders found, skipping category data reprocessing', __METHOD__);
            return;
        }

        $monthsToProcess = $this->calculateMonthsToProcess($earliestOrderDate);
        if (empty($monthsToProcess)) {
            Plugin::getInstance()->helpers->logInfo('No months to process for category data', __METHOD__);
            return;
        }

        $this->startProcessing('category-reprocess', count($monthsToProcess), $monthsToProcess);
        $this->queueCategoryReprocessJobs($monthsToProcess);
        Plugin::getInstance()->helpers->logInfo("Queued " . count($monthsToProcess) . " jobs for category data reprocessing", __METHOD__);
    }

    private function queueCategoryReprocessJobs(array $months): void
    {
        $currentMonth = 0;
        foreach ($months as $monthData) {
            $currentMonth++;
            $job = new BuildMonthlyAggregatesJob([
                'startDate' => $monthData['startDate'],
                'endDate' => $monthData['endDate'],
                'monthLabel' => $monthData['label'],
                'currentMonth' => $currentMonth,
                'totalMonths' => count($months),
                'processingType' => 'category-reprocess',
            ]);
            Craft::$app->getQueue()->push($job);
        }
    }

    private function clearCategoryStats(): void
    {
        Craft::$app->db->createCommand()
            ->delete('{{%commerce_reports_category_stats}}')
            ->execute();
        Plugin::getInstance()->helpers->logInfo('Cleared all category statistics data', __METHOD__);
    }
}
