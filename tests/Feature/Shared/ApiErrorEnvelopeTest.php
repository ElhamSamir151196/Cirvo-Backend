<?php

use App\Shared\Exceptions\BusinessException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::middleware('api')->prefix('api/v1/_test')->group(function () {
        Route::post('validate', fn (Request $request) => $request->validate(['phone' => ['required']]));
        Route::get('business', fn () => throw new class('Phone already registered.') extends BusinessException
        {
            protected string $errorCode = 'phone_taken';

            protected int $status = 409;
        });
        Route::get('crash', fn () => throw new RuntimeException('boom'));
    });
});

it('returns a translated not_found envelope for unknown endpoints', function () {
    $this->getJson('/api/v1/does-not-exist', ['Accept-Language' => 'ar'])
        ->assertNotFound()
        ->assertExactJson([
            'success' => false,
            'message' => 'العنصر المطلوب غير موجود.',
            'code' => 'not_found',
        ]);
});

it('returns field errors with the validation_error code', function () {
    $this->postJson('/api/v1/_test/validate')
        ->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonPath('code', 'validation_error')
        ->assertJsonStructure(['errors' => ['phone']]);
});

it('renders business exceptions with their own code and status', function () {
    $this->getJson('/api/v1/_test/business')
        ->assertStatus(409)
        ->assertJsonPath('code', 'phone_taken')
        ->assertJsonPath('message', 'Phone already registered.');
});

it('hides internal error details when debug is off', function () {
    config(['app.debug' => false]);

    $this->getJson('/api/v1/_test/crash')
        ->assertStatus(500)
        ->assertJsonPath('code', 'server_error')
        ->assertJsonPath('message', __('api.errors.server'));
});

it('returns 405 envelope for a wrong HTTP method', function () {
    $this->deleteJson('/api/v1/health')
        ->assertStatus(405)
        ->assertJsonPath('code', 'method_not_allowed');
});
