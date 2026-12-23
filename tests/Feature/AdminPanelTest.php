<?php

namespace Tests\Feature;

use App\Models\ContactEnquiry;
use App\Models\CustomerProfile;
use App\Models\NewsletterSubscriber;
use App\Models\Notification;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Pooja;
use App\Models\Role;
use App\Models\SupportCategory;
use App\Models\SupportPriority;
use App\Models\SupportTicket;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The admin panel's own pages: dashboard, payments, customers, enquiries, support, newsletter, account and search. */
class AdminPanelTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->admin = $this->person('Panel Admin', 'Old-pass-12345');
        $this->admin->roles()->attach(Role::query()->firstOrCreate(['slug' => 'admin'], ['name' => 'Admin', 'is_active' => true])->id);
    }

    private function person(string $name, string $password = 'Some-pass-12345'): User
    {
        return User::query()->forceCreate([
            'name' => $name, 'email' => Str::lower(Str::random(12)) . '@example.test',
            'password' => bcrypt($password), 'status' => 'active',
        ]);
    }

    private function customer(string $name = 'Lakshmi Test'): CustomerProfile
    {
        return CustomerProfile::query()->forceCreate([
            'user_id' => $this->person($name)->id, 'customer_number' => 'C-' . Str::upper(Str::random(10)), 'profile_status' => 'complete',
        ]);
    }

    private function order(CustomerProfile $profile, string $status = 'pending', string $paid = 'paid'): Order
    {
        $order = Order::query()->forceCreate([
            'order_id' => 'PN-PANEL-' . Str::upper(Str::random(8)), 'reference_id' => 'CHK-' . Str::upper(Str::random(10)),
            'customer_profile_id' => $profile->id, 'currency_code' => 'INR', 'subtotal' => 740, 'discount_amount' => 0, 'tax_amount' => 0,
            'shipping_amount' => 0, 'total_amount' => 740, 'status' => $status, 'fulfillment_status' => $status, 'payment_status' => $paid,
            'payment_method' => 'cashfree', 'placed_at' => now(),
        ]);
        Payment::query()->forceCreate([
            'payment_id' => 'PAY-' . Str::upper(Str::random(12)), 'reference_id' => 'REF-' . Str::upper(Str::random(12)),
            'payable_type' => Order::class, 'payable_id' => $order->id, 'customer_profile_id' => $profile->id,
            'gateway_name' => 'cashfree', 'gateway_reference' => $order->order_id . '-1', 'currency_code' => 'INR',
            'amount' => 740, 'net_amount' => 740, 'status' => $paid, 'payment_context' => 'store_order',
        ]);

        return $order;
    }

    public function test_new_pages_need_an_admin_and_carry_browser_protections(): void
    {
        $pages = ['dashboard', 'payments.index', 'payments.export', 'customers.index', 'enquiries.index', 'support.index', 'newsletter.index',
            'newsletter.export', 'account.edit', 'contact-details.edit', 'search'];

        foreach ($pages as $page) {
            $this->get(route("admin.{$page}"))->assertRedirect(route('admin.login'));
        }

        $visitor = $this->customer()->user;
        foreach ($pages as $page) {
            $this->assertNotSame(200, $this->actingAs($visitor)->get(route("admin.{$page}"))->getStatusCode(), $page);
        }

        foreach ($pages as $page) {
            $this->actingAs($this->admin)->get(route("admin.{$page}"))->assertOk()
                ->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff');
        }
    }

    public function test_login_stops_after_five_wrong_passwords(): void
    {
        foreach (range(1, 5) as $try) {
            $this->post(route('admin.login'), ['email' => $this->admin->email, 'password' => 'wrong']);
        }

        $this->post(route('admin.login'), ['email' => $this->admin->email, 'password' => 'Old-pass-12345'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->travel(61)->seconds();
        $this->post(route('admin.login'), ['email' => $this->admin->email, 'password' => 'Old-pass-12345'])->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($this->admin);
    }

    public function test_payments_customers_and_search_show_the_same_order(): void
    {
        $profile = $this->customer('=Lakshmi Panel');
        $order = $this->order($profile);

        $this->actingAs($this->admin)->get(route('admin.payments.index', ['search' => $order->order_id]))->assertOk()->assertSee($order->order_id)->assertSee('740');
        $this->get(route('admin.payments.index', ['search' => $order->order_id, 'state' => 'refunded']))->assertOk()->assertDontSee('=Lakshmi Panel');

        $csv = $this->get(route('admin.payments.export', ['search' => $order->order_id]))->assertOk()->streamedContent();
        $this->assertStringContainsString($order->order_id, $csv);
        $this->assertStringNotContainsString(',=Lakshmi', $csv);
        $this->assertStringNotContainsString('"=Lakshmi', $csv);

        $this->get(route('admin.customers.index', ['search' => $profile->customer_number]))->assertOk()->assertSee('=Lakshmi Panel');
        $this->get(route('admin.customers.show', $profile->user_id))->assertOk()->assertSee($order->order_id);
        $this->get(route('admin.customers.show', $this->admin))->assertNotFound();

        $this->getJson(route('admin.search', ['q' => $order->order_id]))->assertOk()->assertJsonPath('results.0.title', $order->order_id);
        $this->getJson(route('admin.search', ['q' => 'x']))->assertOk()->assertExactJson(['results' => []]);
    }

    public function test_an_enquiry_can_be_followed_up_and_deleted(): void
    {
        $enquiry = ContactEnquiry::query()->forceCreate(['name' => 'Ravi <b>', 'email' => 'ravi@example.test', 'message' => 'Please call me']);

        $this->actingAs($this->admin)->get(route('admin.enquiries.show', $enquiry))->assertOk()->assertSee('Please call me')->assertDontSee('Ravi <b>', false);
        $this->put(route('admin.enquiries.update', $enquiry), ['status' => 'responded', 'admin_notes' => 'Called'])->assertSessionHasNoErrors();
        $this->assertSame($this->admin->id, (int) $enquiry->fresh()->responded_by);
        $this->put(route('admin.enquiries.update', $enquiry), ['status' => 'anything'])->assertSessionHasErrors('status');
        $this->delete(route('admin.enquiries.destroy', $enquiry))->assertRedirect(route('admin.enquiries.index'));
        $this->assertNull(ContactEnquiry::query()->find($enquiry->id));
    }

    public function test_support_replies_reach_the_customer_and_private_notes_do_not(): void
    {
        $profile = $this->customer();
        $ticket = SupportTicket::query()->forceCreate([
            'ticket_id' => 'TKT-' . Str::upper(Str::random(8)), 'customer_profile_id' => $profile->id, 'subject' => 'Where is my order', 'description' => 'Not here yet', 'status' => 'open',
        ]);
        $told = fn () => Notification::query()->where('user_id', $profile->user_id)->count();

        $this->actingAs($this->admin)->get(route('admin.support.show', $ticket))->assertOk()->assertSee('Not here yet');
        $this->post(route('admin.support.reply', $ticket), ['message' => 'Check stock first', 'status' => 'open', 'is_internal' => 1])->assertSessionHasNoErrors();
        $this->assertSame(0, $told());
        $this->post(route('admin.support.reply', $ticket), ['message' => 'It arrives tomorrow', 'status' => 'resolved'])->assertSessionHasNoErrors();
        $this->assertSame(1, $told());

        $ticket->refresh();
        $this->assertSame('resolved', $ticket->status);
        $this->assertNotNull($ticket->first_response_at);
        $this->assertSame([true, false], $ticket->messages()->get()->map(fn ($m) => (bool) $m->is_internal)->all());
        $this->post(route('admin.support.reply', $ticket), [])->assertSessionHasErrors('message');
    }

    public function test_the_usual_support_choices_are_added_once(): void
    {
        $this->actingAs($this->admin)->post(route('admin.support.options'))->assertRedirect(route('admin.support.index'));
        $before = [SupportCategory::query()->count(), SupportPriority::query()->count()];
        $this->post(route('admin.support.options'));
        $this->assertSame($before, [SupportCategory::query()->count(), SupportPriority::query()->count()]);
        $this->assertTrue(SupportCategory::query()->where('active', true)->exists());
    }

    public function test_contact_details_and_newsletter(): void
    {
        $this->actingAs($this->admin)->put(route('admin.contact-details.update'), ['phone' => 'call me', 'email' => 'help@example.test'])->assertSessionHasErrors('phone');
        $this->put(route('admin.contact-details.update'), ['phone' => '+91 98765 43210', 'email' => 'help@example.test'])->assertSessionHasNoErrors();
        $this->assertSame('+91 98765 43210', SystemSetting::query()->where('key', 'phone')->value('value'));

        $reader = NewsletterSubscriber::query()->forceCreate(['email' => 'reader-' . Str::lower(Str::random(6)) . '@example.test']);
        $this->get(route('admin.newsletter.index', ['search' => $reader->email]))->assertOk()->assertSee($reader->email);
        $this->delete(route('admin.newsletter.destroy', $reader))->assertRedirect();
        $this->assertNull(NewsletterSubscriber::query()->find($reader->id));
    }

    public function test_an_admin_can_change_their_password(): void
    {
        $new = ['password' => 'New-pass-67890', 'password_confirmation' => 'New-pass-67890'];

        $this->actingAs($this->admin)->put(route('admin.account.password'), ['current_password' => 'nope'] + $new)->assertSessionHasErrors('current_password');
        $this->put(route('admin.account.password'), ['current_password' => 'Old-pass-12345'] + $new)->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('New-pass-67890', $this->admin->fresh()->password));
    }

    public function test_an_archived_pooja_comes_back_hidden(): void
    {
        $pooja = Pooja::query()->forceCreate(['pooja_code' => 'PJ-' . Str::random(8), 'name' => 'Panel Homam', 'slug' => 'panel-' . Str::lower(Str::random(8)), 'is_active' => true]);

        $this->actingAs($this->admin)->delete(route('admin.poojas.destroy', $pooja))->assertRedirect();
        $this->assertSoftDeleted($pooja);
        $this->get(route('admin.poojas.index', ['status' => 'archived', 'search' => 'Panel Homam']))->assertOk()->assertSee('Panel Homam');
        $this->patch(route('admin.poojas.restore', $pooja->id))->assertRedirect();
        $this->assertNull($pooja->fresh()->deleted_at);
        $this->assertFalse((bool) $pooja->fresh()->is_active);
    }

    public function test_an_order_can_be_sent_with_only_a_courier_name(): void
    {
        $order = $this->order($this->customer(), 'processing');
        $order->addresses()->forceCreate(['order_id' => $order->id, 'address_type' => 'shipping', 'name' => 'Lakshmi', 'address_line_1' => '1 Temple Street', 'city' => 'Hyderabad', 'state' => 'Telangana', 'postal_code' => '500001']);

        $this->actingAs($this->admin)->post(route('admin.orders.dispatch', $order), ['tracking_number' => 'EA1'])->assertSessionHasErrors('carrier_name');
        $this->post(route('admin.orders.dispatch', $order), ['carrier_name' => 'India Post', 'tracking_number' => 'EA1'])->assertSessionHasNoErrors();
        $this->assertSame('dispatched', $order->fresh()->fulfillment_status);
        $this->post(route('admin.orders.status', $order), ['status' => 'delivered', 'notes' => 'Handed over'])->assertSessionHasNoErrors();
        $this->assertSame('delivered', $order->fresh()->fulfillment_status);
    }
}
