<?php

namespace NinetyNineX\CraftCommerceReports\services;

use Craft;
use craft\base\Component;
use NinetyNineX\CraftCommerceReports\Plugin;
use NinetyNineX\CraftCommerceReports\queue\jobs\StoreLogJob;

class HelperFunctionService extends Component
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

    public function log(string $message, string $level = 'info', ?string $category = null): void
    {
        try {
            $settings = Plugin::getInstance()->getSettings();
            if (!$settings->logsEnabled) {
                if ($level === 'error') {
                    Craft::error("CommerceReports: {$message}", $category ?? __METHOD__);
                }
                return;
            }
        } catch (\Exception $e) {
            Craft::warning('CommerceReports: Could not check logging settings: ' . $e->getMessage(), __METHOD__);
        }

        try {
            $job = new StoreLogJob();
            $job->message = $message;
            $job->level = $level;
            $job->category = $category;
            $job->date = date('Y-m-d');

            Craft::$app->getQueue()->push($job);

            if ($level === 'error') {
                Craft::error("CommerceReports: {$message}", $category ?? __METHOD__);
            }
        } catch (\Exception $e) {
            $prefix = 'CommerceReports' . ($category ? " [{$category}]" : '') . ' ';
            match ($level) {
                'error' => Craft::error($prefix . $message, __METHOD__),
                'warning' => Craft::warning($prefix . $message, __METHOD__),
                default => Craft::info($prefix . $message, __METHOD__),
            };
        }
    }

    public function logInfo(string $message, ?string $category = null): void
    {
        $this->log($message, 'info', $category);
    }
    public function logWarning(string $message, ?string $category = null): void
    {
        $this->log($message, 'warning', $category);
    }
    public function logError(string $message, ?string $category = null): void
    {
        $this->log($message, 'error', $category);
    }
    public function logDebug(string $message, ?string $category = null): void
    {
        $this->log($message, 'debug', $category);
    }
}
