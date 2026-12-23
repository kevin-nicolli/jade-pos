<?php

namespace Modules\People\DataTables;


use Illuminate\Support\Facades\DB;
use Modules\People\Entities\Customer;
use Yajra\DataTables\Html\Button;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\Services\DataTable;

class CustomersDataTable extends DataTable
{

    public function dataTable($query) {
        return datatables()
            ->eloquent($query)
            ->editColumn('customer_type', fn ($data) => $data->saleChannel()->value)
            ->editColumn('utang_balance', function ($data) {
                return format_currency(((int) ($data->utang_balance ?? 0)) / 100);
            })
            ->addColumn('channel_badge', function ($data) {
                return view('people::customers.partials.channel-badge', compact('data'))->render();
            })
            ->rawColumns(['channel_badge', 'action'])
            ->addColumn('action', function ($data) {
                return view('people::customers.partials.actions', compact('data'));
            });
    }

    public function query(Customer $model) {
        $utangBalances = DB::table('sales')
            ->whereNull('deleted_at')
            ->whereNotNull('customer_id')
            ->where('status', 'Completed')
            ->groupBy('customer_id')
            ->selectRaw('customer_id, COALESCE(SUM(due_amount), 0) as balance_cents');

        $query = $model->newQuery()
            ->leftJoinSub($utangBalances, 'utang_balances', fn ($join) => $join->on('utang_balances.customer_id', '=', 'customers.id'))
            ->select('customers.*')
            ->selectRaw('COALESCE(utang_balances.balance_cents, 0) as utang_balance');

        $type = strtolower((string) request()->query('customer_type', request()->query('channel', '')));
        if (in_array($type, ['b2c', 'b2b'], true)) {
            $query->where('customers.customer_type', $type);
        }

        return $query;
    }

    public function html() {
        return $this->builder()
            ->setTableId('customers-table')
            ->columns($this->getColumns())
            ->minifiedAjax()
            ->dom("<'row'<'col-md-3'l><'col-md-5 mb-2'B><'col-md-4'f>> .
                                       'tr' .
                                 <'row'<'col-md-5'i><'col-md-7 mt-2'p>>")
            ->orderBy(2)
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

    protected function getColumns() {
        return [
            Column::computed('channel_badge')
                ->title('Channel')
                ->exportable(false)
                ->printable(false)
                ->className('text-center align-middle'),

            Column::make('customer_type')
                ->title('Channel')
                ->visible(false),

            Column::make('customer_name')
                ->className('text-left align-middle'),

            Column::computed('utang_balance')
                ->title('Utang Balance')
                ->className('text-right align-middle tabular-nums'),

            Column::make('business_name')
                ->title('Business Name')
                ->className('text-left align-middle'),

            Column::make('tin')
                ->title('TIN')
                ->className('text-left align-middle'),

            Column::make('customer_email')
                ->className('text-left align-middle'),

            Column::make('customer_phone')
                ->className('text-left align-middle'),

            Column::computed('action')
                ->exportable(false)
                ->printable(false)
                ->className('text-center align-middle'),

            Column::make('created_at')
                ->visible(false)
        ];
    }

    protected function filename(): string {
        return 'Customers_' . date('YmdHis');
    }
}
