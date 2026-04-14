<?php

namespace NinetyNineX\CraftCommerceReports\conditions\rules;

use Craft;
use craft\base\conditions\BaseConditionRule;
use craft\elements\User;
use craft\helpers\Cp;

class CustomerConditionRule extends BaseConditionRule
{
    public array $customerIds = [];

    public function getLabel(): string
    {
        return Craft::t('commerce-reports', 'Customer');
    }

    /** @return array<string, mixed> */
    public function getConfig(): array
    {
        return array_merge(parent::getConfig(), [
            'customerIds' => $this->customerIds,
        ]);
    }

    protected function defineRules(): array
    {
        return array_merge(parent::defineRules(), [
            [['customerIds'], 'each', 'rule' => ['integer']],
            [['customerIds'], 'default', 'value' => []],
        ]);
    }

    protected function inputHtml(): string
    {
        $elements = [];
        if (!empty($this->customerIds)) {
            $elements = User::find()->id($this->customerIds)->all();
        }

        return Cp::elementSelectHtml([
            'elementType' => User::class,
            'name' => 'customerIds',
            'elements' => $elements,
            'limit' => null,
            'viewMode' => 'list',
        ]);
    }

    public function matchElement(mixed $element): bool
    {
        if (empty($this->customerIds)) {
            return true;
        }
        
        $customerId = $element->customerId ?? $element->id ?? null;
        
        return $customerId && in_array($customerId, $this->customerIds);
    }
}
