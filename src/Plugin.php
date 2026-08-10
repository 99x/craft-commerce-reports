<?php

namespace NinetyNineX\CraftCommerceReports;

use Craft;
use craft\base\Model;
use craft\base\Plugin as BasePlugin;
use craft\commerce\Plugin as Commerce;
use craft\events\RegisterCpNavItemsEvent;
use craft\events\RegisterUrlRulesEvent;
use craft\services\Plugins;
use craft\web\twig\variables\Cp;
use craft\web\UrlManager;
use NinetyNineX\CraftCommerceReports\models\Settings;
use NinetyNineX\CraftCommerceReports\services\AggregationService;
use NinetyNineX\CraftCommerceReports\services\HelperFunctionService;
use NinetyNineX\CraftCommerceReports\services\ProcessingDataService;
use NinetyNineX\CraftCommerceReports\services\ReportAggregateService;
use NinetyNineX\CraftCommerceReports\services\ReportService;
use NinetyNineX\CraftCommerceReports\twig\FormatHelpersExtension;
use yii\base\Event;

/**
 * Commerce Reports Plugin
 *
 * @method static Plugin getInstance()
 * @method \NinetyNineX\CraftCommerceReports\models\Settings getSettings()
 * @property \NinetyNineX\CraftCommerceReports\services\ReportService $reportService
 * @property \NinetyNineX\CraftCommerceReports\services\AggregationService $aggregationService
 * @property \NinetyNineX\CraftCommerceReports\services\ReportAggregateService $reportAggregateService
 * @property \NinetyNineX\CraftCommerceReports\services\ProcessingDataService $processingDataService
 * @property \NinetyNineX\CraftCommerceReports\services\HelperFunctionService $helpers
 */
class Plugin extends BasePlugin
{
    public string $schemaVersion = '1.0.0';
    public static $handle = 'commerce-reports';
    public bool $hasCpSettings = true;

    /** @return array<string, mixed> */
    public static function config(): array
    {
        return [
          'components' => [
              'reportService' => ReportService::class,
              'aggregationService' => AggregationService::class,
              'reportAggregateService' => ReportAggregateService::class,
              'processingDataService' => ProcessingDataService::class,
              'helpers' => HelperFunctionService::class,
          ],
      ];
    }

    public function init(): void
    {
        parent::init();

        Craft::$app->onInit(function () {
            Craft::$app->view->registerTwigExtension(new FormatHelpersExtension());
            $this->attachEventHandlers();
            $this->attachSettingsChangeListener();
            $this->attachInstallListener();
        });
    }

    protected function createSettingsModel(): ?Model
    {
        return new Settings();
    }

    protected function settingsHtml(): ?string
    {
        $settings = $this->getSettings();
        $options = [null => 'None'] + $this->getProductCategoryFieldsOptions();
        return Craft::$app->getView()->renderTemplate(
            'commerce-reports/settings',
            [
        'settings' => $settings,
        'productCategoryFields' => $options,
      ]
        );
    }


    private function attachSettingsChangeListener(): void
    {
        Event::on(
            Plugins::class,
            Plugins::EVENT_AFTER_SAVE_PLUGIN_SETTINGS,
            function (\craft\events\PluginEvent $event) {
                if ($event->plugin !== $this) {
                    return;
                }

                $request = Craft::$app->getRequest();
                $oldCategoryField = $request->getBodyParam('settings.salesByProductCategoryFieldOld');
                $newCategoryField = $request->getBodyParam('settings.salesByProductCategoryField');

                if ($oldCategoryField !== $newCategoryField) {
                    try {
                        $this->helpers->logInfo('Category field changed, triggering reprocessing...', __METHOD__);

                        /** @var ProcessingDataService $processingDataService */
                        $processingDataService = $this->processingDataService;
                        $processingDataService->reprocessCategoryData();

                        Craft::$app->getSession()->setNotice(
                            'Category field updated. Historical category data is being reprocessed in the background.'
                        );
                    } catch (\Exception $e) {
                        $this->helpers->logError('Error queuing category reprocessing: ' . $e->getMessage(), __METHOD__);
                    }
                }
            }
        );
    }

    private function attachInstallListener(): void
    {
        Event::on(
            Plugins::class,
            Plugins::EVENT_AFTER_INSTALL_PLUGIN,
            function (\craft\events\PluginEvent $event) {
                if ($event->plugin !== $this) {
                    return;
                }

                try {
                    /** @var ProcessingDataService $processingDataService */
                    $processingDataService = $this->processingDataService;
                    $processingDataService->queueInitialDataProcessing();
                    $this->helpers->logInfo('Initial data processing jobs queued after plugin installation.', __METHOD__);
                } catch (\Throwable $e) {
                    $this->helpers->logError('Error queuing initial data processing after installation: ' . $e->getMessage(), __METHOD__);
                }
            }
        );
    }

    private function getProductCategoryFieldsOptions(): array
    {
        $options = [];
        $productTypes = Commerce::getInstance()->getProductTypes()->getAllProductTypes();
        foreach ($productTypes as $productType) {
            $fieldLayout = $productType->getFieldLayout();
            // @phpstan-ignore booleanNot.alwaysFalse (defensive: PHPDoc promises non-null, but don't trust it blindly)
            if (!$fieldLayout) {
                continue;
            }
            foreach ($fieldLayout->getCustomFields() as $field) {
                if ($field instanceof \craft\fields\Categories) {
                    $options[$field->handle] = $field->name;
                }
            }
        }
        return $options;
    }

    public function getCpNavItem(): ?array
    {
        return null;
    }

    private function attachEventHandlers(): void
    {
        //Routes
        Event::on(
            UrlManager::class,
            UrlManager::EVENT_REGISTER_CP_URL_RULES,
            function (RegisterUrlRulesEvent $event) {
                $event->rules['commerce-reports'] = 'commerce-reports/report/report';
                $event->rules['commerce-reports/processing-status'] = 'commerce-reports/report/processing-status';
                $event->rules['commerce-reports/force-sync'] = 'commerce-reports/report/force-sync-recent-data';
                $event->rules['commerce-reports/cleanup-data'] = 'commerce-reports/report/cleanup-data';
                $event->rules['commerce-reports/<reportType:[\w-]+>'] = 'commerce-reports/report/report';
            }
        );

        //CP navigation items
        Event::on(
            Cp::class,
            Cp::EVENT_REGISTER_CP_NAV_ITEMS,
            function (RegisterCpNavItemsEvent $event) {
                $commerceIndex = null;
                foreach ($event->navItems as $index => $item) {
                    if (isset($item['url']) && str_contains($item['url'], 'commerce')) {
                        $commerceIndex = $index;
                        break;
                    }
                }
                $commerceReportsItem = [
          'label' => 'Commerce Reports',
          'url' => 'commerce-reports',
          'icon' => 'chart-simple',
        ];

                if ($commerceIndex !== null) {
                    array_splice($event->navItems, $commerceIndex + 1, 0, [$commerceReportsItem]);
                } else {
                    $event->navItems[] = $commerceReportsItem;
                }
            }
        );
    }
}
