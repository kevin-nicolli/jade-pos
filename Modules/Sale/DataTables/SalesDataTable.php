<?php

namespace Modules\Sale\DataTables;

use Modules\Sale\Entities\Sale;
use Yajra\DataTables\Html\Button;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\Services\DataTable;

class SalesDataTable extends DataTable
{

    public function dataTable($query)
    {

        return datatables()
            ->eloquent($query)
//            ->order(function ($query) {
//                if (request()->has('total_amount')) {
//                    $query->orderBy('total_amount', 'asc');
//                }
////                if (request()->has('created_at')) {
////                    $query->orderBy('created_at', 'desc');
////                }
//            })
            ->editColumn('sale_channel', function ($data) {
                return $data->saleChannel()->value;
            })
            ->addColumn('channel_badge', function ($data) {
                return view('sale::partials.channel', compact('data'))->render();
            })
            ->editColumn('total_amount', function ($data) {
                return format_currency($data->total_amount);
            })
            ->editColumn('paid_amount', function ($data) {
                return format_currency($data->paid_amount);
            })
            ->editColumn('due_amount', function ($data) {
                return format_currency($data->due_amount);
            })
            ->editColumn('status', function ($data) {
                return view('sale::partials.status', compact('data'));
            })
            ->editColumn('payment_status', function ($data) {
                return view('sale::partials.payment-status', compact('data'));
            })
            ->editColumn('created_at', function ($data) {
                return date_format($data->created_at, 'Y-m-d h:i:s A');
            })
            ->editColumn('action', function ($data) {
                return view('sale::partials.actions', compact('data'));
            })
            ->rawColumns(['channel_badge', 'status', 'payment_status', 'action']);
    }

    public function query(Sale $model)
    {
        return $model->newQuery();
    }

    public function html()
    {
        return $this->builder()
            ->setTableId('sales-table')
            ->columns($this->getColumns())
            ->minifiedAjax()
            ->dom("<'row'<'col-md-3'l><'col-md-5 mb-2'B><'col-md-4'f>> .
                                'tr' .
                                <'row'<'col-md-5'i><'col-md-7 mt-2'p>>")
            ->orderBy(8)
            ->buttons(
                Button::make('csv')
                    ->text('<i class="bi bi-filetype-csv"></i> CSV'),
                Button::make('excel')
                    ->text('<i class="bi bi-file-earmark-excel-fill"></i> Excel'),
                Button::make('print')
                    ->text('<i class="bi bi-printer-fill"></i> Print'),
                Button::make('reset')
                    ->text('<i class="bi bi-x-circle"></i> Reset'),
                Button::make('reload')
                    ->text('<i class="bi bi-arrow-repeat"></i> Reload')
            );
    }

    protected function getColumns()
    {
        return [
            Column::make('reference')
                ->className('text-left align-middle'),

            Column::make('customer_name')
                ->title('Customer')
                ->className('text-left align-middle'),

            Column::computed('channel_badge')
                ->title('Channel')
                ->exportable(false)
                ->printable(false)
                ->className('text-center align-middle'),

            Column::make('sale_channel')
                ->title('Sale Channel')
                ->visible(false),

            Column::make('status')
                ->className('text-left align-middle'),

            Column::make('total_amount')
                ->className('text-right align-middle tabular-nums'),

            Column::make('paid_amount')
                ->className('text-right align-middle tabular-nums'),

            Column::make('due_amount')
                ->className('text-right align-middle tabular-nums'),

            Column::make('payment_status')
                ->className('text-left align-middle'),

            Column::make('created_at')
                ->exportFormat('mm/dd/yyyy')
                ->className('text-left align-middle'),
            Column::computed('action')
                ->exportable(false)
                ->printable(false)
                ->className('text-center align-middle')

        ];
    }

    protected function filename(): string
    {
        return 'Sales_' . date('YmdHis');
    }
}
