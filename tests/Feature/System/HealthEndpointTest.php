<?php

it('returns the standard success envelope', function () {
    $this->getJson('/api/v1/health')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', null)
        ->assertJsonPath('data.status', 'ok')
        ->assertJsonPath('data.version', config('app.api_version'))
        ->assertJsonStructure(['success', 'message', 'data' => ['status', 'app', 'version', 'locale', 'time']]);
});

it('answers in Arabic when the client asks for it', function () {
    $this->getJson('/api/v1/health', ['Accept-Language' => 'ar'])
        ->assertOk()
        ->assertHeader('Content-Language', 'ar')
        ->assertJsonPath('data.locale', 'ar');
});

it('falls back to English for unsupported languages', function () {
    $this->getJson('/api/v1/health', ['Accept-Language' => 'fr'])
        ->assertHeader('Content-Language', 'en');
});

it('returns JSON even when the client does not send Accept: application/json', function () {
    $this->get('/api/v1/health')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/json');
});
