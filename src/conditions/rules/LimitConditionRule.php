<?php

namespace NinetyNineX\CraftCommerceReports\conditions\rules;

use Craft;
use craft\base\conditions\BaseConditionRule;
use craft\helpers\Cp;

class LimitConditionRule extends BaseConditionRule
{
    public int $value = 10;

    public static function isMulti(): bool
    {
        return false;
    }

    public static function isSelectable(): bool
    {
        return true;
    }

    public function getLabel(): string
    {
        return Craft::t('commerce-reports', 'Limit');
    }

    /** @return array<string, mixed> */
    public function getConfig(): array
    {
        return array_merge(parent::getConfig(), [
            'value' => $this->value,
        ]);
    }

    protected function defineRules(): array
    {
        return array_merge(parent::defineRules(), [
            [['value'], 'integer', 'min' => 1, 'max' => 100],
            [['value'], 'default', 'value' => 10],
            [['value'], 'safe'],
        ]);
    }

    protected function inputHtml(): string
    {
        return Cp::textHtml([
            'type' => 'number',
            'name' => 'value',
            'value' => $this->value,
            'min' => 1,
            'max' => 100,
            'size' => 10,
            'class' => 'text',
        ]);
    }

    public function getExtraCriteriaLabel(): ?string
    {
        return (string) $this->value;
    }

    public function matchElement(mixed $element): bool
    {
        return true;
    }
}
