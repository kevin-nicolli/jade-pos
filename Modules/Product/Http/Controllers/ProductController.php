<?php

namespace Modules\Product\Http\Controllers;

use Modules\Product\DataTables\ProductDataTable;
use Illuminate\Contracts\Support\Renderable;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Modules\Product\Entities\Product;
use Modules\Product\Http\Requests\QuickUpdateProductRequest;
use Modules\Product\Http\Requests\StoreProductRequest;
use Modules\Product\Http\Requests\UpdateProductRequest;
use Modules\Upload\Entities\Upload;

class ProductController extends Controller
{
    public function index(ProductDataTable $dataTable) {
        abort_if(Gate::denies('access_products'), 403);

        return $dataTable->render('product::products.index');
    }

    public function create() {
        abort_if(Gate::denies('create_products'), 403);

        return view('product::products.create');
    }

    public function store(StoreProductRequest $request) {
        $product = Product::create([
            'product_name' => $request->product_name,
            'product_code' => $request->product_code,
            'category_id' => $request->category_id,
            'product_barcode_symbology' => $request->product_barcode_symbology,
            'product_cost' => $request->product_cost,
            'product_price' => $request->product_price,
            'product_quantity' => $request->product_quantity,
            'product_stock_alert' => $request->product_stock_alert,
            'product_minimum_purchase_as_wholesale' => $request->product_minimum_purchase_as_wholesale,
            'product_wholesale_price' => $request->product_wholesale_price,
            'product_order_tax' => $request->product_order_tax,
            'product_tax_type' => $request->product_tax_type,
            'product_unit' => $request->product_unit,
            'product_note' => $request->product_note,
            'created_by' => auth()->id()
        ]);
        if ($request->has('document')) {
            foreach ($this->safeTempDocuments($request->input('document', [])) as $file) {
                $product->addMedia(Storage::path('temp/dropzone/' . $file))->toMediaCollection('images');
            }
        }

        toast('Product Created!', 'success');

        if ($request->input('save_action') === 'add_another') {
            return redirect()->route('products.create');
        }

        return redirect()->route('products.index');
    }

    public function show(Product $product) {
        abort_if(Gate::denies('show_products'), 403);

        return view('product::products.show', compact('product'));
    }

    public function edit(Product $product) {
        abort_if(Gate::denies('edit_products'), 403);
        return view('product::products.edit', compact('product'));
    }

    public function update(UpdateProductRequest $request, Product $product) {
        $product = DB::transaction(function () use ($request, $product) {
            $locked = Product::whereKey($product->getKey())->lockForUpdate()->firstOrFail();

            $locked->update([
                'product_name' => $request->product_name,
                'product_code' => $request->product_code,
                'category_id' => $request->category_id,
                'product_barcode_symbology' => $request->product_barcode_symbology,
                'product_cost' => $request->product_cost,
                'product_price' => $request->product_price,
                'product_quantity' => $request->product_quantity,
                'product_stock_alert' => $request->product_stock_alert,
                'product_minimum_purchase_as_wholesale' => $request->product_minimum_purchase_as_wholesale,
                'product_wholesale_price' => $request->product_wholesale_price,
                'product_order_tax' => $request->product_order_tax,
                'product_tax_type' => $request->product_tax_type,
                'product_unit' => $request->product_unit,
                'product_note' => $request->product_note,
                'updated_by' => auth()->id()
            ]);

            return $locked;
        });

        if ($request->has('document')) {
            $documents = $this->safeTempDocuments($request->input('document', []));

            if (count($product->getMedia('images')) > 0) {
                foreach ($product->getMedia('images') as $media) {
                    if (!in_array($media->file_name, $documents, true)) {
                        $media->delete();
                    }
                }
            }

            $media = $product->getMedia('images')->pluck('file_name')->toArray();

            foreach ($documents as $file) {
                if (count($media) === 0 || !in_array($file, $media, true)) {
                    $product->addMedia(Storage::path('temp/dropzone/' . $file))->toMediaCollection('images');
                }
            }
        }

        toast('Product Updated!', 'info');

        return redirect()->route('products.index');
    }

    public function quickUpdate(QuickUpdateProductRequest $request, Product $product) {
        $product->product_price = $request->product_price;
        $product->product_stock_alert = $request->product_stock_alert;
        $product->updated_by = auth()->id();
        $product->save();

        toast('Product Updated!', 'info');

        return back();
    }

    private function safeTempDocuments(mixed $documents): array
    {
        if (!is_array($documents)) {
            return [];
        }

        return array_values(array_filter($documents, function ($file) {
            return is_string($file)
                && preg_match('/^(?!.*\.\.)[A-Za-z0-9][A-Za-z0-9._-]*$/', $file) === 1
                && Storage::exists('temp/dropzone/' . $file);
        }));
    }

    public function destroy(Product $product) {
        abort_if(Gate::denies('delete_products'), 403);
        $product->updated_by = auth()->id();
        $product->save();
        $product->delete();

        toast('Product Deleted!', 'warning');

        return redirect()->route('products.index');
    }
}
