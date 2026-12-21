<?php

namespace App\Livewire\Reports;

use Livewire\Component;
use Livewire\WithPagination;
use Modules\PurchasesReturn\Entities\PurchaseReturn;
use Modules\Sale\Entities\Sale;

class PurchasesReturnReport extends Component
{


    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    public $suppliers;
    public $start_date;
    public $end_date;
    public $supplier_id;
    public $purchase_return_status;
    public $payment_status;
    public $channel = 'all';

    protected $rules = [
        'start_date' => 'required|date|before_or_equal:end_date',
        'end_date'   => 'required|date|after_or_equal:start_date',
    ];

    public function mount($suppliers) {
        $this->suppliers = $suppliers;
        $this->start_date = today()->subDays(29)->format('Y-m-d');
        $this->end_date = today()->format('Y-m-d');
        $this->supplier_id = '';
        $this->purchase_return_status = '';
        $this->payment_status = '';
        $this->channel = 'all';
    }

    public function render() {
        $channel = Sale::normalizeChannel($this->channel);
        $purchase_returns = PurchaseReturn::whereBetween('date', [$this->start_date, $this->end_date])
            ->when($channel !== 'all', function ($query) {
                // Purchase returns are store-wide and appear only under All Channels.
                return $query->whereRaw('1 = 0');
            })
            ->when($this->supplier_id, function ($query) {
                return $query->where('supplier_id', $this->supplier_id);
            })
            ->when($this->purchase_return_status, function ($query) {
                return $query->where('status', $this->purchase_return_status);
            })
            ->when($this->payment_status, function ($query) {
                return $query->where('payment_status', $this->payment_status);
            })
            ->orderBy('date', 'desc')->paginate(10);

        return view('livewire.reports.purchases-return-report', [
            'purchase_returns' => $purchase_returns
        ]);
    }

    public function generateReport() {
        $this->validate();
    }
}
