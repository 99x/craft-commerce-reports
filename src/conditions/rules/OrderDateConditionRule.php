<?php

namespace NinetyNineX\CraftCommerceReports\conditions\rules;

use Craft;
use craft\base\conditions\BaseDateRangeConditionRule;
use craft\helpers\DateRange;

class OrderDateConditionRule extends BaseDateRangeConditionRule
{
    public string $rangeType = DateRange::TYPE_PAST_YEAR;
    
    public static function isMulti(): bool
    {
        return false;
    }

    public function getLabel(): string
    {
        return 'Date Ordered';
    }


    public function matchElement(mixed $element): bool
    {
        if (isset($element->dateOrdered)) {
            return $this->matchValue($element->dateOrdered);
        }

        return false;
    }

    /** @return array<string, mixed> */
    public function getQueryParams(): array
    {
        $value = $this->queryParamValue();
        
        if ($value === null) {
            return [];
        }

        return [
            'dateOrdered' => $value,
        ];
    }

    protected function rangeTypeOptions(): array
    {
        return [
            DateRange::TYPE_TODAY => Craft::t('app', 'Today'),
            DateRange::TYPE_THIS_WEEK => Craft::t('app', 'This week'),
            DateRange::TYPE_THIS_MONTH => Craft::t('app', 'This month'),
            DateRange::TYPE_THIS_YEAR => Craft::t('app', 'This year'),
            DateRange::TYPE_PAST_7_DAYS => Craft::t('app', 'Past {num} days', ['num' => 7]),
            DateRange::TYPE_PAST_30_DAYS => Craft::t('app', 'Past {num} days', ['num' => 30]),
            DateRange::TYPE_PAST_90_DAYS => Craft::t('app', 'Past {num} days', ['num' => 90]),
            DateRange::TYPE_PAST_YEAR => Craft::t('app', 'Past year'),
            DateRange::TYPE_RANGE => Craft::t('app', 'Range…'),
        ];
    }
}
