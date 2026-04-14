<?php

namespace NinetyNineX\CraftCommerceReports\twig;

use NinetyNineX\CraftCommerceReports\Plugin;
use NinetyNineX\CraftCommerceReports\services\ReportService;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class FormatHelpersExtension extends AbstractExtension
{
    /** @return \Twig\TwigFunction[] */
    public function getFunctions()
    {
        return [
            new TwigFunction('get_currency_symbol', [$this, 'getCurrencySymbol']),
        ];
    }

    public function getCurrencySymbol(?string $siteId = null): string
    {
        $siteId = $siteId ?? \Craft::$app->getSites()->getCurrentSite()->id;
        /** @var ReportService $reportService */
        $reportService = Plugin::getInstance()->reportService;
        return $reportService->getCurrencySymbol($siteId);
    }
}
