<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreProductRequest;
use App\Http\Requests\Admin\UpdateProductRequest;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\File;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\Laravel\Facades\Image;

class ProductController extends Controller
{
    /** Products are managed on the dashboard (Məhsullar view). */
    public function index()
    {
        return redirect()->to(route('admin.dashboard') . '#products');
    }

        public function store(StoreProductRequest $request)
    {
        $product = DB::transaction(function () use ($request) {

            $file = $request->file('image');

            $fileName = Str::uuid() . '.webp';

            $encoded = Image::decodePath($file->getRealPath())
                ->encode(new WebpEncoder(quality: 85));

            // Write through the 'public' disk rather than a raw storage_path()
            // string. Every reader (image_url, the /storage route, the API) asks
            // this same disk, so the file can never land somewhere the readers
            // do not look. Storage also creates the directory as needed.
            Storage::disk('public')->put('products/' . $fileName, (string) $encoded);

            return Product::create([
                'category_id' => $request->category_id,
                'name' => $request->name,
                'slug' => Str::slug($request->name) . '-' . Str::lower(Str::random(6)),
                'description' => $request->description,
                'price' => $request->price,
                'old_price' => $request->old_price,
                'stock' => $request->stock,
                'image' => 'products/' . $fileName,
                'featured' => $request->boolean('featured'),
                'is_active' => $request->boolean('is_active'),
                'badge' => $request->badge,
            ]);
        });

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Məhsul uğurla əlavə edildi.',
                'product' => $product->load('category'),
            ]);
        }

        return redirect()
            ->route('admin.products.index')
            ->with('success', 'Məhsul uğurla əlavə edildi.');
    }

    public function update(UpdateProductRequest $request, Product $product)
    {
        DB::transaction(function () use ($request, $product) {

            $image = $product->image;

            if ($request->hasFile('image')) {

                if ($image && Storage::disk('public')->exists($image)) {
                    Storage::disk('public')->delete($image);
                }

                $file = $request->file('image');

                $fileName = Str::uuid() . '.webp';

                $encoded = Image::decodePath($file->getRealPath())
                    ->encode(new WebpEncoder(quality: 85));

                Storage::disk('public')->put('products/' . $fileName, (string) $encoded);

                $image = 'products/' . $fileName;
            }

            $product->update([
                'category_id' => $request->category_id,
                'name' => $request->name,
                'slug' => Str::slug($request->name) . '-' . $product->id,
                'description' => $request->description,
                'price' => $request->price,
                'old_price' => $request->old_price,
                'stock' => $request->stock,
                'image' => $image,
                'featured' => $request->has('featured')
                    ? $request->boolean('featured')
                    : $product->featured,

                'is_active' => $request->has('is_active')
                    ? $request->boolean('is_active')
                    : $product->is_active,

                'badge' => $request->filled('badge')
                    ? $request->badge
                    : $product->badge,
            ]);
        });

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Məhsul uğurla yeniləndi.',
                'product' => $product->fresh('category'),
            ]);
        }

        return redirect()
            ->route('admin.products.index')
            ->with('success', 'Məhsul uğurla yeniləndi.');
    }

    public function destroy(Product $product)
    {
        $id = $product->id;

        DB::transaction(function () use ($product) {

            if ($product->image && Storage::disk('public')->exists($product->image)) {
                Storage::disk('public')->delete($product->image);
            }

            $product->delete();
        });

        if (request()->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Məhsul silindi.',
                'id' => $id,
            ]);
        }

        return redirect()
            ->route('admin.products.index')
            ->with('success', 'Məhsul silindi.');
    }
}