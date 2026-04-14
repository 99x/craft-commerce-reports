<?php

namespace NinetyNineX\CraftCommerceReports\models;

use craft\base\Model;

class Settings extends Model
{
    public string|array|null $salesByProductCategoryField = null;
    public bool $logsEnabled = true;

    /** @return array<int, mixed> */
    public function rules(): array
    {
        return [
            [['salesByProductCategoryField'], 'string'],
            [['salesByProductCategoryField'], 'default', 'value' => null],
            [['salesByProductCategoryField'], 'safe'],
            [['logsEnabled'], 'boolean'],
        ];
    }

    public function beforeValidate(): bool
    {
        // Normalise empty/array values that may arrive from the database
        if (is_array($this->salesByProductCategoryField) || $this->salesByProductCategoryField === '') {
            $this->salesByProductCategoryField = null;
        }

        return parent::beforeValidate();
    }
}
