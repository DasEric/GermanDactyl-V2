<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\TransientToken;
use Pterodactyl\Exceptions\ApiErrorResponse;
use Pterodactyl\Exceptions\Http\TwoFactorAuthRequiredException;

final class SecurityRestoredTest extends PanelTestCase
{
    public function test_original_api_middleware_and_english_errors_are_restored(): void
    {
        config(['app.locale' => 'en', 'app.debug' => false, 'pterodactyl.auth.2fa_required' => 0]);
        $this->app->setLocale('en');
        Route::middleware(['api', 'admin-api'])->get('/api/gdv2-restored-language', fn () => response()->json(['locale' => app()->getLocale()]));
        $user = $this->user('de');
        $user->root_admin = false;
        $user->withAccessToken(new TransientToken);
        $this->actingAs($user, 'sanctum');
        $this->getJson('/api/gdv2-restored-language')->assertStatus(403)->assertJsonPath('errors.0.detail', 'This action is unauthorized.');
        self::assertSame('en', $this->app->getLocale());
        self::assertSame('Two-factor authentication is required on this account in order to access this endpoint.', (new TwoFactorAuthRequiredException)->getMessage());
        $response = ApiErrorResponse::render(new RuntimeException('private detail'));
        self::assertSame(500, $response->getStatusCode());
        self::assertSame('An unexpected error was encountered while processing this request, please try again.', $response->getData(true)['errors'][0]['detail']);
    }
}
