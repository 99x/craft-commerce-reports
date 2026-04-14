<?php

namespace NinetyNineX\CraftCommerceReports\migrations;

use craft\db\Migration;

class Install extends Migration
{
    public function safeUp(): bool
    {
        if ($this->allReportTablesExist()) {
            echo "Commerce Reports tables already exist. Skipping.\n";
            return true;
        }

        if ($this->someReportTablesExist()) {
            throw new \RuntimeException(
                'Detected a partial Commerce Reports installation. Please remove the existing commerce_reports_* tables before re-running this migration.'
            );
        }

        // Create daily sales aggregation table
        $this->createTable('{{%commerce_reports_daily_stats}}', [
            'id' => $this->primaryKey(),
            'siteId' => $this->integer()->notNull(),
            'date' => $this->date()->notNull(),
            'totalOrders' => $this->integer()->defaultValue(0),
            'totalSales' => $this->decimal(14, 4)->defaultValue(0),
            'totalActiveUserOrders' => $this->integer()->defaultValue(0),
            'totalInactiveUserOrders' => $this->integer()->defaultValue(0),
            'totalActiveUserSales' => $this->decimal(14, 4)->defaultValue(0),
            'totalInactiveUserSales' => $this->decimal(14, 4)->defaultValue(0),
            'totalAbandonedCarts' => $this->integer()->defaultValue(0),
            'totalAbandonedCartsValue' => $this->decimal(14, 4)->defaultValue(0),
            'totalCarts' => $this->integer()->defaultValue(0),
            'dateCreated' => $this->dateTime()->notNull(),
            'dateUpdated' => $this->dateTime()->notNull(),
            'uid' => $this->uid(),
        ]);

        // Create indexes for daily stats
        $this->createIndex('idx_cr_daily_stats_siteId_date', '{{%commerce_reports_daily_stats}}', ['siteId', 'date'], true);
        $this->createIndex('idx_cr_daily_stats_date', '{{%commerce_reports_daily_stats}}', ['date']);
        $this->createIndex('idx_cr_daily_stats_siteId', '{{%commerce_reports_daily_stats}}', ['siteId']);

        // Create payment method aggregation table
        $this->createTable('{{%commerce_reports_payment_stats}}', [
            'id' => $this->primaryKey(),
            'siteId' => $this->integer()->notNull(),
            'gatewayId' => $this->integer()->notNull(),
            'gatewayName' => $this->string()->notNull(),
            'date' => $this->date()->notNull(),
            'totalSales' => $this->decimal(14, 4)->defaultValue(0),
            'totalOrders' => $this->integer()->defaultValue(0),
            'dateCreated' => $this->dateTime()->notNull(),
            'dateUpdated' => $this->dateTime()->notNull(),
            'uid' => $this->uid(),
        ]);

        // Create indexes for payment stats
        $this->createIndex('idx_cr_payment_stats_siteId_gatewayId_date', '{{%commerce_reports_payment_stats}}', ['siteId', 'gatewayId', 'date'], true);
        $this->createIndex('idx_cr_payment_stats_date', '{{%commerce_reports_payment_stats}}', ['date']);
        $this->createIndex('idx_cr_payment_stats_gatewayId', '{{%commerce_reports_payment_stats}}', ['gatewayId']);

        // Create category sales aggregation table
        $this->createTable('{{%commerce_reports_category_stats}}', [
            'id' => $this->primaryKey(),
            'siteId' => $this->integer()->notNull(),
            'categoryId' => $this->integer()->notNull(),
            'categoryTitle' => $this->string()->notNull(),
            'date' => $this->date()->notNull(),
            'totalSales' => $this->decimal(14, 4)->defaultValue(0),
            'totalDiscount' => $this->decimal(14, 4)->defaultValue(0),
            'totalOrders' => $this->integer()->defaultValue(0),
            'dateCreated' => $this->dateTime()->notNull(),
            'dateUpdated' => $this->dateTime()->notNull(),
            'uid' => $this->uid(),
        ]);

        // Create indexes for category stats
        $this->createIndex('idx_cr_category_stats_siteId_categoryId_date', '{{%commerce_reports_category_stats}}', ['siteId', 'categoryId', 'date'], true);
        $this->createIndex('idx_cr_category_stats_date', '{{%commerce_reports_category_stats}}', ['date']);
        $this->createIndex('idx_cr_category_stats_categoryId', '{{%commerce_reports_category_stats}}', ['categoryId']);

        // Create customer aggregation table
        $this->createTable('{{%commerce_reports_customer_stats}}', [
            'id' => $this->primaryKey(),
            'siteId' => $this->integer()->notNull(),
            'customerId' => $this->integer()->notNull(),
            'customerName' => $this->string()->notNull(),
            'date' => $this->date()->notNull(),
            'totalSales' => $this->decimal(14, 4)->defaultValue(0),
            'totalOrders' => $this->integer()->defaultValue(0),
            'dateCreated' => $this->dateTime()->notNull(),
            'dateUpdated' => $this->dateTime()->notNull(),
            'uid' => $this->uid(),
        ]);

        // Create indexes for customer stats
        $this->createIndex('idx_cr_customer_stats_siteId_customerId_date', '{{%commerce_reports_customer_stats}}', ['siteId', 'customerId', 'date'], true);
        $this->createIndex('idx_cr_customer_stats_date', '{{%commerce_reports_customer_stats}}', ['date']);
        $this->createIndex('idx_cr_customer_stats_customerId', '{{%commerce_reports_customer_stats}}', ['customerId']);

        // Create coupon aggregation table
        $this->createTable('{{%commerce_reports_coupon_stats}}', [
            'id' => $this->primaryKey(),
            'siteId' => $this->integer()->notNull(),
            'couponCode' => $this->string()->notNull(),
            'date' => $this->date()->notNull(),
            'totalSales' => $this->decimal(14, 4)->defaultValue(0),
            'totalDiscount' => $this->decimal(14, 4)->defaultValue(0),
            'totalOrders' => $this->integer()->defaultValue(0),
            'dateCreated' => $this->dateTime()->notNull(),
            'dateUpdated' => $this->dateTime()->notNull(),
            'uid' => $this->uid(),
        ]);

        // Create indexes for coupon stats
        $this->createIndex('idx_cr_coupon_stats_siteId_couponCode_date', '{{%commerce_reports_coupon_stats}}', ['siteId', 'couponCode', 'date'], true);
        $this->createIndex('idx_cr_coupon_stats_date', '{{%commerce_reports_coupon_stats}}', ['date']);
        $this->createIndex('idx_cr_coupon_stats_couponCode', '{{%commerce_reports_coupon_stats}}', ['couponCode']);

        // Add foreign keys for siteId referencing {{%sites}}
        $this->addForeignKey(
            'fk_cr_daily_stats_siteId',
            '{{%commerce_reports_daily_stats}}',
            'siteId',
            '{{%sites}}',
            'id',
            'CASCADE',
            'CASCADE'
        );
        $this->addForeignKey(
            'fk_cr_payment_stats_siteId',
            '{{%commerce_reports_payment_stats}}',
            'siteId',
            '{{%sites}}',
            'id',
            'CASCADE',
            'CASCADE'
        );
        $this->addForeignKey(
            'fk_cr_category_stats_siteId',
            '{{%commerce_reports_category_stats}}',
            'siteId',
            '{{%sites}}',
            'id',
            'CASCADE',
            'CASCADE'
        );
        $this->addForeignKey(
            'fk_cr_customer_stats_siteId',
            '{{%commerce_reports_customer_stats}}',
            'siteId',
            '{{%sites}}',
            'id',
            'CASCADE',
            'CASCADE'
        );
        $this->addForeignKey(
            'fk_cr_coupon_stats_siteId',
            '{{%commerce_reports_coupon_stats}}',
            'siteId',
            '{{%sites}}',
            'id',
            'CASCADE',
            'CASCADE'
        );

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        $this->dropForeignKey('fk_cr_coupon_stats_siteId', '{{%commerce_reports_coupon_stats}}');
        $this->dropForeignKey('fk_cr_customer_stats_siteId', '{{%commerce_reports_customer_stats}}');
        $this->dropForeignKey('fk_cr_category_stats_siteId', '{{%commerce_reports_category_stats}}');
        $this->dropForeignKey('fk_cr_payment_stats_siteId', '{{%commerce_reports_payment_stats}}');
        $this->dropForeignKey('fk_cr_daily_stats_siteId', '{{%commerce_reports_daily_stats}}');

        $this->dropTableIfExists('{{%commerce_reports_coupon_stats}}');
        $this->dropTableIfExists('{{%commerce_reports_customer_stats}}');
        $this->dropTableIfExists('{{%commerce_reports_category_stats}}');
        $this->dropTableIfExists('{{%commerce_reports_payment_stats}}');
        $this->dropTableIfExists('{{%commerce_reports_daily_stats}}');

        return true;
    }
    private function allReportTablesExist(): bool
    {
        foreach ($this->getReportTables() as $table) {
            if ($this->db->schema->getTableSchema($table) === null) {
                return false;
            }
        }

        return true;
    }

    private function someReportTablesExist(): bool
    {
        foreach ($this->getReportTables() as $table) {
            if ($this->db->schema->getTableSchema($table) !== null) {
                return true;
            }
        }

        return false;
    }

    /** @return array<int, string> */
    private function getReportTables(): array
    {
        return [
            '{{%commerce_reports_daily_stats}}',
            '{{%commerce_reports_payment_stats}}',
            '{{%commerce_reports_category_stats}}',
            '{{%commerce_reports_customer_stats}}',
            '{{%commerce_reports_coupon_stats}}',
        ];
    }
}
