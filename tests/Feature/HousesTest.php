<?php

namespace Tests\Feature;

use App\Models\LegacyUser;
use App\Services\HouseCatalogue;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Houses for rent and for sale. The houses tables are created from the real migration
 * file, so the file itself is tested too.
 */
class HousesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('public');

        Schema::create('users', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('user_id');
            $table->string('user_type');
            $table->string('status');
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->nullable();
        });
        DB::table('users')->insert([
            ['id' => 7, 'user_id' => 'legacy-admin-7', 'user_type' => 'Admin', 'status' => '1', 'first_name' => 'Staff', 'last_name' => 'Member', 'email' => 'staff@example.test'],
            ['id' => 8, 'user_id' => 'legacy-support-8', 'user_type' => 'Support', 'status' => '1', 'first_name' => 'No', 'last_name' => 'Access', 'email' => 'support@example.test'],
            ['id' => 9, 'user_id' => 'legacy-agent-9', 'user_type' => 'Agent', 'status' => '1', 'first_name' => 'View', 'last_name' => 'Only', 'email' => 'agent@example.test'],
        ]);
        Schema::create('users_roles', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('type_name');
            $table->text('permissions')->nullable();
        });
        DB::table('users_roles')->insert([
            // No "houses" entry: the hotels permissions apply.
            ['type_name' => 'Admin', 'permissions' => json_encode(['hotels' => ['page_access' => '', 'add' => '', 'edit' => '']])],
            // A "houses" entry wins over the hotels one, so this role can look but not add or edit.
            ['type_name' => 'Agent', 'permissions' => json_encode(['hotels' => ['page_access' => '', 'add' => '', 'edit' => ''], 'houses' => ['page_access' => '']])],
        ]);
    }

    private function staff(int $id = 7): LegacyUser
    {
        return LegacyUser::query()->findOrFail($id);
    }

    /** Create the tables from the real migration and add the sample houses. */
    private function createHouses(): void
    {
        $this->createTables();

        $this->house(1, ['title' => 'Njiro Family Home', 'area' => 'Njiro', 'bedrooms' => 3, 'bathrooms' => 2, 'parking_spaces' => 2, 'price' => 1500000, 'featured' => true,
            'floor_area_sqm' => 180, 'furnishing' => 'semi', 'available_from' => '2027-03-01', 'cover_image' => 'houses/1/front.jpg',
            'features' => json_encode(['Garden', 'Fenced compound']), 'description' => 'Quiet <b>home</b> <script>bad()</script>']);
        $this->house(2, ['title' => 'Kijenge Studio Flat', 'property_type' => 'Studio', 'area' => 'Kijenge', 'bedrooms' => 0, 'bathrooms' => 1, 'price' => 400000]);
        $this->house(3, ['title' => 'Sakina Draft House', 'status' => 'draft']);
        $this->house(4, ['title' => 'Old Rented House', 'status' => 'closed']);
        $this->house(5, ['title' => 'Kisongo Plot House', 'purpose' => 'sale', 'area' => 'Kisongo', 'bedrooms' => 4, 'bathrooms' => 3, 'price' => 250000000, 'plot_area_sqm' => 900, 'title_status' => 'Granted right of occupancy']);
        $this->house(6, ['title' => 'Masaki Sea View Villa', 'purpose' => 'sale', 'property_type' => 'Villa', 'city' => 'Dar es Salaam', 'area' => 'Masaki', 'bedrooms' => 5, 'bathrooms' => 4, 'price' => 600000, 'currency' => 'USD']);
        $this->house(7, ['title' => 'Mikocheni Apartment', 'property_type' => 'Apartment', 'city' => 'Dar es Salaam', 'area' => 'Mikocheni', 'bedrooms' => 2, 'price' => 800000]);

        DB::table('house_images')->insert([
            ['house_id' => 1, 'path' => 'houses/1/front.jpg', 'sort_order' => 0, 'created_at' => now(), 'updated_at' => now()],
            ['house_id' => 1, 'path' => 'houses/1/garden.jpg', 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    private function createTables(): void
    {
        (require base_path('database/migrations/2026_12_16_000001_create_houses_tables.php'))->up();
        HouseCatalogue::forget();
    }

    private function house(int $id, array $values): void
    {
        DB::table('houses')->insert($values + [
            'id' => $id, 'title' => 'House '.$id, 'purpose' => 'rent', 'property_type' => 'House', 'price' => 1000000, 'currency' => 'TZS',
            'bedrooms' => 1, 'bathrooms' => 1, 'parking_spaces' => 0, 'city' => 'Arusha', 'status' => 'published', 'featured' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function searchUrl(array $query = []): string
    {
        return route('travel.search', 'houses', false).($query ? '?'.http_build_query($query) : '');
    }

    private function detailUrl(int $id): string
    {
        return route('travel.detail', ['houses', $id], false);
    }

    private function houseForm(array $overrides = []): array
    {
        return $overrides + [
            'title' => 'Sakina Garden Cottage', 'purpose' => 'rent', 'property_type' => 'House', 'price' => '900000', 'currency' => 'TZS',
            'bedrooms' => 2, 'bathrooms' => 1, 'parking_spaces' => 1, 'city' => 'Arusha', 'area' => 'Sakina', 'status' => 'published',
            'furnishing' => 'furnished', 'description' => 'A small cottage.', 'features' => ['Garden', 'Parking'],
        ];
    }

    // ---- Before the tables exist ----

    public function test_houses_show_an_opening_soon_message_until_the_tables_exist(): void
    {
        $this->get($this->searchUrl())->assertOk()->assertSee('Houses are opening soon');
        $this->get($this->detailUrl(1))->assertNotFound();

        $this->actingAs($this->staff());
        $this->get('/admin/houses')->assertOk()->assertSee('have not been created in the database yet');
        $this->get('/admin/houses/create')->assertOk()->assertSee('houses cannot be saved');
        $this->post('/admin/houses', $this->houseForm())->assertNotFound();
        $this->get('/admin/houses/1')->assertNotFound();
    }

    public function test_the_houses_migration_creates_and_removes_both_tables(): void
    {
        $this->createTables();
        $this->assertTrue(HouseCatalogue::ready());
        $this->assertTrue(Schema::hasColumns('houses', ['title', 'purpose', 'price', 'currency', 'cover_image', 'status']));
        $this->assertTrue(Schema::hasColumns('house_images', ['house_id', 'path', 'sort_order']));

        (require base_path('database/migrations/2026_12_16_000001_create_houses_tables.php'))->down();
        HouseCatalogue::forget();
        $this->assertFalse(HouseCatalogue::ready());
    }

    // ---- Public search ----

    public function test_rent_is_the_default_search_and_lists_only_published_houses_for_rent(): void
    {
        $this->createHouses();

        $page = $this->get($this->searchUrl())->assertOk();

        $page->assertSee('Houses for rent');
        $page->assertSeeInOrder(['Njiro Family Home', 'Kijenge Studio Flat']); // featured first
        $page->assertSee('Mikocheni Apartment');
        $page->assertSee('TZS 1,500,000');
        $page->assertSee('per month');
        $page->assertSee('<span data-count>3</span> houses for rent', false);
        $page->assertDontSee('Sakina Draft House');
        $page->assertDontSee('Old Rented House');
        $page->assertDontSee('Kisongo Plot House');
        $page->assertDontSee('Masaki Sea View Villa');
    }

    public function test_sale_search_lists_houses_for_sale_with_their_own_currency_and_no_monthly_label(): void
    {
        $this->createHouses();

        $page = $this->get($this->searchUrl(['purpose' => 'sale']))->assertOk();

        $page->assertSee('Houses for sale');
        $page->assertSee('Kisongo Plot House');
        $page->assertSee('TZS 250,000,000');
        $page->assertSee('Masaki Sea View Villa');
        $page->assertSee('USD 600,000');
        $page->assertDontSee('per month');
        $page->assertDontSee('Njiro Family Home');
    }

    public function test_search_filters_by_location_type_and_bedrooms(): void
    {
        $this->createHouses();

        $place = $this->get($this->searchUrl(['destination' => 'Njiro']))->assertOk();
        $place->assertSee('Njiro Family Home');
        $place->assertDontSee('Kijenge Studio Flat');
        $place->assertDontSee('Mikocheni Apartment');

        $city = $this->get($this->searchUrl(['destination' => 'Dar es Salaam']))->assertOk();
        $city->assertSee('Mikocheni Apartment');
        $city->assertDontSee('Njiro Family Home');

        $type = $this->get($this->searchUrl(['property_type' => 'Apartment']))->assertOk();
        $type->assertSee('Mikocheni Apartment');
        $type->assertDontSee('Njiro Family Home');

        // At least three bedrooms keeps only the family home.
        $beds = $this->get($this->searchUrl(['bedrooms' => 3]))->assertOk();
        $beds->assertSee('Njiro Family Home');
        $beds->assertDontSee('Kijenge Studio Flat');
        $beds->assertDontSee('Mikocheni Apartment');

        $this->get($this->searchUrl(['destination' => 'Nowhere']))->assertOk()->assertSee('No houses match this search');
    }

    public function test_search_filters_by_price_range(): void
    {
        $this->createHouses();

        $range = $this->get($this->searchUrl(['min_price' => 500000, 'max_price' => 1000000]))->assertOk();
        $range->assertSee('Mikocheni Apartment');
        $range->assertDontSee('Njiro Family Home');
        $range->assertDontSee('Kijenge Studio Flat');

        $this->get($this->searchUrl(['max_price' => 450000]))->assertOk()
            ->assertSee('Kijenge Studio Flat')->assertDontSee('Mikocheni Apartment');
    }

    public function test_search_rejects_values_it_does_not_understand(): void
    {
        $this->createHouses();

        $this->get($this->searchUrl(['purpose' => 'lease']))->assertSessionHasErrors('purpose');
        $this->get($this->searchUrl(['property_type' => 'Castle']))->assertSessionHasErrors('property_type');
        $this->get($this->searchUrl(['min_price' => 900000, 'max_price' => 100000]))->assertSessionHasErrors('max_price');
        $this->get($this->searchUrl(['bedrooms' => 40]))->assertSessionHasErrors('bedrooms');
    }

    // ---- Detail page ----

    public function test_rent_detail_page_shows_the_house_and_site_contact_buttons(): void
    {
        $this->createHouses();

        $page = $this->get($this->detailUrl(1))->assertOk();

        $page->assertSee('Njiro Family Home');
        $page->assertSee('TZS 1,500,000');
        $page->assertSee('per month');
        $page->assertSee('Garden');
        $page->assertSee('Fenced compound');
        $page->assertSee('Semi-furnished');
        $page->assertSee('1 Mar 2027');
        $page->assertSee('House #1');
        $page->assertSee('storage/houses/1/front.jpg', false);
        $page->assertSee('storage/houses/1/garden.jpg', false);
        // The site contact, not details of an individual owner.
        $page->assertSee('href="tel:+255695350970"', false);
        $page->assertSee('Call +255695350970');
        $page->assertSee('mailto:info@umepata.com?subject=Enquiry%20about%20Njiro%20Family%20Home', false);
        $page->assertSee('Email info@umepata.com');
        // Description is plain text: tags are stripped, never rendered.
        $page->assertSee('Quiet home');
        $page->assertDontSee('<b>home</b>', false);
        $page->assertDontSee('<script>bad()', false);
        // Other houses for rent are suggested.
        $page->assertSee('More houses for rent');
        $page->assertSee('Kijenge Studio Flat');
    }

    public function test_sale_detail_page_shows_the_asking_price_and_title_but_no_monthly_label(): void
    {
        $this->createHouses();

        $page = $this->get($this->detailUrl(5))->assertOk();

        $page->assertSee('Kisongo Plot House');
        $page->assertSee('TZS 250,000,000');
        $page->assertSee('Asking price');
        $page->assertSee('Granted right of occupancy');
        $page->assertSee('900 m²');
        $page->assertDontSee('per month');
        $page->assertDontSee('Furnishing');
        // No photos yet: the page says so instead of showing a broken gallery.
        $page->assertDontSee('class="vr-gallery', false);
    }

    public function test_contact_details_come_from_the_site_settings(): void
    {
        $this->createHouses();
        config(['umepata.contact.phone' => '+255700000000', 'umepata.contact.email' => 'sales@example.test']);

        $this->get($this->detailUrl(1))->assertOk()
            ->assertSee('href="tel:+255700000000"', false)
            ->assertSee('Email sales@example.test')
            ->assertDontSee('+255695350970');
    }

    public function test_draft_closed_and_missing_houses_have_no_public_page(): void
    {
        $this->createHouses();

        $this->get($this->detailUrl(3))->assertNotFound();
        $this->get($this->detailUrl(4))->assertNotFound();
        $this->get($this->detailUrl(999))->assertNotFound();
    }

    // ---- Homepage search form ----

    public function test_the_houses_tab_on_the_homepage_searches_houses(): void
    {
        $page = $this->get('/')->assertOk();

        $page->assertSee('id="panel-houses" action="'.route('travel.search', 'houses').'"', false);
        $page->assertSee('name="purpose" value="rent"', false);
        $page->assertSee('name="property_type" value=""', false);
        $page->assertSee('data-option="sale"', false);
        $page->assertDontSee('House listings for sale and rent are coming soon.');
    }

    // ---- Admin ----

    public function test_staff_can_add_a_house_with_photos(): void
    {
        $this->createTables();
        $this->actingAs($this->staff());

        $this->get('/admin/houses/create')->assertOk()->assertSee('Add a house')->assertSee('Features');

        $response = $this->post('/admin/houses', $this->houseForm(['images' => [UploadedFile::fake()->image('front.jpg'), UploadedFile::fake()->image('back.png')]]));

        $house = DB::table('houses')->first();
        $response->assertRedirect('/admin/houses/'.$house->id);
        $this->assertSame('Sakina Garden Cottage', $house->title);
        $this->assertSame('rent', $house->purpose);
        $this->assertSame(7, (int) $house->created_by);
        $this->assertSame(['Garden', 'Parking'], HouseCatalogue::featureList($house->features));

        $photos = DB::table('house_images')->where('house_id', $house->id)->orderBy('sort_order')->get();
        $this->assertCount(2, $photos);
        $this->assertSame($photos[0]->path, $house->cover_image, 'The first photo becomes the cover.');
        Storage::disk('public')->assertExists($photos[0]->path);
        Storage::disk('public')->assertExists($photos[1]->path);

        // It is published, so it is on the website.
        $this->get($this->detailUrl($house->id))->assertOk()->assertSee('Sakina Garden Cottage');
    }

    public function test_a_new_house_can_be_saved_as_a_draft_and_stays_off_the_website(): void
    {
        $this->createTables();
        $this->actingAs($this->staff());

        $this->post('/admin/houses', $this->houseForm(['status' => 'draft']))->assertRedirect();
        $id = (int) DB::table('houses')->value('id');

        $this->get($this->detailUrl($id))->assertNotFound();
        $this->get('/admin/houses/'.$id)->assertOk()->assertSee('Sakina Garden Cottage')->assertSee('Draft');
    }

    public function test_house_form_is_validated(): void
    {
        $this->createTables();
        $this->actingAs($this->staff());

        $this->post('/admin/houses', $this->houseForm(['title' => '', 'price' => '', 'currency' => 'EUR', 'purpose' => 'lease', 'status' => 'live', 'features' => ['Helipad']]))
            ->assertSessionHasErrors(['title', 'price', 'currency', 'purpose', 'status', 'features.0']);
        $this->post('/admin/houses', $this->houseForm(['images' => [UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')]]))
            ->assertSessionHasErrors('images.0');
        $this->assertSame(0, DB::table('houses')->count());
    }

    public function test_staff_can_edit_a_house_and_rent_only_details_are_dropped_when_it_becomes_a_sale(): void
    {
        $this->createHouses();
        $this->actingAs($this->staff());

        $this->get('/admin/houses/1')->assertOk()->assertSee('Njiro Family Home')->assertSee('Photos (2)');

        $this->put('/admin/houses/1', $this->houseForm(['title' => 'Njiro Family Home for sale', 'purpose' => 'sale', 'price' => '320000000', 'title_status' => 'Title deed', 'furnishing' => 'furnished']))
            ->assertRedirect('/admin/houses/1');

        $house = DB::table('houses')->where('id', 1)->first();
        $this->assertSame('sale', $house->purpose);
        $this->assertSame('Title deed', $house->title_status);
        $this->assertNull($house->furnishing);
        $this->assertSame('houses/1/front.jpg', $house->cover_image, 'Editing does not change the cover.');
        $this->get($this->searchUrl(['purpose' => 'sale']))->assertOk()->assertSee('TZS 320,000,000')->assertSee('Njiro Family Home for sale');
    }

    public function test_staff_can_choose_a_cover_and_remove_photos(): void
    {
        $this->createHouses();
        Storage::disk('public')->put('houses/1/front.jpg', 'front');
        Storage::disk('public')->put('houses/1/garden.jpg', 'garden');
        $this->actingAs($this->staff());

        $garden = (int) DB::table('house_images')->where('path', 'houses/1/garden.jpg')->value('id');
        $front = (int) DB::table('house_images')->where('path', 'houses/1/front.jpg')->value('id');

        // A photo of one house cannot be reached through another house.
        $this->delete('/admin/houses/2/images/'.$front)->assertNotFound();
        $this->put('/admin/houses/2/images/'.$front.'/cover')->assertNotFound();
        $this->assertSame(2, DB::table('house_images')->where('house_id', 1)->count());

        $this->put('/admin/houses/1/images/'.$garden.'/cover')->assertRedirect();
        $this->assertSame('houses/1/garden.jpg', DB::table('houses')->where('id', 1)->value('cover_image'));

        // Removing the cover hands the cover to the next photo and deletes the file.
        $this->delete('/admin/houses/1/images/'.$garden)->assertRedirect();
        $this->assertSame('houses/1/front.jpg', DB::table('houses')->where('id', 1)->value('cover_image'));
        Storage::disk('public')->assertMissing('houses/1/garden.jpg');

        $this->delete('/admin/houses/1/images/'.$front)->assertRedirect();
        $this->assertNull(DB::table('houses')->where('id', 1)->value('cover_image'));
        $this->assertSame(0, DB::table('house_images')->where('house_id', 1)->count());
    }

    public function test_admin_list_filters_by_offer_status_and_search(): void
    {
        $this->createHouses();
        $this->actingAs($this->staff());

        $this->get('/admin/houses')->assertOk()->assertSee('Njiro Family Home')->assertSee('Sakina Draft House')->assertSee('Kisongo Plot House');

        $sale = $this->get('/admin/houses?purpose=sale')->assertOk();
        $sale->assertSee('Kisongo Plot House');
        $sale->assertDontSee('Njiro Family Home');

        $draft = $this->get('/admin/houses?status=draft')->assertOk();
        $draft->assertSee('Sakina Draft House');
        $draft->assertDontSee('Njiro Family Home');

        $search = $this->get('/admin/houses?q=Masaki')->assertOk();
        $search->assertSee('Masaki Sea View Villa');
        $search->assertDontSee('Njiro Family Home');
    }

    public function test_staff_without_permission_cannot_use_the_house_screens(): void
    {
        $this->createHouses();
        $this->actingAs($this->staff(8));

        $this->get('/admin/houses')->assertForbidden();
        $this->get('/admin/houses/create')->assertForbidden();
        $this->post('/admin/houses', $this->houseForm())->assertForbidden();
        $this->put('/admin/houses/1', $this->houseForm())->assertForbidden();
        $this->delete('/admin/houses/1/images/1')->assertForbidden();
        $this->assertSame(7, DB::table('houses')->count());
    }

    public function test_a_role_with_its_own_houses_permissions_uses_them_instead_of_the_hotels_ones(): void
    {
        $this->createHouses();
        $this->actingAs($this->staff(9));

        // This role may view houses (its "houses" entry), even though its hotels entry could do more.
        $this->get('/admin/houses')->assertOk()->assertDontSee('Add a house');
        $this->get('/admin/houses/1')->assertOk()->assertSee('Your role can view houses but not change them.');
        $this->get('/admin/houses/create')->assertForbidden();
        $this->put('/admin/houses/1', $this->houseForm(['title' => 'Changed']))->assertForbidden();
        $this->assertSame('Njiro Family Home', DB::table('houses')->where('id', 1)->value('title'));
    }

    public function test_visitors_and_customers_cannot_reach_the_admin_house_screens(): void
    {
        $this->createHouses();

        $this->get('/admin/houses')->assertRedirect();
        $this->post('/admin/houses', $this->houseForm())->assertRedirect();
        $this->assertSame(7, DB::table('houses')->count());
    }
}
