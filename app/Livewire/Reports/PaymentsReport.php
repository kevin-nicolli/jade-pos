<?php

namespace App\Livewire\Reports;

use App\Support\Validation\ValidationOptions;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Purchase\Entities\PurchasePayment;
use Modules\PurchasesReturn\Entities\PurchaseReturnPayment;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SalePayment;
use Modules\SalesReturn\Entities\SaleReturnPayment;

class PaymentsReport extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    public $start_date;
    public $end_date;
    public $payments;
    public $payment_method;
    public $channel = 'all';
    protected $query;

    protected function rules(): array
    {
        return [
            'start_date' => 'required|date|before_or_equal:end_date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'payments' => 'required|string|in:sale,sale_return,purchase,purchase_return',
            'payment_method' => ['nullable', 'string', Rule::in(ValidationOptions::PAYMENT_METHODS)],
            'channel' => ['nullable', 'string', 'in:all,b2c,b2b'],
        ];
    }

    public function mount()
    {
        $this->start_date = today()->subDays(29)->format('Y-m-d');
        $this->end_date = today()->format('Y-m-d');
        $this->payments = '';
        $this->payment_method = '';
        $this->channel = 'all';
        $this->query = null;
    }

    public function render()
    {
        $this->getQuery();
        $channel = Sale::normalizeChannel($this->channel);

        return view('livewire.reports.payments-report', [
            'information' => $this->query ? $this->query->orderBy('date', 'desc')
                ->whereBetween('date', [$this->start_date, $this->end_date])
                ->when($this->payment_method, function ($query) {
                    return $query->where('payment_method', $this->payment_method);
                })
                ->when($channel !== 'all', function ($query) use ($channel) {
                    if ($this->payments === 'sale') {
                        return $query->whereHas('sale', fn ($sale) => $sale->forChannel($channel));
                    }
                    if ($this->payments === 'sale_return') {
                        return $query->whereHas('saleReturn', fn ($return) => $return->forChannel($channel));
                    }

                    // Purchase payments are store-wide and appear only under All Channels.
                    return $query->whereRaw('1 = 0');
                })
                ->paginate(10) : collect(),
            'paymentMethods' => ValidationOptions::PAYMENT_METHODS,
        ]);
    }

    public function generateReport()
    {
        $this->validate();
    }

    public function updatedPayments($value)
    {
        $this->resetPage();
    }

    public function updatedPaymentMethod($value)
    {
        $this->resetPage();
    }

    public function updatedChannel($value)
    {
        $this->resetPage();
    }

    public function getQuery()
    {
        $this->query = match ($this->payments) {
            'sale' => SalePayment::query()->with('sale'),
            'sale_return' => SaleReturnPayment::query()->with('saleReturn'),
            'purchase' => PurchasePayment::query()->with('purchase'),
            'purchase_return' => PurchaseReturnPayment::query()->with('purchaseReturn'),
            default => null,
        };
    }
}
