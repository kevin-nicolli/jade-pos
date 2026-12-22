<?php

namespace Modules\User\Support;

class PermissionCatalog
{
    /**
     * @return array<int, array{name: string, items: array<int, array{id: string, value: string, label: string}>}>
     */
    public static function groups(): array
    {
        return [
            [
                'name' => 'Dashboard',
                'items' => [
                    ['id' => 'perm-dashboard-0', 'value' => 'access_dashboard', 'label' => 'Access'],
                    ['id' => 'perm-dashboard-1', 'value' => 'show_total_stats', 'label' => 'Total Stats'],
                    ['id' => 'perm-dashboard-2', 'value' => 'show_notifications', 'label' => 'Notifications'],
                    ['id' => 'perm-dashboard-3', 'value' => 'show_week_overview', 'label' => 'Week Overview'],
                    ['id' => 'perm-dashboard-4', 'value' => 'show_month_overview', 'label' => 'Month Overview'],
                    ['id' => 'perm-dashboard-5', 'value' => 'show_weekly_sales_purchases', 'label' => 'Weekly Sales & Purchases'],
                    ['id' => 'perm-dashboard-6', 'value' => 'show_monthly_cashflow', 'label' => 'Monthly Cashflow'],
                    ['id' => 'perm-dashboard-7', 'value' => 'show_top_categories', 'label' => 'Top Categories'],
                    ['id' => 'perm-dashboard-8', 'value' => 'show_top_products', 'label' => 'Top Products'],
                ],
            ],
            [
                'name' => 'User Management',
                'items' => [
                    ['id' => 'perm-user-management-0', 'value' => 'access_user_management', 'label' => 'Access'],
                    ['id' => 'perm-user-management-1', 'value' => 'edit_own_profile', 'label' => 'Own Profile'],
                ],
            ],
            [
                'name' => 'Products',
                'items' => [
                    ['id' => 'perm-products-0', 'value' => 'access_products', 'label' => 'Access'],
                    ['id' => 'perm-products-1', 'value' => 'show_products', 'label' => 'View'],
                    ['id' => 'perm-products-2', 'value' => 'create_products', 'label' => 'Create'],
                    ['id' => 'perm-products-3', 'value' => 'edit_products', 'label' => 'Edit'],
                    ['id' => 'perm-products-4', 'value' => 'delete_products', 'label' => 'Delete'],
                    ['id' => 'perm-products-5', 'value' => 'access_product_categories', 'label' => 'Category'],
                    ['id' => 'perm-products-6', 'value' => 'print_barcodes', 'label' => 'Print Barcodes'],
                ],
            ],
            [
                'name' => 'Adjustments',
                'items' => [
                    ['id' => 'perm-adjustments-0', 'value' => 'access_adjustments', 'label' => 'Access'],
                    ['id' => 'perm-adjustments-1', 'value' => 'create_adjustments', 'label' => 'Create'],
                    ['id' => 'perm-adjustments-2', 'value' => 'show_adjustments', 'label' => 'View'],
                    ['id' => 'perm-adjustments-3', 'value' => 'edit_adjustments', 'label' => 'Edit'],
                    ['id' => 'perm-adjustments-4', 'value' => 'delete_adjustments', 'label' => 'Delete'],
                ],
            ],
            [
                'name' => 'Quotations',
                'items' => [
                    ['id' => 'perm-quotations-0', 'value' => 'access_quotations', 'label' => 'Access'],
                    ['id' => 'perm-quotations-1', 'value' => 'create_quotations', 'label' => 'Create'],
                    ['id' => 'perm-quotations-2', 'value' => 'show_quotations', 'label' => 'View'],
                    ['id' => 'perm-quotations-3', 'value' => 'edit_quotations', 'label' => 'Edit'],
                    ['id' => 'perm-quotations-4', 'value' => 'delete_quotations', 'label' => 'Delete'],
                    ['id' => 'perm-quotations-5', 'value' => 'send_quotation_mails', 'label' => 'Send Email'],
                    ['id' => 'perm-quotations-6', 'value' => 'create_quotation_sales', 'label' => 'Sale From Quotation'],
                ],
            ],
            [
                'name' => 'Expenses',
                'items' => [
                    ['id' => 'perm-expenses-0', 'value' => 'access_expenses', 'label' => 'Access'],
                    ['id' => 'perm-expenses-1', 'value' => 'create_expenses', 'label' => 'Create'],
                    ['id' => 'perm-expenses-2', 'value' => 'edit_expenses', 'label' => 'Edit'],
                    ['id' => 'perm-expenses-3', 'value' => 'delete_expenses', 'label' => 'Delete'],
                    ['id' => 'perm-expenses-4', 'value' => 'access_expense_categories', 'label' => 'Category'],
                ],
            ],
            [
                'name' => 'Customers',
                'items' => [
                    ['id' => 'perm-customers-0', 'value' => 'access_customers', 'label' => 'Access'],
                    ['id' => 'perm-customers-1', 'value' => 'create_customers', 'label' => 'Create'],
                    ['id' => 'perm-customers-2', 'value' => 'show_customers', 'label' => 'View'],
                    ['id' => 'perm-customers-3', 'value' => 'edit_customers', 'label' => 'Edit'],
                    ['id' => 'perm-customers-4', 'value' => 'delete_customers', 'label' => 'Delete'],
                ],
            ],
            [
                'name' => 'Suppliers',
                'items' => [
                    ['id' => 'perm-suppliers-0', 'value' => 'access_suppliers', 'label' => 'Access'],
                    ['id' => 'perm-suppliers-1', 'value' => 'create_suppliers', 'label' => 'Create'],
                    ['id' => 'perm-suppliers-2', 'value' => 'show_suppliers', 'label' => 'View'],
                    ['id' => 'perm-suppliers-3', 'value' => 'edit_suppliers', 'label' => 'Edit'],
                    ['id' => 'perm-suppliers-4', 'value' => 'delete_suppliers', 'label' => 'Delete'],
                ],
            ],
            [
                'name' => 'Sales',
                'items' => [
                    ['id' => 'perm-sales-0', 'value' => 'access_sales', 'label' => 'Access'],
                    ['id' => 'perm-sales-1', 'value' => 'create_sales', 'label' => 'Create'],
                    ['id' => 'perm-sales-2', 'value' => 'show_sales', 'label' => 'View'],
                    ['id' => 'perm-sales-3', 'value' => 'edit_sales', 'label' => 'Edit'],
                    ['id' => 'perm-sales-4', 'value' => 'delete_sales', 'label' => 'Delete'],
                    ['id' => 'perm-sales-5', 'value' => 'create_pos_sales', 'label' => 'POS System'],
                    ['id' => 'perm-sales-6', 'value' => 'access_sale_payments', 'label' => 'Payments'],
                ],
            ],
            [
                'name' => 'Sale Returns',
                'items' => [
                    ['id' => 'perm-sale-returns-0', 'value' => 'access_sale_returns', 'label' => 'Access'],
                    ['id' => 'perm-sale-returns-1', 'value' => 'create_sale_returns', 'label' => 'Create'],
                    ['id' => 'perm-sale-returns-2', 'value' => 'show_sale_returns', 'label' => 'View'],
                    ['id' => 'perm-sale-returns-3', 'value' => 'edit_sale_returns', 'label' => 'Edit'],
                    ['id' => 'perm-sale-returns-4', 'value' => 'delete_sale_returns', 'label' => 'Delete'],
                    ['id' => 'perm-sale-returns-5', 'value' => 'access_sale_return_payments', 'label' => 'Payments'],
                ],
            ],
            [
                'name' => 'Purchases',
                'items' => [
                    ['id' => 'perm-purchases-0', 'value' => 'access_purchases', 'label' => 'Access'],
                    ['id' => 'perm-purchases-1', 'value' => 'create_purchases', 'label' => 'Create'],
                    ['id' => 'perm-purchases-2', 'value' => 'show_purchases', 'label' => 'View'],
                    ['id' => 'perm-purchases-3', 'value' => 'edit_purchases', 'label' => 'Edit'],
                    ['id' => 'perm-purchases-4', 'value' => 'delete_purchases', 'label' => 'Delete'],
                    ['id' => 'perm-purchases-5', 'value' => 'access_purchase_payments', 'label' => 'Payments'],
                ],
            ],
            [
                'name' => 'Purchase Returns',
                'items' => [
                    ['id' => 'perm-purchase-returns-0', 'value' => 'access_purchase_returns', 'label' => 'Access'],
                    ['id' => 'perm-purchase-returns-1', 'value' => 'create_purchase_returns', 'label' => 'Create'],
                    ['id' => 'perm-purchase-returns-2', 'value' => 'show_purchase_returns', 'label' => 'View'],
                    ['id' => 'perm-purchase-returns-3', 'value' => 'edit_purchase_returns', 'label' => 'Edit'],
                    ['id' => 'perm-purchase-returns-4', 'value' => 'delete_purchase_returns', 'label' => 'Delete'],
                    ['id' => 'perm-purchase-returns-5', 'value' => 'access_purchase_return_payments', 'label' => 'Payments'],
                ],
            ],
            [
                'name' => 'Currencies',
                'items' => [
                    ['id' => 'perm-currencies-0', 'value' => 'access_currencies', 'label' => 'Access'],
                    ['id' => 'perm-currencies-1', 'value' => 'create_currencies', 'label' => 'Create'],
                    ['id' => 'perm-currencies-2', 'value' => 'edit_currencies', 'label' => 'Edit'],
                    ['id' => 'perm-currencies-3', 'value' => 'delete_currencies', 'label' => 'Delete'],
                ],
            ],
            [
                'name' => 'Reports',
                'items' => [
                    ['id' => 'perm-reports-0', 'value' => 'access_reports', 'label' => 'Access'],
                ],
            ],
            [
                'name' => 'Settings',
                'items' => [
                    ['id' => 'perm-settings-0', 'value' => 'access_settings', 'label' => 'Access'],
                ],
            ],
            [
                'name' => 'Units',
                'items' => [
                    ['id' => 'perm-units-0', 'value' => 'access_units', 'label' => 'Access'],
                ],
            ],
        ];
    }
}
