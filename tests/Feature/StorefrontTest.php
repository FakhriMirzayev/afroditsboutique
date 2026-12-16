<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The public storefront. Every record here exists only in the in-memory
 * test database for the duration of one test.
 */
class StorefrontTest extends TestCase
{
    use RefreshDatabase;

    private Category $bouquets;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(ReferenceDataSeeder::class);

        $this->bouquets = Category::create(['name' => 'Buketlər', 'slug' => 'buketler']);
    }

    private function product(array $attributes = []): Product
    {
        static $n = 0;
        $n++;

        return Product::create(array_merge([
            'category_id' => $this->bouquets->id,
            'name' => "Test buket {$n}",
            'slug' => "test-buket-{$n}",
            'price' => 40,
            'image' => 'products/none.webp',
            'stock' => 3,
            'is_active' => true,
        ], $attributes));
    }

    public function test_a_fresh_shop_renders_without_any_products_or_contact_details(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Hissləri', false)
            ->assertSee("Afrodit&#039;s Bouquet", false)
            ->assertDontSee('id="elaqe"', false)
            ->assertDontSee('tel:', false)
            ->assertDontSee('wa.me', false)
            ->assertDontSee('Queen', false);

        $this->get('/shop')->assertOk()->assertSee('Kataloq hazırlanır');
        $this->get('/cart')->assertOk()->assertSee('Səbət');
    }

    public function test_home_shows_featured_products_and_hides_inactive_ones(): void
    {
        $featured = $this->product(['name' => 'Seçilmiş buket', 'featured' => true]);
        $this->product(['name' => 'Gizli buket', 'featured' => true, 'is_active' => false]);
        $this->product(['name' => 'Adi buket']);

        $this->get('/')
            ->assertOk()
            ->assertSee('Seçilmiş buketlər')
            ->assertSee($featured->name)
            ->assertDontSee('Gizli buket')
            ->assertDontSee('Adi buket');
    }

    public function test_the_catalogue_filters_by_category_and_search_and_sorts_by_price(): void
    {
        $boxes = Category::create(['name' => 'Qutuda güllər', 'slug' => 'qutuda-guller']);
        $this->product(['name' => 'Qırmızı güllər', 'price' => 90]);
        $this->product(['name' => 'Ağ lilyalar', 'price' => 30]);
        $this->product(['name' => 'Qutu kompozisiya', 'category_id' => $boxes->id]);
        $this->product(['name' => 'Satışda olmayan', 'is_active' => false]);

        $this->get('/shop')
            ->assertOk()
            ->assertSee('3 məhsul')
            ->assertDontSee('Satışda olmayan');

        $this->get('/shop?category=qutuda-guller')
            ->assertOk()
            ->assertSee('Qutu kompozisiya')
            ->assertDontSee('Qırmızı güllər');

        $this->get('/shop?q=lilya')
            ->assertOk()
            ->assertSee('Ağ lilyalar')
            ->assertDontSee('Qırmızı güllər');

        $this->get('/shop?sort=price_asc')
            ->assertOk()
            ->assertSeeInOrder(['Ağ lilyalar', 'Qırmızı güllər']);

        $this->get('/shop?category=movcud-olmayan')->assertNotFound();

        // Odd query strings are ignored instead of breaking the page.
        $this->get('/shop?category[]=x&q[]=y&sort[]=z')->assertOk();
    }

    public function test_product_page_shows_an_active_product_only(): void
    {
        $product = $this->product(['name' => 'Pion buketi', 'price' => 45.5, 'old_price' => 55, 'description' => "Birinci sətir\nİkinci sətir"]);
        $inactive = $this->product(['is_active' => false]);
        $deleted = $this->product();
        $deleted->delete();

        $this->get("/shop/{$product->slug}")
            ->assertOk()
            ->assertSee('Pion buketi')
            ->assertSee('45,50')
            ->assertSee('Endirim')
            ->assertSee('application/ld+json', false);

        $this->get("/shop/{$inactive->slug}")->assertNotFound();
        $this->get("/shop/{$deleted->slug}")->assertNotFound();
    }

    public function test_sold_out_products_cannot_be_added_to_the_cart(): void
    {
        $product = $this->product(['name' => 'Bitmiş buket', 'stock' => 0]);

        $this->get("/shop/{$product->slug}")
            ->assertOk()
            ->assertSee('hazırda satışda yoxdur')
            ->assertDontSee('data-add-to-cart', false);
    }

    public function test_the_cart_page_carries_only_products_on_sale_and_the_exact_consent_wording(): void
    {
        $onSale = $this->product(['name' => 'Satışdakı buket']);
        $this->product(['name' => 'Deaktiv buket', 'is_active' => false]);

        $response = $this->get('/cart')->assertOk();

        $response->assertSee(config('crm.consent_wording.marketing.text'));
        $response->assertSee(config('crm.consent_wording.event_reminders.text'));
        $response->assertSee('Ad günü');

        preg_match('~<script type="application/json" id="checkout-data">(.*?)</script>~s', $response->getContent(), $match);
        $data = json_decode($match[1] ?? 'null', true);

        $this->assertIsArray($data);
        $this->assertSame([$onSale->id], array_column($data['catalog'], 'id'));
        $this->assertNull($data['delivery']['fee']);
        $this->assertNull($data['whatsapp']);
    }

    public function test_contact_details_appear_once_the_owner_saves_them(): void
    {
        Setting::put('phone', '+994 12 555 55 55');
        Setting::put('whatsapp', '050 123 45 67');
        Setting::put('instagram', 'https://www.instagram.com/afrodits.bouquet/');
        Setting::put('address', 'Test ünvanı');
        Setting::put('announcement', 'Bayram günlərində də açığıq');

        $this->get('/')
            ->assertOk()
            ->assertSee('id="elaqe"', false)
            ->assertSee('tel:+994125555555', false)
            ->assertSee('https://wa.me/994501234567', false)
            ->assertSee('@afrodits.bouquet')
            ->assertSee('Test ünvanı')
            ->assertSee('Bayram günlərində də açığıq');
    }

    public function test_the_phone_is_shown_above_the_header_once_it_is_saved(): void
    {
        // Nothing is invented: with no phone saved, there is no bar at all.
        $this->get('/')->assertOk()->assertDontSee('class="topbar"', false);

        Setting::put('phone', '+994 12 555 55 55');
        Setting::put('working_hours', "Hər gün 09:00–21:00\nBayram günləri 10:00–18:00");

        $response = $this->get('/')->assertOk();

        // The bar comes before the header, so the number is the first thing seen.
        $response->assertSeeInOrder(['class="topbar"', '+994 12 555 55 55', 'site-header'], false);
        // Only the first line of the working hours goes in the bar.
        $response->assertSee('Hər gün 09:00–21:00');
    }

    public function test_the_three_line_button_opens_the_categories(): void
    {
        $this->product();
        $boxes = Category::create(['name' => 'Qutuda güllər', 'slug' => 'qutuda-guller']);
        $this->product(['name' => 'Qutu', 'category_id' => $boxes->id]);

        $response = $this->get('/')->assertOk();

        $response->assertSee('data-catalog-toggle', false);
        $response->assertSee('cat-lines', false);
        $response->assertSee('aria-controls="catalog"', false);
        // Both categories are listed in the panel behind the button.
        $response->assertSee('id="catalog"', false);
        $response->assertSee('Qutuda güllər');
        $response->assertSee('Buketlər');
        // And the bar at the bottom of a phone screen.
        $response->assertSee('class="bottombar"', false);
    }

    public function test_the_hero_slides_through_the_products_that_have_a_photo(): void
    {
        $this->product(['name' => 'Şəkilli buket', 'featured' => true]);

        $response = $this->get('/')->assertOk();

        $response->assertSee('data-hero', false);
        $response->assertSee('data-hero-slide', false);
        $response->assertSee('Şəkilli buket');
    }

    public function test_delivery_terms_from_settings_reach_the_checkout(): void
    {
        Setting::put('delivery.fee', 8);
        Setting::put('delivery.free_threshold', 100);
        Setting::put('delivery.time_slots', ['10:00–13:00', '13:00–16:00']);
        Setting::put('delivery.note', 'Çatdırılma şərtləri mətni');

        $response = $this->get('/cart')
            ->assertOk()
            ->assertSee('<option value="10:00–13:00">', false)
            ->assertSee('Çatdırılma şərtləri mətni');

        preg_match('~id="checkout-data">(.*?)</script>~s', $response->getContent(), $match);
        $data = json_decode($match[1], true);

        $this->assertEquals(8, $data['delivery']['fee']);
        $this->assertEquals(100, $data['delivery']['freeFrom']);
    }

    public function test_sitemap_lists_products_on_sale(): void
    {
        $product = $this->product();
        $hidden = $this->product(['is_active' => false]);

        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee(route('product', $product), false)
            ->assertDontSee(route('product', $hidden), false);
    }

    public function test_product_photos_are_served_even_without_the_storage_symlink(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('products/photo.webp', 'image-bytes');

        $this->get('/storage/products/photo.webp')->assertOk();
        $this->get('/storage/products/missing.webp')->assertNotFound();
        $this->get('/storage/../.env')->assertNotFound();
    }
}
