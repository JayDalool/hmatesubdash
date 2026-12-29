<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\QuotationItem;
use App\Support\ListPage;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ProductController extends Controller
{
    // As the product form names them: "The active field must be true or false."
    private const ATTRIBUTES = ['is_active' => 'active'];

    public function index(Request $request)
    {
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';

        $filtered = fn () => Product::query()
            ->when($search !== '', fn ($query) => $query->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('code', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%")));

        $active = $filtered()->where('is_active', true)->count();
        $all = $filtered()->count();
        $views = [
            'all' => ['All', $all, null],
            'active' => ['Active', $active, null],
            'inactive' => ['Inactive', $all - $active, null],
        ];
        $view = ListPage::view($request, $views);

        $columns = ['name' => 'asc'];
        [$sort, $dir] = ListPage::sort($request, $columns, 'name');

        // $dir is asc or desc (ListPage::sort), never the request's own text.
        $products = ListPage::paginateQuery($filtered()
            ->when($view !== 'all', fn ($q) => $q->where('is_active', $view === 'active'))
            ->orderBy('name', $dir)->orderBy('id'));

        return view('products.index', [
            'products' => $products,
            'search' => $search,
            'views' => $views,
            'view' => $view,
            'sorting' => ['column' => $sort, 'dir' => $dir, 'columns' => $columns],
        ]);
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
        ], [], self::ATTRIBUTES);

        $validated['code'] = ($validated['code'] ?? null) ?: Str::upper(Str::slug($validated['name'], '_'));
        // An unticked box sends nothing: inactive, as in update(). The form starts ticked.
        $validated['is_active'] = $request->boolean('is_active');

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
        ], [], self::ATTRIBUTES);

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
