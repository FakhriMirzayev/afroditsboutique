<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Support\StoredImage;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    public function index()
    {
        $categories = Category::query()->withCount('products')->orderBy('name')->get();

        return view('admin.categories.index', compact('categories'));
    }

    public function create()
    {
        return view('admin.categories.form', ['category' => new Category()]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        Category::create([
            'name' => $data['name'],
            'slug' => $this->uniqueSlug($data['name']),
            'image' => $request->hasFile('image') ? StoredImage::store($request->file('image'), 'categories') : null,
        ]);

        return redirect()->route('admin.categories.index')
            ->with('success', 'Kateqoriya əlavə edildi.');
    }

    public function edit(Category $category)
    {
        return view('admin.categories.form', compact('category'));
    }

    /**
     * Renaming keeps the slug, so links to the category (/shop?category=...)
     * keep working.
     */
    public function update(Request $request, Category $category)
    {
        $data = $this->validated($request, $category);
        $image = $category->image;

        if ($request->hasFile('image')) {
            StoredImage::delete($image);
            $image = StoredImage::store($request->file('image'), 'categories');
        } elseif ($request->boolean('remove_image')) {
            StoredImage::delete($image);
            $image = null;
        }

        $category->update(['name' => $data['name'], 'image' => $image]);

        return redirect()
            ->route('admin.categories.index')
            ->with('success', 'Kateqoriya yeniləndi.');
    }

    /**
     * A category that still has products cannot be deleted: the database
     * would delete its products with it.
     */
    public function destroy(Request $request, Category $category)
    {
        $products = $category->products()->count();

        if ($products > 0) {
            $message = "«{$category->name}» kateqoriyasında {$products} məhsul var. Əvvəlcə məhsulları başqa kateqoriyaya keçirin və ya silin.";

            return $request->wantsJson()
                ? response()->json(['success' => false, 'message' => $message], 422)
                : redirect()->route('admin.categories.index')->with('error', $message);
        }

        StoredImage::delete($category->image);

        $category->delete();

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Kateqoriya silindi.',
            ]);
        }

        return redirect()
            ->route('admin.categories.index')
            ->with('success', 'Kateqoriya silindi.');
    }

    /** @return array{name: string} */
    private function validated(Request $request, ?Category $category = null): array
    {
        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('categories', 'name')->ignore($category?->getKey()),
            ],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'remove_image' => ['nullable', 'boolean'],
        ], [
            'name.required' => 'Kateqoriyanın adını yazın.',
            'name.max' => 'Ad çox uzundur.',
            'name.unique' => 'Bu adda kateqoriya artıq var.',
            'image.mimes' => 'Şəkil JPG, PNG və ya WEBP olmalıdır.',
            'image.max' => 'Şəkil 10 MB-dan böyük olmamalıdır.',
        ]);

        return ['name' => trim($data['name'])];
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'kateqoriya';
        $slug = $base;
        $n = 2;

        while (Category::query()->where('slug', $slug)->exists()) {
            $slug = $base . '-' . $n++;
        }

        return $slug;
    }
}
