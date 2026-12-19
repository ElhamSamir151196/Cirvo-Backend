<?php

use App\Models\User;
use App\Modules\Contact\Mail\ContactMessageMail;
use App\Modules\Contact\Models\ContactMessage;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Mail::fake();
    RateLimiter::clear('contact-minute:127.0.0.1');
    RateLimiter::clear('contact-hour:127.0.0.1');
    config(['contact.notify' => ['sales@cirvo.test']]);
});

function contactPayload(array $overrides = []): array
{
    return [
        'name' => 'Mona Adel',
        'organization' => 'Masar Bootcamp',
        'email' => 'Mona@Example.com',
        'phone' => '01001234567',
        'team_size' => '16-50',
        'message' => 'We would like a live demo for our mentors next week.',
        ...$overrides,
    ];
}

it('stores a contact message and emails the sales inbox', function () {
    $this->postJson('/api/v1/contact', contactPayload())
        ->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data', null);

    $message = ContactMessage::query()->sole();
    expect($message->email)->toBe('mona@example.com')
        ->and($message->phone)->toBe('+201001234567')
        ->and($message->team_size->value)->toBe('16-50')
        ->and($message->status->value)->toBe('new')
        ->and($message->locale)->toBe('en');

    Mail::assertQueued(ContactMessageMail::class, fn (ContactMessageMail $mail) => $mail->hasTo('sales@cirvo.test')
        && $mail->hasReplyTo('mona@example.com')
        && $mail->contact->is($message));
});

it('accepts a message without phone or organization', function () {
    $this->postJson('/api/v1/contact', contactPayload(['phone' => null, 'organization' => '']))->assertCreated();

    expect(ContactMessage::query()->sole())
        ->phone->toBeNull()
        ->organization->toBeNull();
});

it('only stores the message when no inbox is set', function () {
    config(['contact.notify' => []]);

    $this->postJson('/api/v1/contact', contactPayload())->assertCreated();

    expect(ContactMessage::query()->count())->toBe(1);
    Mail::assertNothingQueued();
});

it('validates the form', function () {
    $this->postJson('/api/v1/contact', contactPayload([
        'name' => '',
        'email' => 'not-an-email',
        'phone' => '123',
        'team_size' => '9000',
        'message' => 'short',
    ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'email', 'phone', 'team_size', 'message']);

    expect(ContactMessage::query()->count())->toBe(0);
});

it('answers in Arabic', function () {
    $this->withHeader('Accept-Language', 'ar')
        ->postJson('/api/v1/contact', contactPayload())
        ->assertCreated()
        ->assertJsonPath('message', __('api.contact.sent', [], 'ar'));

    expect(ContactMessage::query()->sole()->locale)->toBe('ar');
});

it('drops honeypot submissions without telling the bot', function () {
    $this->postJson('/api/v1/contact', contactPayload(['website' => 'https://spam.example']))->assertCreated();

    expect(ContactMessage::query()->count())->toBe(0);
    Mail::assertNothingQueued();
});

it('limits how often one address can send', function () {
    foreach (range(1, 3) as $ignored) {
        $this->postJson('/api/v1/contact', contactPayload())->assertCreated();
    }

    $this->postJson('/api/v1/contact', contactPayload())->assertTooManyRequests();
    expect(ContactMessage::query()->count())->toBe(3);
});

it('lets the platform operator read and handle messages', function () {
    $this->postJson('/api/v1/contact', contactPayload())->assertCreated();
    $this->postJson('/api/v1/contact', contactPayload(['name' => 'Omar Haddad', 'organization' => 'Orbit Labs', 'email' => 'omar@example.com']))->assertCreated();
    $message = ContactMessage::query()->where('name', 'Mona Adel')->sole();

    $operator = User::factory()->create();
    $operator->forceFill(['is_super_admin' => true])->save();
    Sanctum::actingAs($operator);

    $this->getJson('/api/v1/platform/contact-messages?filter[search]=orbit')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.organization', 'Orbit Labs')
        ->assertJsonPath('meta.pagination.total', 1);

    $this->getJson("/api/v1/platform/contact-messages/{$message->id}")
        ->assertOk()
        ->assertJsonPath('data.message', 'We would like a live demo for our mentors next week.');

    $this->postJson("/api/v1/platform/contact-messages/{$message->id}/handle")
        ->assertOk()
        ->assertJsonPath('data.status', 'handled')
        ->assertJsonPath('data.handled_by.id', $operator->id);

    $this->getJson('/api/v1/platform/contact-messages?filter[status]=new')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Omar Haddad');
});

it('keeps the inbox away from everyone else', function () {
    $this->getJson('/api/v1/platform/contact-messages')->assertUnauthorized();

    Sanctum::actingAs(User::factory()->create());
    $this->getJson('/api/v1/platform/contact-messages')->assertForbidden();
});
