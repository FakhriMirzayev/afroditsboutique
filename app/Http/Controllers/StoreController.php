<?php

namespace App\Http\Controllers;

use App\Enums\Relationship;
use App\Models\Category;
use App\Models\EventType;
use App\Models\Product;
use App\Services\Checkout\FirstOrderDiscount;
use App\Support\BusinessClock;
use App\Support\Crm\Calendar;
use App\Support\ShopInfo;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The public storefront: home, catalogue, product page and checkout. */
class StoreController extends Controller
{
    private const PER_PAGE = 24;

    /** Sort key => label shown in the catalogue. */
    public const SORTS = [
        'new' => 'Ən yenilər',
        'price_asc' => 'Əvvəlcə ucuz',
        'price_desc' => 'Əvvəlcə bahalı',
    ];

    public function home(FirstOrderDiscount $firstOrder)
    {
        // Products the owner marked as featured; until there are any, the newest.
        $featured = Product::forStore()->with('category')->where('featured', true)->latest()->limit(8)->get();
        $showingFeatured = $featured->isNotEmpty();
        $products = $showingFeatured
            ? $featured
            : Product::forStore()->with('category')->latest()->limit(8)->get();

        // The slider shows the products that have a photo; with none, the
        // first slide alone carries the page.
        $slides = $products->filter(fn (Product $product) => $product->image_url !== null)->take(3)->values();

        return view('store.home', [
            'products' => $products,
            'showingFeatured' => $showingFeatured,
            'slides' => $slides,
            'eventTypes' => EventType::query()->active()->ordered()->get(),
            'offer' => $firstOrder->publicTerms(),
        ]);
    }

    public function shop(Request $request)
    {
        $category = null;
        $slug = $this->queryText($request, 'category');

        if ($slug !== '') {
            $category = Category::query()->where('slug', $slug)->first();
            abort_if($category === null, 404);
        }

        $search = mb_substr($this->queryText($request, 'q'), 0, 100);
        $sort = array_key_exists($this->queryText($request, 'sort'), self::SORTS)
            ? $this->queryText($request, 'sort')
            : 'new';

        $products = Product::forStore()
            ->with('category')
            ->when($category, fn ($query) => $query->where('category_id', $category->getKey()))
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', '%' . $search . '%')
                        ->orWhere('description', 'like', '%' . $search . '%');
                });
            })
            ->when($sort === 'price_asc', fn ($query) => $query->orderBy('price')->orderByDesc('id'))
            ->when($sort === 'price_desc', fn ($query) => $query->orderByDesc('price')->orderByDesc('id'))
            ->when($sort === 'new', fn ($query) => $query->orderByDesc('created_at')->orderByDesc('id'))
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('store.shop', [
            'products' => $products,
            'category' => $category,
            'search' => $search,
            'sort' => $sort,
            'sorts' => self::SORTS,
        ]);
    }

    public function product(Product $product)
    {
        abort_unless($product->is_active, 404);

        $product->load('category');

        $related = Product::forStore()
            ->with('category')
            ->where('category_id', $product->category_id)
            ->whereKeyNot($product->getKey())
            ->latest()
            ->limit(4)
            ->get();

        return view('store.product', compact('product', 'related'));
    }

    public function cart(ShopInfo $shop, FirstOrderDiscount $firstOrder)
    {
        // The cart itself lives in the visitor's browser; the page gets the
        // current name, price and stock of everything on sale to show it.
        $catalog = Product::forStore()
            ->orderBy('id')
            ->get()
            ->map(fn (Product $product) => [
                'id' => $product->getKey(),
                'name' => $product->name,
                'url' => route('product', $product),
                'price' => (float) $product->price,
                'image' => $product->image_url,
                'stock' => max(0, (int) $product->stock),
            ])
            ->values();

        return view('store.cart', [
            'checkout' => [
                'catalog' => $catalog,
                'minDate' => BusinessClock::today()->toDateString(),
                'delivery' => [
                    'fee' => $shop->deliveryFee(),
                    'freeFrom' => $shop->freeDeliveryThreshold(),
                ],
                'whatsapp' => $shop->whatsappUrl(),
                'orderUrl' => url('/api/orders'),
                'discountUrl' => url('/api/first-order-discount'),
                'shopUrl' => route('shop'),
                // The offer itself is public; who gets it is decided by the
                // server, for the phone number typed at checkout.
                'firstOrder' => [
                    'enabled' => $firstOrder->enabled(),
                    'percent' => $firstOrder->percent(),
                    'minTotal' => $firstOrder->minimumSubtotal() / 100,
                ],
            ],
            'eventTypes' => EventType::query()->active()->ordered()->get(),
            'relationships' => Relationship::cases(),
            'months' => Calendar::months(),
            'timeSlots' => $shop->timeSlots(),
        ]);
    }

    public function sitemap(ShopInfo $shop): Response
    {
        $products = Product::forStore()->latest('updated_at')->get(['id', 'slug', 'updated_at']);

        return response()
            ->view('store.sitemap', [
                'categories' => $shop->categories(),
                'products' => $products,
            ])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function robots(): Response
    {
        $lines = [
            'User-agent: *',
            'Disallow: /admin',
            'Disallow: /cart',
            'Disallow: /api/',
            '',
            'Sitemap: ' . route('sitemap'),
        ];

        return response(implode("\n", $lines) . "\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /** A query string value, or '' when it is missing or not a plain string. */
    private function queryText(Request $request, string $key): string
    {
        $value = $request->query($key);

        return is_string($value) ? trim($value) : '';
    }
}
