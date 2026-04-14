<?php

namespace NinetyNineX\CraftCommerceReports\queue\jobs;

use Craft;
use craft\queue\BaseJob;

class StoreLogJob extends BaseJob
{
    public string $message = '';
    public string $level = 'info';
    public ?string $category = null;
    public string $date = '';

    public function execute($queue): void
    {
        $logsPath = Craft::$app->getPath()->getLogPath();
        $filename = "commerce-reports-{$this->date}.log";
        $filePath = $logsPath . DIRECTORY_SEPARATOR . $filename;

        $level = in_array(strtolower($this->level), ['info', 'warning', 'error', 'debug'], true)
            ? strtolower($this->level)
            : 'info';

        $logEntry = sprintf(
            "[%s] [%s] %s%s\n",
            date('Y-m-d H:i:s'),
            $level,
            $this->category ? "[{$this->category}] " : '',
            $this->message
        );

        $file = fopen($filePath, 'a');
        if ($file === false) {
            Craft::error("CommerceReports: could not open log file for writing: {$filePath}", __METHOD__);
            return;
        }

        try {
            flock($file, LOCK_EX);
            fwrite($file, $logEntry);
            flock($file, LOCK_UN);
        } finally {
            fclose($file);
        }
    }

    protected function defaultDescription(): ?string
    {
        return 'Storing Commerce Reports log entry';
    }
}
