<?php

namespace Tests\Feature;

use App\Mail\RegistrationConfirmation;
use App\Models\Registration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use RuntimeException;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function formData(array $overrides = []): array
    {
        return array_merge([
            'full_name' => 'Haning Galih Rani Kumbara',
            'email' => 'Haning.Kumbara@ciputra.ac.id',
            'password' => 'secret-pass-123',
            'password_confirmation' => 'secret-pass-123',
            'birthdate' => '2005-10-07',
            'ticket_category' => 'tribune',
            'quantity' => 2,
        ], $overrides);
    }

    private function makeRegistration(): Registration
    {
        return Registration::create([
            'booking_code' => 'NSL-TEST01',
            'full_name' => 'Haning Galih Rani Kumbara',
            'email' => 'haning.kumbara@ciputra.ac.id',
            'birthdate' => '2005-10-07',
            'event' => config('concert.name'),
            'ticket_category' => 'tribune',
            'quantity' => 2,
            'total_price' => 1000000,
        ]);
    }

    public function test_the_registration_form_is_shown(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee(config('concert.name'))
            ->assertSee('Get your tickets')
            ->assertSee('Full name')
            ->assertSee('Email')
            ->assertSee('Confirm password')
            ->assertSee('Birthdate')
            ->assertSee('Register');
    }

    public function test_a_registration_is_saved_and_the_details_are_emailed_to_the_address_in_the_form(): void
    {
        Mail::fake();

        $this->post('/register', $this->formData())
            ->assertRedirect(route('registration.sent'));

        $registration = Registration::firstOrFail();

        $this->assertSame('haning.kumbara@ciputra.ac.id', $registration->email);
        $this->assertSame(2, $registration->quantity);
        $this->assertSame(1000000, $registration->total_price);
        $this->assertStringStartsWith('NSL-', $registration->booking_code);
        $this->assertNull($registration->confirmed_at);
        $this->assertNull($registration->auth_user_id);

        Mail::assertSent(RegistrationConfirmation::class, function (RegistrationConfirmation $mail) {
            return $mail->hasTo('haning.kumbara@ciputra.ac.id');
        });
    }

    public function test_the_email_contains_the_form_details_and_a_confirmation_link(): void
    {
        $registration = $this->makeRegistration();

        $mail = new RegistrationConfirmation($registration);

        $mail->assertSeeInHtml('Haning Galih Rani Kumbara');
        $mail->assertSeeInHtml('haning.kumbara@ciputra.ac.id');
        $mail->assertSeeInHtml('October 7, 2005');
        $mail->assertSeeInHtml('NSL-TEST01');
        $mail->assertSeeInHtml('Rp 1.000.000');
        $mail->assertSeeInHtml('Confirm My Registration');
        $mail->assertSeeInHtml('/register/confirm/'.$registration->id);
        $mail->assertSeeInHtml('within 7 days');
    }

    public function test_the_same_email_can_register_more_than_once(): void
    {
        Mail::fake();

        $this->post('/register', $this->formData())->assertRedirect(route('registration.sent'));
        $this->post('/register', $this->formData())->assertRedirect(route('registration.sent'));

        $this->assertDatabaseCount('registrations', 2);
        Mail::assertSent(RegistrationConfirmation::class, 2);
    }

    public function test_a_bcc_copy_is_sent_when_configured(): void
    {
        Mail::fake();
        config(['concert.bcc_email' => 'copy@example.com']);

        $this->post('/register', $this->formData());

        Mail::assertSent(RegistrationConfirmation::class, fn ($mail) => $mail->hasBcc('copy@example.com'));
    }

    public function test_the_confirmation_link_confirms_the_registration(): void
    {
        $registration = $this->makeRegistration();

        $url = URL::temporarySignedRoute('registration.confirm', now()->addDays(7), [
            'registration' => $registration->id,
        ]);

        $this->get($url)->assertOk()->assertSee('is confirmed');

        $this->assertNotNull($registration->fresh()->confirmed_at);
    }

    public function test_the_confirmation_link_expires_after_seven_days(): void
    {
        $registration = $this->makeRegistration();

        $url = URL::temporarySignedRoute('registration.confirm', now()->addDays(7), [
            'registration' => $registration->id,
        ]);

        $this->travel(8)->days();

        $this->get($url)->assertForbidden()->assertSee('invalid or has expired');

        $this->assertNull($registration->fresh()->confirmed_at);
    }

    public function test_a_tampered_confirmation_link_is_rejected(): void
    {
        $registration = $this->makeRegistration();

        $this->get('/register/confirm/'.$registration->id.'?signature=fake')->assertForbidden();

        $this->assertNull($registration->fresh()->confirmed_at);
    }

    public function test_invalid_input_is_rejected(): void
    {
        Mail::fake();

        $this->post('/register', $this->formData([
            'email' => 'not-an-email',
            'password_confirmation' => 'something-else',
            'birthdate' => now()->addDay()->toDateString(),
            'ticket_category' => 'backstage',
            'quantity' => 9,
        ]))->assertSessionHasErrors(['email', 'password', 'birthdate', 'ticket_category', 'quantity']);

        $this->assertDatabaseCount('registrations', 0);
        Mail::assertNothingSent();
    }

    public function test_nothing_is_saved_when_the_email_cannot_be_sent(): void
    {
        Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP is down'));

        $this->post('/register', $this->formData())->assertSessionHasErrors('mail');

        $this->assertDatabaseCount('registrations', 0);
    }

    private function enableSupabase(): void
    {
        config([
            'services.supabase.url' => 'https://demo.supabase.co',
            'services.supabase.anon_key' => 'anon',
            'services.supabase.service_role_key' => 'service',
        ]);
    }

    public function test_registering_creates_a_supabase_auth_user_and_links_it(): void
    {
        Mail::fake();
        $this->enableSupabase();
        Http::fake(['*/auth/v1/admin/users' => Http::response(['id' => 'uuid-1'], 200)]);

        $this->post('/register', $this->formData())->assertRedirect(route('registration.sent'));

        $this->assertSame('uuid-1', Registration::firstOrFail()->auth_user_id);
        Http::assertSent(fn ($r) => $r['email'] === 'haning.kumbara@ciputra.ac.id'
            && $r['password'] === 'secret-pass-123'
            && $r['email_confirm'] === true);
    }

    public function test_an_existing_supabase_user_with_the_same_password_is_reused(): void
    {
        Mail::fake();
        $this->enableSupabase();
        Http::fake([
            '*/auth/v1/admin/users' => Http::response(['error_code' => 'email_exists'], 422),
            '*/auth/v1/token*' => Http::response(['user' => ['id' => 'uuid-1']], 200),
        ]);

        $this->post('/register', $this->formData())->assertRedirect(route('registration.sent'));

        $this->assertSame('uuid-1', Registration::firstOrFail()->auth_user_id);
    }

    public function test_an_existing_supabase_user_with_another_password_is_rejected(): void
    {
        Mail::fake();
        $this->enableSupabase();
        Http::fake([
            '*/auth/v1/admin/users' => Http::response(['error_code' => 'email_exists'], 422),
            '*/auth/v1/token*' => Http::response(['error_code' => 'invalid_credentials'], 400),
        ]);

        $this->post('/register', $this->formData())->assertSessionHasErrors('email');

        $this->assertDatabaseCount('registrations', 0);
        Mail::assertNothingSent();
    }

    public function test_the_tickets_page_loads_the_realtime_client_when_configured(): void
    {
        $this->get('/tickets')->assertOk()->assertSee('not configured');

        $this->enableSupabase();

        $this->get('/tickets')->assertOk()->assertSee('postgres_changes', false)->assertSee('demo.supabase.co', false);
    }

    public function test_the_webmailer_can_be_bypassed_without_an_error(): void
    {
        Mail::fake();
        config(['concert.send_email' => false]);

        $this->post('/register', $this->formData())
            ->assertRedirect(route('registration.sent'))
            ->assertSessionHasNoErrors();

        $this->assertTrue(Registration::firstOrFail()->isConfirmed());
        Mail::assertNothingSent();

        $this->followingRedirects()->post('/register', $this->formData())->assertSee('Email delivery is switched off');
    }
}
