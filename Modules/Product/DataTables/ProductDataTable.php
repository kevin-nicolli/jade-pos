<?php

namespace Modules\Product\DataTables;

use Modules\Product\Entities\Product;
use Yajra\DataTables\Html\Button;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\Services\DataTable;

class ProductDataTable extends DataTable
{

    public function dataTable($query)
    {
        return datatables()
            ->eloquent($query)->with('category')
            ->editColumn('action', function ($data) {
                return view('product::products.partials.actions', compact('data'));
            })
            ->editColumn('product_image', function ($data) {
                $url = $data->getFirstMediaUrl('images', 'thumb');
                return '<img src="' . $url . '" border="0" width="50" class="img-thumbnail" align="center"/>';
            })
            ->editColumn('product_cost', function ($data) {
                return format_currency($data->product_cost);
            })
            ->editColumn('product_wholesale_price', function ($data) {
                $price = format_currency($data->wholesale_price);
                $cost = (float) $data->product_cost;
                $wholesale = (float) $data->wholesale_price;
                $margin = $wholesale > 0 ? (($wholesale - $cost) / $wholesale) * 100 : 0;
                $label = number_format($margin, 1) . '%';
                $class = $wholesale < $cost ? 'text-red-600' : 'text-emerald-700';
                $fallback = $data->hasExplicitWholesalePrice() ? '' : ' <span class="text-[10px] text-stone-400">fallback</span>';

                return $price . $fallback . ' <span class="text-xs font-medium ' . $class . '">(' . $label . ')</span>';
            })
            ->editColumn('product_price', function ($data) {
                $price = format_currency($data->product_price);
                $cost = (float) $data->product_cost;
                $retail = (float) $data->product_price;
                $margin = $retail > 0 ? (($retail - $cost) / $retail) * 100 : 0;

                return $price . ' <span class="text-xs font-medium text-stone-500">(' . number_format($margin, 1) . '%)</span>';
            })
            ->editColumn('product_quantity', function ($data) {
                return $data->product_quantity . ' ' . $data->product_unit;
            })

            ->editColumn('created_at', function ($data) {
                return date_format($data->created_at, 'Y-m-d h:i:s A');
            })
            ->rawColumns(['product_image', 'product_price', 'product_wholesale_price']);
    }

    public function query(Product $model)
    {
        return $model->newQuery()->with('category');
    }

    public function html()
    {
        return $this->builder()
            ->setTableId('product-table')
            ->columns($this->getColumns())
            ->minifiedAjax()
            ->dom("<'row'<'col-md-3'l><'col-md-5 mb-2'B><'col-md-4'f>> .
                                'tr' .
                                <'row'<'col-md-5'i><'col-md-7 mt-2'p>>")
            ->orderBy(3)

            ->buttons(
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
            Column::computed('product_image')
                ->title('Image')
                ->className('text-center align-middle'),

            Column::make('category.category_name')
                ->title('Category')
                ->className('text-left align-middle'),

            Column::make('product_code')
                ->title('Code')
                ->className('text-left align-middle'),

            Column::make('product_name')
                ->title('Name')
                ->className('text-left align-middle'),

            Column::make('product_cost')
                ->title('Cost')
                ->className('text-right align-middle tabular-nums'),

            Column::make('product_price')
                ->title('B2C Retail')
                ->className('text-right align-middle tabular-nums'),

            Column::make('product_wholesale_price')
                ->title('B2B Wholesale')
                ->className('text-right align-middle tabular-nums'),

            Column::make('product_quantity')
                ->title('Quantity')
                ->className('text-right align-middle tabular-nums'),
            Column::make('created_at')
                ->exportFormat('mm/dd/yyyy')
                ->className('text-left align-middle'),
            Column::computed('action')
                ->exportable(false)
                ->printable(false)
                ->className('text-center align-middle'),

        ];
    }

    /**
     * Get filename for export.
     *
     * @return string
     */
    protected function filename(): string
    {
        return 'Product_' . date('YmdHis');
    }
}
