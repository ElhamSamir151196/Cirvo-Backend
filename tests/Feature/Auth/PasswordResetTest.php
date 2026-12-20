<?php

use App\Models\User;
use App\Modules\Auth\Models\OtpCode;
use App\Modules\Organization\Models\Organization;
use App\Shared\Integrations\Sms\Jobs\SendSmsJob;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    $this->user = memberOf(Organization::factory()->create(), attributes: ['phone' => '+201001234567']);
});

/** Reads the code from the SMS that was queued (the API never returns it). */
function sentCode(): string
{
    $job = collect(Queue::pushed(SendSmsJob::class))->last();
    preg_match('/\b(\d{4})\b/', $job->message->text, $matches);

    return $matches[1];
}

function resetPayload(string $code, array $overrides = []): array
{
    return array_merge([
        'phone' => '01001234567',
        'code' => $code,
        'password' => 'brand-new-pass',
        'password_confirmation' => 'brand-new-pass',
    ], $overrides);
}

it('sends a 4-digit code by SMS and returns a resend countdown', function () {
    $this->postJson('/api/v1/auth/password/forgot', ['phone' => '01001234567'])
        ->assertOk()
        ->assertJsonPath('data.resend_in', 60);

    Queue::assertPushed(SendSmsJob::class, fn (SendSmsJob $job) => $job->message->to === '+201001234567'
        && preg_match('/\b\d{4}\b/', $job->message->text) === 1);

    $otp = OtpCode::query()->sole();
    expect($otp->code_hash)->not->toBe(sentCode()); // stored hashed, never in plain text
});

it('answers the same for unknown phones and sends nothing', function () {
    $known = $this->postJson('/api/v1/auth/password/forgot', ['phone' => '01001234567']);
    $unknown = $this->postJson('/api/v1/auth/password/forgot', ['phone' => '01009999999']);

    expect($unknown->status())->toBe($known->status())
        ->and($unknown->json('message'))->toBe($known->json('message'))
        ->and($unknown->json('data'))->toBe($known->json('data'));
    Queue::assertPushed(SendSmsJob::class, 1);
});

it('enforces a resend cooldown', function () {
    $this->postJson('/api/v1/auth/password/forgot', ['phone' => '01001234567']);
    $this->travel(20)->seconds();

    $this->postJson('/api/v1/auth/password/forgot', ['phone' => '01001234567'])
        ->assertOk()
        ->assertJsonPath('data.resend_in', fn (int $s) => $s > 0 && $s <= 40);

    Queue::assertPushed(SendSmsJob::class, 1);
});

it('resets the password, signs out every device and notifies the owner', function () {
    $this->user->createToken('Old laptop');
    $this->postJson('/api/v1/auth/password/forgot', ['phone' => '01001234567']);

    $this->postJson('/api/v1/auth/password/reset', resetPayload(sentCode()))
        ->assertOk()
        ->assertJsonPath('success', true);

    $user = $this->user->fresh();
    expect(Hash::check('brand-new-pass', $user->password))->toBeTrue()
        ->and($user->tokens()->count())->toBe(0);

    Queue::assertPushed(SendSmsJob::class, fn (SendSmsJob $job) => str_contains($job->message->text, 'password was just changed'));

    $this->postJson('/api/v1/auth/login', ['phone' => '01001234567', 'password' => 'brand-new-pass'])->assertOk();
});

it('can keep other sessions when asked', function () {
    $this->user->createToken('Laptop');
    $this->postJson('/api/v1/auth/password/forgot', ['phone' => '01001234567']);

    $this->postJson('/api/v1/auth/password/reset', resetPayload(sentCode(), ['revoke_other_sessions' => false]))->assertOk();

    expect($this->user->tokens()->count())->toBe(1);
});

it('rejects a wrong code without changing the password', function () {
    $this->postJson('/api/v1/auth/password/forgot', ['phone' => '01001234567']);
    $wrong = sentCode() === '0000' ? '1111' : '0000';

    $this->postJson('/api/v1/auth/password/reset', resetPayload($wrong))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'invalid_otp');

    expect(Hash::check('password', $this->user->fresh()->password))->toBeTrue();
});

it('makes a code single-use', function () {
    $this->postJson('/api/v1/auth/password/forgot', ['phone' => '01001234567']);
    $code = sentCode();

    $this->postJson('/api/v1/auth/password/reset', resetPayload($code))->assertOk();
    $this->postJson('/api/v1/auth/password/reset', resetPayload($code, ['password' => 'another-pass', 'password_confirmation' => 'another-pass']))
        ->assertJsonPath('code', 'invalid_otp');
});

it('expires codes', function () {
    $this->postJson('/api/v1/auth/password/forgot', ['phone' => '01001234567']);
    $code = sentCode();
    $this->travel(11)->minutes();

    $this->postJson('/api/v1/auth/password/reset', resetPayload($code))->assertJsonPath('code', 'invalid_otp');
});

it('burns a code after too many wrong guesses', function () {
    $this->postJson('/api/v1/auth/password/forgot', ['phone' => '01001234567']);
    $code = sentCode();
    $wrong = $code === '0000' ? '1111' : '0000';

    foreach (range(1, 5) as $ignored) {
        $this->postJson('/api/v1/auth/password/reset', resetPayload($wrong))->assertJsonPath('code', 'invalid_otp');
    }

    $this->postJson('/api/v1/auth/password/reset', resetPayload($code))->assertJsonPath('code', 'invalid_otp');
    expect(Hash::check('password', $this->user->fresh()->password))->toBeTrue();
});

it('invalidates the previous code when a new one is requested', function () {
    $this->postJson('/api/v1/auth/password/forgot', ['phone' => '01001234567']);
    $first = sentCode();
    $this->travel(61)->seconds();
    $this->postJson('/api/v1/auth/password/forgot', ['phone' => '01001234567']);
    $second = sentCode();

    if ($first !== $second) {
        $this->postJson('/api/v1/auth/password/reset', resetPayload($first))->assertJsonPath('code', 'invalid_otp');
    }
    $this->postJson('/api/v1/auth/password/reset', resetPayload($second))->assertOk();
});

it('gives an unknown phone the same error as a wrong code', function () {
    $this->postJson('/api/v1/auth/password/reset', resetPayload('1234', ['phone' => '01009999999']))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'invalid_otp');

    expect(User::query()->where('phone', '+201009999999')->exists())->toBeFalse();
});

it('sends the SMS in the user\'s language', function () {
    $this->user->forceFill(['locale' => 'ar'])->save();

    $this->postJson('/api/v1/auth/password/forgot', ['phone' => '01001234567']);

    Queue::assertPushed(SendSmsJob::class, fn (SendSmsJob $job) => str_contains($job->message->text, 'رمز')
        && $job->message->isUnicode());
});

it('uses the fixed test code in OTP test mode', function () {
    config(['auth.otp.test_mode' => true, 'auth.otp.test_code' => '1234']);

    $this->postJson('/api/v1/auth/password/forgot', ['phone' => '01001234567'])->assertOk();

    expect(sentCode())->toBe('1234');
    $this->postJson('/api/v1/auth/password/reset', resetPayload('1234'))->assertOk();
    expect(Hash::check('brand-new-pass', $this->user->fresh()->password))->toBeTrue();
});

it('limits OTP test mode to the listed phones', function () {
    config(['auth.otp.test_mode' => true, 'auth.otp.test_code' => '1234', 'auth.otp.test_phones' => ['+201009999999']]);
    Log::spy();

    $this->postJson('/api/v1/auth/password/forgot', ['phone' => '01001234567'])->assertOk();

    Log::shouldNotHaveReceived('warning');
    expect(sentCode())->toMatch('/^\d{4}$/');
});

it('ignores a test code with the wrong length and sends a random one', function () {
    config(['auth.otp.test_mode' => true, 'auth.otp.test_code' => '12']);
    Log::spy();

    $this->postJson('/api/v1/auth/password/forgot', ['phone' => '01001234567'])->assertOk();

    Log::shouldHaveReceived('error')->once();
    Log::shouldNotHaveReceived('warning');
    expect(sentCode())->toMatch('/^\d{4}$/');
});
