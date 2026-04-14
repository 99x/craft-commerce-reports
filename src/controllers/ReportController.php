<?php

namespace NinetyNineX\CraftCommerceReports\controllers;

use Craft;
use craft\web\Controller;
use NinetyNineX\CraftCommerceReports\Plugin;
use NinetyNineX\CraftCommerceReports\services\AggregationService;
use NinetyNineX\CraftCommerceReports\services\ProcessingDataService;
use NinetyNineX\CraftCommerceReports\services\ReportAggregateService;
use yii\web\Response;

class ReportController extends Controller
{
    public $defaultAction = 'report';
    protected array|int|bool $allowAnonymous = self::ALLOW_ANONYMOUS_NEVER;

    public function actionReport(string $reportType = 'sales-by-volume'): Response
    {
        /** @var ProcessingDataService $processingDataService */
        $processingDataService = Plugin::getInstance()->processingDataService;
        $processingDataService->checkAndProcessRecentData();

        $request = Craft::$app->getRequest();

        /** @var ReportAggregateService $reportAggregateService */
        $reportAggregateService = Plugin::getInstance()->reportAggregateService;

        $reportOptions = $reportAggregateService->getReportOptions();
        $selectedReport = $reportOptions[$reportType] ?? throw new \Exception('Invalid report type: ' . $reportType);

        $filterCondition = $reportAggregateService->getFilterCondition($reportType, $request->getBodyParam('filters'));

        $params = $request->getQueryParams();
        $requestedSite = Craft::$app->getSites()->getCurrentSite();
        if (isset($params['site'])) {
            $site = Craft::$app->sites->getSiteByHandle($params['site']);
            if ($site !== null) {
                $filterCondition->setSiteId($site->id);
                $requestedSite = $site;
            }
        }

        $reportData = $reportAggregateService->getReportData($reportType, $filterCondition);

        return $this->renderTemplate('commerce-reports/_reports/' . $reportType, [
            'siteMenuItems' => Craft::$app->sites->getAllSites(),
            'requestedSite' => $requestedSite,
            'reportOptions' => $reportOptions,
            'selectedReport' => $selectedReport,
            'filterCondition' => $filterCondition,
            'reportData' => $reportData,
            'processingStatus' => $processingDataService->getProcessingStatus(),
        ]);
    }

    public function actionProcessingStatus(): Response
    {
        $this->requireAcceptsJson();

        /** @var ProcessingDataService $processingDataService */
        $processingDataService = Plugin::getInstance()->processingDataService;
        $status = $processingDataService->getProcessingStatus();

        $progressInfo = $this->buildProgressInfo($status);

        return $this->asJson([
            'status' => $status,
            'progress' => $progressInfo,
            'isComplete' => $processingDataService->isProcessingComplete(),
        ]);
    }

    public function actionForceSyncRecentData(): Response
    {
        try {
            /** @var ProcessingDataService $processingDataService */
            $processingDataService = Plugin::getInstance()->processingDataService;
            $processingDataService->forceSyncRecentData();

            return $this->asJson([
                'success' => true,
                'message' => 'Recent data sync initiated',
            ]);
        } catch (\Exception $e) {
            Plugin::getInstance()->helpers->logError('Error forcing recent data sync: ' . $e->getMessage(), __METHOD__);

            return $this->asJson([
                'success' => false,
                'message' => 'Error initiating sync: ' . $e->getMessage(),
            ]);
        }
    }

    public function actionCleanupData(): Response
    {
        $this->requirePostRequest();
        $this->requireAcceptsJson();

        $request = Craft::$app->getRequest();
        $daysToDelete = $request->getBodyParam('daysToDelete');

        if (!$daysToDelete || !is_numeric($daysToDelete) || $daysToDelete <= 0) {
            return $this->asJson([
                'success' => false,
                'message' => 'Invalid number of days specified.',
            ]);
        }

        try {
            /** @var AggregationService $aggregationService */
            $aggregationService = Plugin::getInstance()->aggregationService;
            $aggregationService->cleanData((int)$daysToDelete);

            $message = $this->getCleanupMessage((int)$daysToDelete);

            return $this->asJson([
                'success' => true,
                'message' => $message,
            ]);
        } catch (\Exception $e) {
            Plugin::getInstance()->helpers->logError('Error during cleanup: ' . $e->getMessage(), __METHOD__);
            
            return $this->asJson([
                'success' => false,
                'message' => 'Error occurred during cleanup: ' . $e->getMessage(),
            ]);
        }
    }

    private function getCleanupMessage(int $daysToDelete): string
    {
        if ($daysToDelete >= 999999) {
            return 'All aggregated data has been successfully cleared.';
        } elseif ($daysToDelete >= 180) {
            return 'Aggregated data from the last 6 months has been successfully cleared.';
        } elseif ($daysToDelete >= 90) {
            return 'Aggregated data from the last 3 months has been successfully cleared.';
        } elseif ($daysToDelete >= 30) {
            return 'Aggregated data from the last month has been successfully cleared.';
        } elseif ($daysToDelete >= 7) {
            return 'Aggregated data from the last week has been successfully cleared.';
        } else {
            return "Aggregated data from the last {$daysToDelete} day(s) has been successfully cleared.";
        }
    }

    private function buildProgressInfo(?array $status): array
    {
        if (!$status) {
            return [
                'total' => 0,
                'completed' => 0,
                'progress' => 1,
                'type' => null,
                'unit' => 'items',
            ];
        }

        $total = $status['total'] ?? 0;
        $completed = $status['completed'] ?? 0;
        $progress = $total > 0 ? $completed / $total : 1;

        $unit = $status['type'] == 'initial' || $status['type'] == 'category-reprocess' ? 'months' : 'days';

        if (($status['status'] ?? '') === 'completed') {
            $completed = $total;
            $progress = 1;
        }

        return [
            'total' => $total,
            'completed' => $completed,
            'remaining' => max($total - $completed, 0),
            'progress' => $progress,
            'type' => $status['type'] ?? null,
            'unit' => $unit,
            'error' => $status['error'] ?? null,
        ];
    }
}
