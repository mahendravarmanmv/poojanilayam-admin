<?php

namespace Tests\Feature;

use App\Models\Donation;
use App\Models\DonationPayment;
use App\Models\DonationReceipt;
use App\Models\DonationType;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Donations directory and Donation Types screens. Runs on the local test database
 * inside a transaction; uploaded images go to a temporary folder.
 */
class DonationAdminTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;
    private string $imageRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::query()->firstOrCreate(['slug' => 'admin'], ['name' => 'Admin', 'is_active' => true]);
        $this->admin = User::query()->forceCreate([
            'name' => 'Donation Admin', 'email' => 'donation-admin-' . Str::lower(Str::random(8)) . '@example.test',
            'password' => bcrypt(Str::random(20)), 'status' => 'active',
        ]);
        $this->admin->roles()->attach($role->id);

        $this->imageRoot = storage_path('framework/testing/donation-images-' . Str::random(6));
        config(['store.frontend_public_path' => $this->imageRoot]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->imageRoot);
        parent::tearDown();
    }

    private function type(array $overrides = []): DonationType
    {
        $code = 'T' . Str::upper(Str::random(6));

        return DonationType::query()->create(array_merge([
            'type_code' => $code, 'name' => 'Birthday ' . $code, 'slug' => Str::lower($code),
            'description' => 'Test type', 'status' => 'active', 'sort_order' => 1,
        ], $overrides));
    }

    private function donation(DonationType $type, string $status, float $amount): Donation
    {
        $donation = Donation::query()->create([
            'donation_type_id' => $type->id,
            'donation_id' => 'DON-T-' . Str::upper(Str::random(10)),
            'reference_id' => 'PND-T-' . Str::upper(Str::random(10)),
            'amount' => $amount, 'currency_code' => 'INR', 'status' => $status,
            'donor_name' => 'Ravi Test', 'donor_email' => 'ravi@example.test', 'donor_mobile' => '9876543210',
            'pan' => 'ABCDE1234F', 'address' => 'Hyderabad', 'purpose' => $type->name,
            'payment_reference' => $status === 'successful' ? 'CF123456' : null,
            'paid_at' => $status === 'successful' ? now() : null,
        ]);

        DonationPayment::query()->create([
            'donation_id' => $donation->id, 'gateway' => 'cashfree',
            'gateway_order_id' => 'DONATION_' . $donation->id . '_' . Str::upper(Str::random(6)),
            'gateway_payment_id' => $status === 'successful' ? 'CF123456' : null,
            'amount' => $amount, 'currency' => 'INR',
            'payment_status' => $status === 'successful' ? 'success' : ($status === 'failed' ? 'failed' : 'pending'),
            'gateway_response' => $status === 'successful' ? ['payment' => ['payment_group' => 'upi']] : null,
            'paid_at' => $status === 'successful' ? now() : null,
        ]);

        if ($status === 'successful') {
            DonationReceipt::query()->create([
                'donation_id' => $donation->id, 'receipt_number' => 'RCPT-T-' . Str::upper(Str::random(6)),
                'issued_at' => now(), 'status' => 'issued',
            ]);
        }

        return $donation;
    }

    public function test_directory_lists_website_donations_with_payment_and_receipt(): void
    {
        $type = $this->type();
        $paid = $this->donation($type, 'successful', 1001);
        $failed = $this->donation($type, 'failed', 501);

        $this->actingAs($this->admin)
            ->get(route('admin.donations.index'))
            ->assertOk()
            ->assertSee('Amount received')
            ->assertSee($paid->donation_id)
            ->assertSee($failed->donation_id)
            ->assertSee('Cashfree · Success')
            ->assertSee('Cashfree · Failed')
            ->assertSee($paid->receipt->receipt_number);
    }

    public function test_directory_filters_by_status_type_and_receipt_search(): void
    {
        $type = $this->type();
        $other = $this->type();
        $paid = $this->donation($type, 'successful', 1001);
        $failed = $this->donation($other, 'failed', 501);

        $this->actingAs($this->admin)
            ->get(route('admin.donations.index', ['status' => 'successful']))
            ->assertSee($paid->donation_id)->assertDontSee($failed->donation_id);

        $this->actingAs($this->admin)
            ->get(route('admin.donations.index', ['type' => $other->id]))
            ->assertSee($failed->donation_id)->assertDontSee($paid->donation_id);

        $this->actingAs($this->admin)
            ->get(route('admin.donations.index', ['q' => $paid->receipt->receipt_number]))
            ->assertSee($paid->donation_id)->assertDontSee($failed->donation_id);
    }

    public function test_detail_shows_donor_pan_and_payment_attempts(): void
    {
        $paid = $this->donation($this->type(), 'successful', 2501);

        $this->actingAs($this->admin)
            ->get(route('admin.donations.show', $paid))
            ->assertOk()
            ->assertSee('Payment Attempts')
            ->assertSee('ABCDE1234F')
            ->assertSee('Hyderabad')
            ->assertSee('CF123456')
            ->assertSee('UPI');
    }

    public function test_admin_creates_donation_type_with_image_for_the_website(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.donation-types.store'), [
                'type_code' => 'bday-test', 'name' => 'Birthday Test', 'slug' => '',
                'description' => 'Shown on the website', 'status' => 'active', 'sort_order' => 3,
                'image' => UploadedFile::fake()->image('birthday.jpg', 1600, 900),
            ])
            ->assertRedirect(route('admin.donation-types.index'));

        $type = DonationType::query()->where('type_code', 'BDAY-TEST')->firstOrFail();
        $this->assertSame('birthday-test', $type->slug);
        $this->assertStringStartsWith('images/donation-types/', $type->image_path);
        $this->assertFileExists($this->imageRoot . '/' . $type->image_path);
        $this->assertStringEndsWith('.webp', $type->image_path);
        $this->assertSame([800, 600], array_slice(getimagesize($this->imageRoot . '/' . $type->image_path), 0, 2));

        $this->actingAs($this->admin)
            ->get(route('admin.donation-types.index'))
            ->assertOk()
            ->assertSee('Birthday Test')
            ->assertSee('View on Website');
    }

    public function test_type_with_donations_cannot_be_deleted(): void
    {
        $type = $this->type();
        $this->donation($type, 'pending', 501);

        $this->actingAs($this->admin)
            ->delete(route('admin.donation-types.destroy', $type))
            ->assertSessionHas('error');

        $this->assertNotSoftDeleted($type);
    }
}
