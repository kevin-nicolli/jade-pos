<style>
@page { margin: 16px; }
* { box-sizing: border-box; }
body { margin: 0; padding: 12px; font-family: "DejaVu Sans", Arial, sans-serif; font-size: 12px; color: #000; }
.barcode-table { width: 100%; border-collapse: collapse; }
.barcode-table td { width: 25%; padding: 10px 8px; border: 1px dashed #a8a29e; text-align: center; vertical-align: top; }
.barcode-name { margin: 0 0 6px; font-size: 12px; color: #000; }
.barcode-price { margin: 6px 0 0; font-size: 12px; font-weight: bold; color: #000; }
</style>

<table class="barcode-table">
    @foreach(array_chunk($barcodes, 4) as $row)
        <tr>
            @foreach($row as $barcode)
                <td>
                    <p class="barcode-name">{{ $name }}</p>
                    <div>{!! $barcode !!}</div>
                    <p class="barcode-price">Price: {{ format_currency($price) }}</p>
                </td>
            @endforeach
        </tr>
    @endforeach
</table>
