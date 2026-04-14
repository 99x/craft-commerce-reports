<?php

namespace NinetyNineX\CraftCommerceReports\conditions;

use Craft;
use craft\base\conditions\BaseCondition;
use craft\helpers\DateRange;
use NinetyNineX\CraftCommerceReports\conditions\rules\CustomerConditionRule;
use NinetyNineX\CraftCommerceReports\conditions\rules\LimitConditionRule;
use NinetyNineX\CraftCommerceReports\conditions\rules\OrderDateConditionRule;

class ReportFilterConditionSimple extends BaseCondition
{
    public string $mainTag = 'div';
    public bool $sortable = false;
    public string $period = 'monthly';
    public ?int $siteId = null;
    public int $limit = 10;
    public string $reportType = '';

    /** @return array<string, mixed> */
    public function getConfig(): array
    {
        return array_merge(parent::getConfig(), [
            'reportType' => $this->reportType,
        ]);
    }

    protected function selectableConditionRules(): array
    {
        $rules = [OrderDateConditionRule::class];
        
        if (in_array($this->reportType, ['sales-by-coupon', 'sales-by-customer', 'sales-by-category', 'sales-by-payment'])) {
            $rules[] = LimitConditionRule::class;
        }
        
        if ($this->reportType === 'sales-by-customer') {
            $rules[] = CustomerConditionRule::class;
        }

        $existingRuleTypes = [];
        foreach ($this->getConditionRules() as $rule) {
            $ruleClass = get_class($rule);
            if (method_exists($ruleClass, 'isMulti') && !$ruleClass::isMulti()) {
                $existingRuleTypes[] = $ruleClass;
            }
        }
        return array_values(array_filter($rules, function($ruleClass) use ($existingRuleTypes) {
            return !in_array($ruleClass, $existingRuleTypes);
        }));
    }

    protected function defineRules(): array
    {
        return array_merge(parent::defineRules(), [
            [['reportType'], 'safe'],
        ]);
    }

    public function getCacheKey(): string
    {
        return 'report-filter-condition-simple-' .
            $this->getSiteId() . '-' .
            $this->period . '-' .
            $this->getStartDate() . '-' .
            $this->getEndDate() . '-' .
            $this->limit . '-';
    }

    public function setSiteId(?int $siteId): void
    {
        $this->siteId = $siteId;
    }

    public function getSiteId(): int
    {
        return $this->siteId ?? Craft::$app->getSites()->getCurrentSite()->id;
    }

    public function getStartDate(): ?string
    {
        foreach ($this->getConditionRules() as $rule) {
            if ($rule instanceof OrderDateConditionRule) {
                if ($rule->rangeType === DateRange::TYPE_RANGE) {
                    $date = $rule->getStartDate();
                    return $date ? date('Y-m-d', strtotime($date)) : null;
                }
                [$startDate, ] = DateRange::dateRangeByType($rule->rangeType);
                return $startDate->format('Y-m-d');
            }
        }
        $startDate = date('Y-m-d', strtotime('-5 months', strtotime(date('Y-m-01'))));
        return $startDate;
    }

    public function getEndDate(): ?string
    {
        foreach ($this->getConditionRules() as $rule) {
            if ($rule instanceof OrderDateConditionRule) {
                if ($rule->rangeType === DateRange::TYPE_RANGE) {
                    $date = $rule->getEndDate();
                    return $date ? date('Y-m-d', strtotime($date)) : null;
                }
                [, $endDate] = DateRange::dateRangeByType($rule->rangeType);
                return $endDate->format('Y-m-d');
            }
        }
        $endDate = date('Y-m-d');
        return $endDate;
    }

    public function getCustomerIds(): array
    {
        $customerIds = [];
        foreach ($this->getConditionRules() as $rule) {
            if ($rule instanceof CustomerConditionRule) {
                $customerIds = array_merge($customerIds, $rule->customerIds);
            }
        }
        return array_unique($customerIds);
    }

    public function applyToQuery($query)
    {
        return $query;
    }
}
