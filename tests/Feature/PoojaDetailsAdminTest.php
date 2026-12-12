<?php

namespace Tests\Feature;

use App\Models\Pooja;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Benefits, instructions and the samagri checklist typed in the pooja form
 * reach the columns/table the website's pooja details page reads.
 */
class PoojaDetailsAdminTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private int $categoryId;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::query()->firstOrCreate(['slug' => 'admin'], ['name' => 'Admin', 'is_active' => true]);
        $this->admin = User::query()->forceCreate([
            'name' => 'Pooja Admin', 'email' => 'pooja-admin-' . Str::lower(Str::random(8)) . '@example.test',
            'password' => bcrypt(Str::random(20)), 'status' => 'active',
        ]);
        $this->admin->roles()->attach($role->id);

        if (! DB::table('currencies')->where('code', 'INR')->exists()) {
            DB::table('currencies')->insert(['code' => 'INR', 'name' => 'Indian Rupee', 'symbol' => '₹', 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->categoryId = DB::table('pooja_categories')->insertGetId([
            'category_code' => 'PA' . Str::upper(Str::random(6)), 'name' => 'Admin Test', 'slug' => 'admin-test-' . Str::lower(Str::random(5)),
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function payload(string $name, array $samagri): array
    {
        return [
            'name' => $name,
            'pooja_category_id' => $this->categoryId,
            'short_description' => 'Short',
            'description' => 'Long',
            'duration_minutes' => 60,
            'status' => 'active',
            'significance' => "Peace\nProsperity",
            'procedure' => "Sankalpam\nHomam",
            'instructions' => 'Wear traditional clothes',
            'samagri_list' => $samagri,
            'pricings' => [['title' => 'Standard', 'price' => 501, 'special_price' => 451]],
        ];
    }

    public function test_create_and_update_store_details_and_samagri(): void
    {
        $name = 'Admin Homam ' . Str::random(5);

        $this->actingAs($this->admin)
            ->post(route('admin.poojas.store'), $this->payload($name, ['Ghee', ' ', 'Flowers']))
            ->assertRedirect();

        $pooja = Pooja::query()->where('name', $name)->firstOrFail();
        $detail = DB::table('pooja_details')->where('pooja_id', $pooja->id)->first();

        $this->assertSame("Peace\nProsperity", $detail->benefits);
        $this->assertSame("Sankalpam\nHomam", $detail->procedure);
        $this->assertSame('Wear traditional clothes', $detail->special_instructions);
        $this->assertSame(['Ghee', 'Flowers'], DB::table('pooja_requirements')->where('pooja_id', $pooja->id)->whereNull('deleted_at')->orderBy('sort_order')->pluck('name')->all());

        $this->actingAs($this->admin)
            ->put(route('admin.poojas.update', $pooja), $this->payload($name, ['Camphor']))
            ->assertRedirect();

        $this->assertSame(['Camphor'], DB::table('pooja_requirements')->where('pooja_id', $pooja->id)->whereNull('deleted_at')->pluck('name')->all());

        $this->actingAs($this->admin)
            ->get(route('admin.poojas.edit', $pooja))
            ->assertOk()
            ->assertSee('Peace')
            ->assertSee('Wear traditional clothes')
            ->assertSee('value="Camphor"', false);
    }
}
