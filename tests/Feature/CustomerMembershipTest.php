<?php

use App\Models\customer;
use App\Models\CustomerMembership;
use App\Models\User;
use App\Notifications\MembershipEmailVerificationCode;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

test('homepage separates member login and registration with modal switching links', function () {
    $this->get(route('index'))
        ->assertOk()
        ->assertSee('data-membership-mode="login"', false)
        ->assertSee('data-membership-mode="register"', false)
        ->assertSee('Belum menjadi member?')
        ->assertSee('Sudah menjadi member?')
        ->assertSee('Member login')
        ->assertSee('Become a member');
});

test('members must verify their email before registration is completed', function () {
    Notification::fake();

    $response = $this->post(route('membership.register'), [
        'name' => 'Member Customer',
        'email' => 'Member@Example.com',
        'phone' => '08123456789',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertRedirect(route('index'))
        ->assertSessionHas('membershipPendingEmail', 'member@example.com');
    $this->assertDatabaseCount('customer_memberships', 0);
    $this->assertDatabaseCount('customers', 0);

    $pending = DB::table('membership_registration_verifications')
        ->where('email', 'member@example.com')
        ->first();
    expect(Hash::check('password', $pending->password))->toBeTrue();

    $code = null;
    Notification::assertSentOnDemand(
        MembershipEmailVerificationCode::class,
        function (MembershipEmailVerificationCode $notification, array $channels, object $notifiable) use (&$code): bool {
            $code = $notification->code;

            return array_key_exists('member@example.com', (array) $notifiable->routes['mail']);
        }
    );

    $this->post(route('membership.verify-email'), [
        'email' => 'MEMBER@EXAMPLE.COM',
        'code' => $code,
    ])->assertRedirect(route('members.index'));

    $membership = CustomerMembership::query()->firstOrFail();

    $this->assertAuthenticatedAs($membership, 'member');
    $this->assertGuest('web');
    expect($membership->email_verified_at)->not->toBeNull();
    $customer = customer::query()->findOrFail($membership->customer_id);
    $this->assertDatabaseHas('customers', [
        'id' => $customer->id,
        'name' => 'Member Customer',
        'email' => 'member@example.com',
        'telp' => '08123456789',
    ]);
    $this->assertDatabaseHas('customer_memberships', [
        'name' => 'Member Customer',
        'email' => 'member@example.com',
        'phone' => '08123456789',
        'customer_id' => $customer->id,
    ]);
    expect(Hash::check('password', $membership->password))->toBeTrue();
});

test('member registration links the latest customer with the same phone number', function () {
    Notification::fake();

    $olderCustomer = customer::query()->create([
        'name' => 'Older Customer',
        'telp' => '08123456789',
    ]);
    $latestCustomer = customer::query()->create([
        'name' => 'Latest Customer',
        'telp' => '08123456789',
    ]);

    $this->post(route('membership.register'), [
        'name' => 'Member Customer',
        'email' => 'member@example.com',
        'phone' => '08123456789',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])
        ->assertRedirect(route('index'));

    $code = null;
    Notification::assertSentOnDemand(
        MembershipEmailVerificationCode::class,
        function (MembershipEmailVerificationCode $notification, array $channels, object $notifiable) use (&$code): bool {
            $code = $notification->code;

            return array_key_exists('member@example.com', (array) $notifiable->routes['mail']);
        }
    );

    $this->post(route('membership.verify-email'), [
        'email' => 'member@example.com',
        'code' => $code,
    ])->assertRedirect(route('members.index'));

    $membership = CustomerMembership::query()->firstOrFail();

    $this->assertDatabaseHas('customer_memberships', [
        'id' => $membership->id,
        'customer_id' => $latestCustomer->id,
    ]);
    expect($membership->customer->is($latestCustomer))->toBeTrue();
    expect($membership->customer_id)->not->toBe($olderCustomer->id);
});

test('email verification rejects incorrect codes after five attempts', function () {
    Notification::fake();

    $this->post(route('membership.register'), [
        'name' => 'Member Customer',
        'email' => 'member@example.com',
        'phone' => '08123456789',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertRedirect(route('index'));

    $code = null;
    Notification::assertSentOnDemand(
        MembershipEmailVerificationCode::class,
        function (MembershipEmailVerificationCode $notification, array $channels, object $notifiable) use (&$code): bool {
            $code = $notification->code;

            return array_key_exists('member@example.com', (array) $notifiable->routes['mail']);
        }
    );

    foreach (range(1, 5) as $attempt) {
        $this->post(route('membership.verify-email'), [
            'email' => 'member@example.com',
            'code' => $code === '999999' ? '000000' : '999999',
        ])->assertSessionHasErrors('code', null, 'membershipVerification');
    }

    $this->assertDatabaseHas('membership_registration_verifications', [
        'email' => 'member@example.com',
        'attempts' => 5,
    ]);

    $this->post(route('membership.verify-email'), [
        'email' => 'member@example.com',
        'code' => $code,
    ])->assertSessionHasErrors('code', null, 'membershipVerification');

    $this->assertDatabaseCount('customer_memberships', 0);
});

test('email verification codes expire after five minutes', function () {
    Notification::fake();

    $this->post(route('membership.register'), [
        'name' => 'Member Customer',
        'email' => 'member@example.com',
        'phone' => '08123456789',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertRedirect(route('index'));

    $code = null;
    Notification::assertSentOnDemand(
        MembershipEmailVerificationCode::class,
        function (MembershipEmailVerificationCode $notification, array $channels, object $notifiable) use (&$code): bool {
            $code = $notification->code;

            return array_key_exists('member@example.com', (array) $notifiable->routes['mail']);
        }
    );

    $this->travel(6)->minutes();

    $this->post(route('membership.verify-email'), [
        'email' => 'member@example.com',
        'code' => $code,
    ])->assertSessionHasErrors('code', null, 'membershipVerification');

    $this->assertDatabaseCount('customer_memberships', 0);
});

test('pending registrations can resend a code after the cooldown', function () {
    Notification::fake();

    $this->post(route('membership.register'), [
        'name' => 'Member Customer',
        'email' => 'member@example.com',
        'phone' => '08123456789',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertRedirect(route('index'));

    Notification::assertSentOnDemandTimes(MembershipEmailVerificationCode::class, 1);

    $this->post(route('membership.resend-verification'), [
        'email' => 'member@example.com',
    ])->assertRedirect(route('index'));

    $this->assertDatabaseHas('membership_registration_verifications', [
        'email' => 'member@example.com',
        'send_count' => 1,
    ]);

    $this->travel(61)->seconds();

    $this->post(route('membership.resend-verification'), [
        'email' => 'member@example.com',
    ])->assertRedirect(route('index'));

    Notification::assertSentOnDemandTimes(MembershipEmailVerificationCode::class, 2);
    $this->assertDatabaseHas('membership_registration_verifications', [
        'email' => 'member@example.com',
        'send_count' => 2,
    ]);

    $code = null;
    Notification::assertSentOnDemand(
        MembershipEmailVerificationCode::class,
        function (MembershipEmailVerificationCode $notification, array $channels, object $notifiable) use (&$code): bool {
            $code = $notification->code;

            return array_key_exists('member@example.com', (array) $notifiable->routes['mail']);
        }
    );

    $this->post(route('membership.verify-email'), [
        'email' => 'member@example.com',
        'code' => $code,
    ])->assertRedirect(route('members.index'));

    $this->assertDatabaseCount('customer_memberships', 1);
});

test('members can log in with their email and password', function () {
    $membership = CustomerMembership::create([
        'email' => 'member@example.com',
        'phone' => '08123456789',
        'password' => 'password',
    ]);

    $this->post(route('membership.login'), [
        'email' => 'MEMBER@EXAMPLE.COM',
        'password' => 'password',
    ])
        ->assertRedirect(route('index'));

    $this->assertAuthenticatedAs($membership, 'member');
    $this->assertGuest('web');
});

test('members cannot log in with an incorrect password', function () {
    CustomerMembership::create([
        'email' => 'member@example.com',
        'phone' => '08123456789',
        'password' => 'password',
    ]);

    $this->post(route('membership.login'), [
        'email' => 'member@example.com',
        'password' => 'incorrect',
    ])
        ->assertSessionHasErrors('email', null, 'membershipLogin');

    $this->assertGuest('member');
    $this->assertGuest('web');
});

test('registration rejects an email already used by another member', function () {
    CustomerMembership::create([
        'email' => 'member@example.com',
        'phone' => '08123456789',
        'password' => 'password',
    ]);

    $this->post(route('membership.register'), [
        'name' => 'Another Member',
        'email' => 'MEMBER@EXAMPLE.COM',
        'phone' => '08987654321',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])
        ->assertSessionHasErrors('email', null, 'membershipRegistration');

    $this->assertDatabaseCount('customer_memberships', 1);
    $this->assertGuest('member');
});

test('registration requires member account details', function () {
    $this->post(route('membership.register'), [])
        ->assertSessionHasErrors(['name', 'email', 'phone', 'password'], null, 'membershipRegistration');

    $this->assertDatabaseCount('customer_memberships', 0);
});

test('registration rejects passwords shorter than eight characters', function () {
    $this->post(route('membership.register'), [
        'name' => 'Member Customer',
        'email' => 'member@example.com',
        'phone' => '08123456789',
        'password' => 'short77',
        'password_confirmation' => 'short77',
    ])->assertSessionHasErrors('password', null, 'membershipRegistration');

    $this->assertDatabaseCount('membership_registration_verifications', 0);
});

test('member accounts cannot access staff-only routes', function () {
    $membership = CustomerMembership::create([
        'email' => 'member@example.com',
        'phone' => '08123456789',
        'password' => 'password',
    ]);

    Auth::guard('member')->login($membership);

    $this->get('/store')
        ->assertRedirect(route('login'));

    $this->assertGuest('web');
});

test('member logout does not log out a staff account', function () {
    $staff = User::factory()->create();
    $membership = CustomerMembership::create([
        'email' => 'member@example.com',
        'phone' => '08123456789',
        'password' => 'password',
    ]);

    $this->actingAs($staff, 'web');
    Auth::guard('member')->login($membership);

    $this->post(route('membership.logout'))
        ->assertRedirect(route('index'));

    $this->assertGuest('member');
    $this->assertAuthenticatedAs($staff, 'web');
});

test('every message about the code points at the spam folder', function () {
    Notification::fake();

    $this->post(route('membership.register'), [
        'name' => 'Member Customer',
        'email' => 'spam-check@example.com',
        'phone' => '08123456780',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertSessionHas('membershipVerificationStatus', fn (string $pesan): bool => str_contains($pesan, 'Spam'));

    $this->travel(61)->seconds();

    $this->post(route('membership.resend-verification'), ['email' => 'spam-check@example.com'])
        ->assertSessionHas('membershipVerificationStatus', fn (string $pesan): bool => str_contains($pesan, 'Spam'));
});
