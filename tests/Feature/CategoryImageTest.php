<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Models\Admin;
use App\Models\Category;
use App\Models\Product;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * A photo for a category: uploaded in the admin panel, shown on the
 * storefront, and removed with the category.
 */
class CategoryImageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(ReferenceDataSeeder::class);
        Storage::fake('public');
    }

    private function admin(AdminRole $role = AdminRole::Owner, string $email = 'owner@example.test'): Admin
    {
        return Admin::create([
            'name' => 'Test ' . $role->value,
            'email' => $email,
            'password' => Hash::make('correct-horse-2026'),
            'role' => $role,
        ]);
    }

    private function photo(): UploadedFile
    {
        return UploadedFile::fake()->image('kateqoriya.jpg', 600, 600);
    }

    public function test_a_category_can_be_created_with_a_photo_and_it_is_stored_as_webp(): void
    {
        $this->actingAs($this->admin(), 'admin')
            ->post('/admin/categories', ['name' => 'Qutuda güllər', 'image' => $this->photo()])
            ->assertRedirect('/admin/categories');

        $category = Category::sole();
        $this->assertNotNull($category->image);
        $this->assertStringStartsWith('categories/', $category->image);
        $this->assertStringEndsWith('.webp', $category->image);
        Storage::disk('public')->assertExists($category->image);
        $this->assertNotNull($category->image_url);
    }

    public function test_the_photo_can_be_replaced_and_removed_and_the_old_file_goes(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin, 'admin')->post('/admin/categories', ['name' => 'Buketlər', 'image' => $this->photo()]);

        $category = Category::sole();
        $first = $category->image;

        $this->actingAs($admin, 'admin')
            ->put("/admin/categories/{$category->id}", ['name' => 'Buketlər', 'image' => $this->photo()])
            ->assertRedirect('/admin/categories');

        $category->refresh();
        $this->assertNotSame($first, $category->image);
        Storage::disk('public')->assertMissing($first);
        Storage::disk('public')->assertExists($category->image);

        $second = $category->image;

        $this->actingAs($admin, 'admin')
            ->put("/admin/categories/{$category->id}", ['name' => 'Buketlər', 'remove_image' => '1'])
            ->assertRedirect('/admin/categories');

        $this->assertNull($category->fresh()->image);
        Storage::disk('public')->assertMissing($second);
    }

    public function test_only_an_image_file_is_accepted(): void
    {
        $this->actingAs($this->admin(), 'admin')
            ->from('/admin/categories/create')
            ->post('/admin/categories', [
                'name' => 'Pis fayl',
                'image' => UploadedFile::fake()->create('qiymetler.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect('/admin/categories/create')
            ->assertSessionHasErrors('image');

        $this->assertSame(0, Category::query()->count());
    }

    public function test_an_operator_cannot_change_categories(): void
    {
        $receptionist = $this->admin(AdminRole::Receptionist, 'operator@example.test');

        $this->actingAs($receptionist, 'admin')
            ->post('/admin/categories', ['name' => 'Yeni', 'image' => $this->photo()])
            ->assertForbidden();

        $this->assertSame(0, Category::query()->count());
    }

    public function test_the_storefront_shows_the_photo_and_falls_back_to_the_mark(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin, 'admin')->post('/admin/categories', ['name' => 'Buketlər', 'image' => $this->photo()]);
        $this->actingAs($admin, 'admin')->post('/admin/categories', ['name' => 'Səbətlər']);

        $withPhoto = Category::query()->where('name', 'Buketlər')->sole();
        $withoutPhoto = Category::query()->where('name', 'Səbətlər')->sole();

        foreach ([$withPhoto, $withoutPhoto] as $category) {
            Product::create([
                'category_id' => $category->id,
                'name' => 'Buket ' . $category->id,
                'slug' => 'buket-' . $category->id,
                'price' => 60,
                'image' => 'products/none.webp',
                'stock' => 3,
                'is_active' => true,
            ]);
        }

        $home = $this->get('/')->assertOk();
        $home->assertSee('Buketlər');
        $home->assertSee('Səbətlər');
        $home->assertSee($withPhoto->image_url, false);

        // The category list behind the three-line button carries the photo too.
        $home->assertSee('catalog-thumb', false);
    }

    public function test_deleting_a_category_removes_its_photo(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin, 'admin')->post('/admin/categories', ['name' => 'Buketlər', 'image' => $this->photo()]);

        $category = Category::sole();
        $path = $category->image;

        $this->actingAs($admin, 'admin')->delete("/admin/categories/{$category->id}")->assertRedirect('/admin/categories');

        Storage::disk('public')->assertMissing($path);
        $this->assertSame(0, Category::query()->count());
    }
}
