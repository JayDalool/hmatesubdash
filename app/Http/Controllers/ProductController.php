<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\QuotationItem;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->input('q');

        $query = Product::query();

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('code', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $products = $query->latest()->get();

        return view('products.index', compact('products', 'search'));
    }

    public function create()
    {
        return view('products.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:products,name'],
            'code' => ['nullable', 'string', 'max:255', 'unique:products,code'],
            'description' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['code'] = ($validated['code'] ?? null) ?: Str::upper(Str::slug($validated['name'], '_'));
        $validated['is_active'] = $request->boolean('is_active', true);

        if (Product::where('code', $validated['code'])->exists()) {
            return back()
                ->withErrors(['code' => 'The generated product code is already in use.'])
                ->withInput();
        }

        Product::create($validated);

        return redirect()
            ->route('products.index')
            ->with('success', 'Product created successfully.');
    }

    public function edit(Product $product)
    {
        return view('products.edit', compact('product'));
    }

    public function update(Request $request, Product $product)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:products,name,' . $product->id],
            'code' => ['required', 'string', 'max:255', 'unique:products,code,' . $product->id],
            'description' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['is_active'] = $request->boolean('is_active');

        $product->update($validated);

        return redirect()
            ->route('products.index')
            ->with('success', 'Product updated successfully.');
    }

    public function destroy(Product $product)
    {
        // Subscriptions would be deleted with the product, and quotation lines block the delete.
        if ($product->clientSubscriptions()->exists() || QuotationItem::where('product_id', $product->id)->exists()) {
            return redirect()->route('products.index')
                ->with('error', "{$product->name} is used by subscriptions or quotations, so it cannot be deleted. Mark it inactive instead.");
        }

        $product->delete();

        return redirect()
            ->route('products.index')
            ->with('success', 'Product deleted successfully.');
    }
}
