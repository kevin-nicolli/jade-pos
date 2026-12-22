@extends('layouts.app')

@section('title', 'Print Barcode')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item active">Print Barcode</li>
    </ol>
@endsection

@section('content')
    <div class="space-y-5">
        <livewire:search-product />

        <div class="rounded-2xl border border-sky-200 bg-sky-50 p-4 text-sm text-sky-800" role="note">
            <strong>NOTE: Product Code must be a number to generate barcodes!</strong>
        </div>

        <livewire:barcode.product-table />
    </div>
@endsection

@push('page_css')
<style>
@media print {
    @page { size: A4 portrait; margin: 10mm; }
    html, body { height: auto !important; overflow: visible !important; background: #fff !important; color: #000 !important; }
    body * { visibility: hidden !important; }
    [data-barcode-print-area], [data-barcode-print-area] * { visibility: visible !important; }
    [data-barcode-print-area] {
        position: absolute !important;
        left: 0 !important;
        top: 0 !important;
        width: 100% !important;
        display: grid !important;
        grid-template-columns: repeat(4, minmax(0, 1fr)) !important;
        gap: 0 !important;
    }
    [data-barcode-print-area] > div {
        border: 1px dashed #a8a29e !important;
        border-radius: 0 !important;
        background: #fff !important;
        color: #000 !important;
        padding: 8px 6px !important;
        box-shadow: none !important;
        text-align: center;
        break-inside: avoid;
        page-break-inside: avoid;
    }
    [data-barcode-print-area] svg { max-width: 100% !important; height: auto !important; }
    [data-barcode-print-area] p { margin: 4px 0 !important; color: #000 !important; font-size: 11px !important; }
    .no-print { display: none !important; }
}
</style>
@endpush
