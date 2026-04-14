<?php

namespace NinetyNineX\CraftCommerceReports\jobs;

use craft\queue\BaseJob;
use NinetyNineX\CraftCommerceReports\Plugin;
use NinetyNineX\CraftCommerceReports\services\AggregationService;
use NinetyNineX\CraftCommerceReports\services\ProcessingDataService;

class BuildMonthlyAggregatesJob extends BaseJob
{
    public string $startDate;
    public string $endDate;
    public string $monthLabel;
    public int $currentMonth;
    public int $totalMonths;
    public string $processingType = 'initial'; // 'initial', 'recent', 'category-reprocess'

    public function execute($queue): void
    {
        $this->setProgress(
            $queue,
            ($this->currentMonth - 1) / $this->totalMonths,
            "Processing {$this->monthLabel} ({$this->currentMonth}/{$this->totalMonths})"
        );

        try {
            /** @var AggregationService $aggregationService */
            $aggregationService = Plugin::getInstance()->aggregationService;

            if ($this->processingType === 'category-reprocess') {
                $aggregationService->buildCategoryStatsForDateRange($this->startDate, $this->endDate);
            } else {
                $aggregationService->buildAggregatesForDateRange($this->startDate, $this->endDate);
            }

            $this->setProgress(
                $queue,
                $this->currentMonth / $this->totalMonths,
                "Completed: {$this->monthLabel} ({$this->currentMonth}/{$this->totalMonths})"
            );

            /** @var ProcessingDataService $processingDataService */
            $processingDataService = Plugin::getInstance()->processingDataService;
            $processingDataService->updateProgress($this->currentMonth);

            if ($this->currentMonth === $this->totalMonths) {
                $processingDataService->markProcessingComplete();
                $logMessage = $this->getCompletionMessage();
                Plugin::getInstance()->helpers->logInfo($logMessage, __METHOD__);
            }
        } catch (\Exception $e) {
            /** @var ProcessingDataService $processingDataService */
            $processingDataService = Plugin::getInstance()->processingDataService;
            $processingDataService->updateProgress($this->currentMonth - 1, $e->getMessage());

            Plugin::getInstance()->helpers->logError("Error processing data for {$this->monthLabel}: " . $e->getMessage(), __METHOD__);
            throw $e;
        }
    }

    protected function defaultDescription(): string
    {
        return match ($this->processingType) {
            'initial' => "Building monthly aggregates for {$this->monthLabel}",
      'recent' => "Syncing recent data for {$this->monthLabel}",
      'category-reprocess' => "Reprocessing category data for {$this->monthLabel}",
      default => "Building report data for {$this->monthLabel}",
        };
    }

    private function getCompletionMessage(): string
    {
        return match ($this->processingType) {
            'initial' => 'Initial data processing completed',
      'recent' => 'Recent data sync completed',
      'category-reprocess' => 'Category data reprocessing completed',
      default => 'Data processing completed',
        };
    }
}
