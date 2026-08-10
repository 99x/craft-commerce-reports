# Commerce Reports Plugin

Advanced reporting plugin for Craft Commerce that provides comprehensive sales analytics and data insights.

## Overview

This plugin extends Craft Commerce with powerful reporting capabilities, offering detailed analytics on sales performance, customer behavior, and commerce metrics through an intuitive dashboard interface.

## Features

### 📊 **Available Reports**
- **Sales by Volume**
- **Sales by Value**
- **Sales by Category**
- **Sales by Payment Method**
- **Sales by Customer**
- **Sales by User Type**
- **Sales by Coupon**
- **Abandoned Carts**

### ⚙️ **Key Features**
- **Real-time Data Processing** - Automatic background data aggregation
- **Historical Data** - Full historical sales analysis
- **Multi-site Support** - Works with Craft's multi-site setup
- **Configurable Categories** - Link product categories for enhanced reporting
- **Data Management** - Built-in cleanup tools for maintenance

## Installation

1. Install via Composer:
```bash
composer require 99x/craft-commerce-reports
```

2. Install the plugin in Craft CP:
   - Go to **Settings** → **Plugins**
   - Find "Commerce Reports" and click **Install**

## Configuration

### Category Field Setup
1. Go to **Commerce Reports** → **Settings**
2. Select the **Product Category Field** from the dropdown
3. This enables the "Sales by Category" report functionality

### Data Management
The plugin includes cleanup tools to manage storage:
- **Last Week** - Clear last 7 days of data
- **Last Month** - Clear last 30 days of data  
- **Last 3 Months** - Clear last 90 days of data
- **Last 6 Months** - Clear last 180 days of data
- **All Data** - Complete data cleanup

## Usage

### Accessing Reports
Navigate to **Commerce Reports** in the Control Panel main menu to access all available reports.

### Data Processing
- Initial data processing happens automatically after installation
- Progress is shown via notification banners
- Recent data syncs happen automatically in the background

### Console Commands
For advanced users and automation:

```bash
# Process recent data for last 7 days
./craft commerce-reports/aggregate/last-days --days=7

# Clean up old data
./craft commerce-reports/aggregate/cleanup --daysToDelete=30
```

## Technical Notes

### Performance
- Uses aggregated data tables for fast report generation
- Background processing prevents UI blocking
- Efficient database queries optimized for large datasets

### Data Storage
- Creates dedicated tables for aggregated metrics
- Preserves original Commerce data integrity
- Configurable data retention policies

### Compatibility
- Requires Craft CMS 4.0+
- Requires Craft Commerce 4.0+
- Compatible with multi-site installations

## Screenshots

### Settings
![Settings](docs/screenshots/01%20-%20Settings.png)

### Sales by Volume
![Sales by Volume](docs/screenshots/02%20-%20Sales%20by%20Volume.png)

### Sales by Value
![Sales by Value](docs/screenshots/03%20-%20Sales%20by%20Value.png)

### Sales by Payment Method
![Sales by Payment method](docs/screenshots/04%20-%20Sales%20by%20Payment%20method.png)

### Sales by Customer
![Sales by Customer](docs/screenshots/05%20-%20Sales%20by%20Customer.png)

### Sales by User Type
![Sales by User type](docs/screenshots/06%20-%20Sales%20by%20User%20type.png)

### Sales by Coupon
![Sales by Coupon](docs/screenshots/07%20-%20Sales%20by%20Coupon.png)

### Abandoned Carts
![Abandoned Carts](docs/screenshots/08%20-%20Abandoned%20Carts.png)

### Discounts by Category
![Discounts by Category](docs/screenshots/09%20-%20Discounts%20by%20Category.png)

## Support

For technical support and feature requests, please contact the development team.

---

**Version:** 1.0.0  
**License:** Proprietary  
**Developer:** 99x

