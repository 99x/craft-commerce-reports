<?php

namespace NinetyNineX\CraftCommerceReports\console\controllers;

use craft\console\Controller;
use craft\helpers\Console;
use NinetyNineX\CraftCommerceReports\Plugin;
use NinetyNineX\CraftCommerceReports\services\AggregationService;
use yii\console\ExitCode;

class AggregateController extends Controller
{
    /**
     * Build aggregated data for the last N days
     * @param int $days Number of days to process (default: 7)
     * @return int Exit code
     */
    public function actionLastDays(int $days = 7): int
    {
        if ($days <= 0) {
            $this->stderr("Error: Number of days must be positive\n", Console::FG_RED);
            return ExitCode::DATAERR;
        }

        $endDate = date('Y-m-d', strtotime('-1 day')); // Yesterday
        $startDate = date('Y-m-d', strtotime("-{$days} days"));

        $this->stdout("Building aggregated data for the last {$days} days ({$startDate} to {$endDate})...\n", Console::FG_GREEN);

        /** @var AggregationService $aggregationService */
        $aggregationService = Plugin::getInstance()->aggregationService;

        try {
            $aggregationService->buildAggregatesForDateRange($startDate, $endDate);
            $this->stdout("Last {$days} days aggregation completed successfully\n", Console::FG_GREEN);
            return ExitCode::OK;
        } catch (\Exception $e) {
            $this->stderr("Error during last days aggregation: {$e->getMessage()}\n", Console::FG_RED);
            return ExitCode::UNSPECIFIED_ERROR;
        }
    }

    /**
     * Clean up aggregated data from the last N days
     * @param int $daysToDelete Number of days of data to delete (default: 1)
     * @return int Exit code
     */
    public function actionCleanup(int $daysToDelete = 1): int
    {
        if ($daysToDelete <= 0) {
            $this->stderr("Error: Days to delete must be positive\n", Console::FG_RED);
            return ExitCode::DATAERR;
        }

        $cutoffDate = date('Y-m-d', strtotime("-{$daysToDelete} days"));

        $this->stdout("WARNING: This action will permanently delete aggregated data!\n", Console::FG_RED);
        $this->stdout("Data from {$cutoffDate} to today ({$daysToDelete} days) will be removed from:\n", Console::FG_YELLOW);
        $this->stdout("\nThis action cannot be undone!\n\n", Console::FG_RED);

        if (!$this->confirm("Are you sure you want to proceed with the cleanup?", false)) {
            $this->stdout("Cleanup cancelled by user.\n", Console::FG_YELLOW);
            return ExitCode::OK;
        }

        $this->stdout("\nCleaning up aggregated data older than {$cutoffDate}...\n", Console::FG_YELLOW);

        /** @var AggregationService $aggregationService */
        $aggregationService = Plugin::getInstance()->aggregationService;

        try {
            $aggregationService->cleanData($daysToDelete);
            $this->stdout("Cleanup completed successfully\n", Console::FG_GREEN);
            return ExitCode::OK;
        } catch (\Exception $e) {
            $this->stderr("Error during cleanup: {$e->getMessage()}\n", Console::FG_RED);
            return ExitCode::UNSPECIFIED_ERROR;
        }
    }
}
