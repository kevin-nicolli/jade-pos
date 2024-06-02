$(document).ready(function () {
    let salesPurchasesBar = document.getElementById('salesPurchasesChart');
    $.get('/sales-purchases/chart-data', function (response) {
        let salesPurchasesChart = new Chart(salesPurchasesBar, {
            type: 'bar',
            data: {
                labels: response.sales.original.days,
                datasets: [
                    {
                        label: 'Sales',
                        data: response.sales.original.data,
                        backgroundColor: [
                            '#4f9f40',
                        ],
                        borderColor: [
                            '#4f9f40',
                        ],
                        borderWidth: 1
                    },
                    {
                        label: 'Purchases',
                        data: response.purchases.original.data,
                        backgroundColor: [
                            '#0284C7',
                        ],
                        borderColor: [
                            '#0284C7',
                        ],
                        borderWidth: 1
                    },
                    {
                        label: 'Expenses',
                        data: response.expenses.original.data,
                        backgroundColor: [
                            '#EF4444',
                        ],
                        borderColor: [
                            '#EF4444',
                        ],
                        borderWidth: 1
                    }
                ]
            },
            options: {
                scales: {
                    y: {
                        beginAtZero: true
                    }
                }
            }
        });
    });

    let overviewChart = document.getElementById('currentMonthChart');
    $.get('/current-month/chart-data', function (response) {
        let currentMonthChart = new Chart(overviewChart, {
            type: 'doughnut',
            data: {
                labels: ['Sales', 'Purchases', 'Expenses'],
                datasets: [{
                    data: [response.sales, response.purchases, response.expenses],
                    backgroundColor: [
                        '#4f9f40',
                        '#0284C7',
                        '#EF4444',
                    ],
                    hoverBackgroundColor: [
                        '#4f9f40',
                        '#0284C7',
                        '#EF4444',
                    ],
                }]
            },
        });
    });

    let paymentChart = document.getElementById('paymentChart');
    $.get('/payment-flow/chart-data', function (response) {
        let cashflowChart = new Chart(paymentChart, {
            type: 'line',
            data: {
                labels: response.months,
                datasets: [
                    {
                        label: 'Payment Sent',
                        data: response.payment_sent,
                        fill: false,
                        borderColor: '#EA580C',
                        tension: 0
                    },
                    {
                        label: 'Payment Received',
                        data: response.payment_received,
                        fill: false,
                        borderColor: '#2563EB',
                        tension: 0
                    },
                ]
            },
        });
    });


    let categoriesChart = document.getElementById('currentMonthCategoriesChart');
    let currentMonthCategoriesChart = new Chart(categoriesChart, {
        type: 'polarArea',
        data: {
            labels: Object.keys(categories),
            datasets: [{
                data: Object.values(categories),
                backgroundColor: [
                    '#E78895',
                    '#F9F07A',
                    '#5272F2',
                    '#1B9C85',
                    '#e05ddd',
                    '#AEC2B6',
                    '#00A9FF',
                    '#BE5A83',
                    '#00215E',
                    '#D20062',
                    '#F6995C',
                    '#7469B6',
                    '#97BE5A',
                    '#4C4C6D',
                    '#FFEBAD',
                    '#007F73',
                    '#E21818',
                    '#FF8080',
                    '#51829B'
                ],
                hoverBackgroundColor: [
                    '#E78895',
                    '#F9F07A',
                    '#FF8080',
                    '#51829B',
                    '#7469B6',
                    '#1B9C85',
                    '#A86464',
                    '#AEC2B6',
                    '#00A9FF',
                    '#5272F2',
                    '#BE5A83',
                    '#00215E',
                    '#D20062',
                    '#F6995C',
                    '#97BE5A',
                    '#4C4C6D',
                    '#FFEBAD',
                    '#007F73',
                    '#E21818',
                ],
            }]
        },
    });

    let productsChart = document.getElementById('currentMonthProductsChart');
    let currentMonthProductsChart = new Chart(productsChart, {
        type: 'bar',
        data: {
            labels: Object.keys(products),
            datasets: [{
                data: Object.values(products),
                backgroundColor: [
                    '#F6995C',
                    '#51829B',
                    '#97BE5A',
                    '#7469B6',
                    '#00215E',
                    '#D20062',
                    '#007F73',
                    '#E78895',
                    '#F9F07A',
                    '#88AB8E',
                    '#00A9FF',
                    '#5272F2',
                    '#FF8080',
                    '#4C4C6D',
                    '#1B9C85',
                    '#BE5A83',
                    '#E21818',
                    '#AEC2B6',
                    '#A86464',
                    '#FFEBAD',
                ],
                hoverBackgroundColor: [
                    '#F6995C',
                    '#51829B',
                    '#97BE5A',
                    '#7469B6',
                    '#00215E',
                    '#D20062',
                    '#007F73',
                    '#E78895',
                    '#F9F07A',
                    '#88AB8E',
                    '#00A9FF',
                    '#5272F2',
                    '#FF8080',
                    '#4C4C6D',
                    '#1B9C85',
                    '#BE5A83',
                    '#E21818',
                    '#AEC2B6',
                    '#A86464',
                    '#FFEBAD',
                ],
            }]
        },
    });

});
