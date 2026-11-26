<?php

declare(strict_types=1);

use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route as RouteFacade;
use Laravel\Sanctum\TransientToken;
use Pterodactyl\Events\Auth\FailedCaptcha;
use Pterodactyl\Exceptions\ApiErrorResponse;
use Pterodactyl\Exceptions\Http\TwoFactorAuthRequiredException;
use Pterodactyl\Exceptions\Service\User\TwoFactorAuthenticationTokenInvalid;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Http\Middleware\Api\Admin\AuthenticateAdmin;
use Pterodactyl\Http\Middleware\Api\Admin\RequireSessionAuthentication;
use Pterodactyl\Http\Middleware\Api\Application\AuthenticateApplicationUser;
use Pterodactyl\Http\Middleware\Api\Application\AuthorizeExtensionApplicationRequest;
use Pterodactyl\Http\Middleware\Api\AuthenticateIPAccess;
use Pterodactyl\Http\Middleware\Api\Client\RequireClientApiKey;
use Pterodactyl\Http\Middleware\Api\Daemon\DaemonAuthenticate;
use Pterodactyl\Http\Middleware\RequireTwoFactorAuthentication;
use Pterodactyl\Http\Middleware\VerifyReCaptcha;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Acl\Api\AdminAcl;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class SecurityTranslationTest extends PanelTestCase
{
    public function test_real_api_pipeline_uses_authenticated_language_before_access_guards(): void
    {
        config(['app.locale' => 'en', 'pterodactyl.auth.2fa_required' => 0]);
        RouteFacade::middleware(['api', 'admin-api'])->get('/api/gdv2-language-probe', fn () => response()->json(['locale' => app()->getLocale()]));
        foreach (['de', 'en'] as $language) {
            $user = $this->account(false, new TransientToken);
            $user->language = $language;
            $this->actingAs($user, 'sanctum');
            $response = $this->getJson('/api/gdv2-language-probe');
            $response->assertStatus(403);
            $response->assertJsonPath('errors.0.detail', $language === 'de' ? 'Du hast keine Berechtigung für diese Aktion.' : 'This action is unauthorized.');
            $response->assertJsonPath('errors.0.code', 'AccessDeniedHttpException');
            $user->root_admin = true;
            $this->getJson('/api/gdv2-language-probe')->assertOk()->assertJsonPath('locale', $language);
        }
    }

    public function test_admin_application_client_and_session_guards_in_both_languages(): void
    {
        foreach (['en', 'de'] as $language) {
            $this->app->setLocale($language);
            $german = $language === 'de';
            foreach ([null, $this->account(false)] as $user) {
                $request = $this->request($user);
                $this->denied(fn () => (new AuthenticateAdmin)->handle($request, $this->neverNext()), 403, $german ? 'Du hast keine Berechtigung für diese Aktion.' : 'This action is unauthorized.');
                $this->denied(fn () => (new AuthenticateApplicationUser)->handle($request, $this->neverNext()), 403, $german ? 'Dieses Konto hat keine Berechtigung für den Zugriff auf die API.' : 'This account does not have permission to access the API.');
            }
            $application = $this->account(true, $this->key(ApiKey::TYPE_APPLICATION));
            $this->denied(fn () => (new AuthenticateAdmin)->handle($this->request($application), $this->neverNext()), 403, $german ? 'Du verwendest einen Anwendungs-API-Schlüssel für einen Endpunkt, der diese Schlüssel nicht akzeptiert.' : 'You are attempting to use an application API key on an endpoint that does not accept them.');
            $this->denied(fn () => (new RequireClientApiKey)->handle($this->request($application), $this->neverNext()), 403, $german ? 'Du verwendest einen Anwendungs-API-Schlüssel für einen Endpunkt, der einen Client-API-Schlüssel benötigt.' : 'You are attempting to use an application API key on an endpoint that requires a client API key.');
            foreach ([null, $application, $this->account(true, $this->key(ApiKey::TYPE_ACCOUNT))] as $user) {
                $this->denied(fn () => (new RequireSessionAuthentication)->handle($this->request($user), $this->neverNext()), 403, $german ? 'Diese Aktion erfordert eine angemeldete Panel-Sitzung und ist nicht mit einem API-Schlüssel möglich.' : 'This action can only be performed from an authenticated panel session, not with an API key.');
            }
            foreach ([new TransientToken, $this->key(ApiKey::TYPE_ACCOUNT), null] as $token) {
                $request = $this->request($this->account(true, $token));
                $expected = new Response('unchanged', 204);
                self::assertSame($expected, (new AuthenticateAdmin)->handle($request, fn ($passed) => $passed === $request ? $expected : null));
                self::assertSame($expected, (new AuthenticateApplicationUser)->handle($request, fn () => $expected));
                self::assertSame($expected, (new RequireClientApiKey)->handle($request, fn () => $expected));
            }
            $request = $this->request($this->account(true, new TransientToken));
            self::assertSame(204, (new RequireSessionAuthentication)->handle($request, fn () => new Response('', 204))->getStatusCode());
        }
    }

    public function test_extension_application_acl_keeps_read_write_and_every_resource_requirement(): void
    {
        foreach (['en', 'de'] as $language) {
            $this->app->setLocale($language);
            $message = $language === 'de' ? 'Dieser API-Schlüssel hat keine Berechtigung für den Zugriff auf diese Ressource.' : 'This API key does not have permission to access this resource.';
            foreach (['GET', 'HEAD', 'OPTIONS', 'POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
                $key = $this->key(ApiKey::TYPE_APPLICATION);
                foreach (AdminAcl::getResourceList() as $resource) {
                    $key->setAttribute('r_'.$resource, AdminAcl::READ);
                }
                $request = $this->request($this->account(true, $key), $method);
                $middleware = new AuthorizeExtensionApplicationRequest;
                if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
                    self::assertSame(204, $middleware->handle($request, fn () => new Response('', 204))->getStatusCode());
                } else {
                    $this->denied(fn () => $middleware->handle($request, $this->neverNext()), 403, $message);
                }
                foreach (AdminAcl::getResourceList() as $resource) {
                    $key->setAttribute('r_'.$resource, AdminAcl::READ | AdminAcl::WRITE);
                }
                self::assertSame(204, $middleware->handle($request, fn () => new Response('', 204))->getStatusCode());
                $key->setAttribute('r_eggs', AdminAcl::NONE);
                $this->denied(fn () => $middleware->handle($request, $this->neverNext()), 403, $message);
            }
            foreach ([new TransientToken, $this->key(ApiKey::TYPE_ACCOUNT)] as $token) {
                self::assertSame(204, (new AuthorizeExtensionApplicationRequest)->handle($this->request($this->account(true, $token), 'DELETE'), fn () => new Response('', 204))->getStatusCode());
            }
        }
    }

    public function test_ip_allowlist_preserves_ranges_invalid_addresses_and_audit_event(): void
    {
        foreach (['en', 'de'] as $language) {
            $this->app->setLocale($language);
            $key = $this->key(ApiKey::TYPE_ACCOUNT);
            $key->allowed_ips = ['invalid-range', '192.0.2.0/24', '2001:db8::/32'];
            $user = $this->account(true, $key);
            $middleware = new AuthenticateIPAccess;
            foreach (['192.0.2.17', '2001:db8::17'] as $ip) {
                $request = $this->request($user);
                $request->server->set('REMOTE_ADDR', $ip);
                self::assertSame(204, $middleware->handle($request, fn () => new Response('', 204))->getStatusCode());
            }
            foreach ([null, 'invalid-address'] as $ip) {
                $request = $this->request($user);
                $request->server->set('REMOTE_ADDR', $ip);
                $this->denied(fn () => $middleware->handle($request, $this->neverNext()), 403, $language === 'de' ? 'Die Anfrage enthält keine gültige IP-Adresse.' : 'The request did not contain a valid IP address.');
            }
            Activity::shouldReceive('event')->once()->with('auth:ip-blocked')->andReturnSelf();
            Activity::shouldReceive('actor')->once()->with($user)->andReturnSelf();
            Activity::shouldReceive('subject')->once()->with($user, $key)->andReturnSelf();
            Activity::shouldReceive('property')->once()->with('identifier', 'test-key')->andReturnSelf();
            Activity::shouldReceive('log')->once();
            $request = $this->request($user);
            $request->server->set('REMOTE_ADDR', '198.51.100.17');
            $this->denied(fn () => $middleware->handle($request, $this->neverNext()), 403, $language === 'de' ? 'Diese IP-Adresse (198.51.100.17) darf mit diesen Zugangsdaten nicht auf die API zugreifen.' : 'This IP address (198.51.100.17) does not have permission to access the API using these credentials.');
            $key->allowed_ips = [];
            self::assertSame(204, $middleware->handle($request, fn () => new Response('', 204))->getStatusCode());
        }
    }

    public function test_daemon_header_guards_and_configuration_exception_are_unchanged(): void
    {
        foreach (['en', 'de'] as $language) {
            $this->app->setLocale($language);
            $middleware = new DaemonAuthenticate;
            $request = $this->request();
            $response = $this->denied(fn () => $middleware->handle($request, $this->neverNext()), 401, $language === 'de' ? 'Für den Zugriff auf diesen Endpunkt ist ein Authorization-Header erforderlich.' : 'Access to this endpoint must include an Authorization header.');
            self::assertSame('Bearer', $response->headers->get('WWW-Authenticate'));
            foreach (['missingdot', '.secret', 'id.', 'id.too.many'] as $bearer) {
                $request->headers->set('Authorization', 'Bearer '.$bearer);
                $this->denied(fn () => $middleware->handle($request, $this->neverNext()), 400, $language === 'de' ? 'Der angegebene Authorization-Header hat ein ungültiges Format.' : 'The Authorization header provided was not in a valid format.');
            }
            $route = new Route('GET', '/api/test', fn () => null);
            $route->name('daemon.configuration');
            $request->setRouteResolver(fn () => $route);
            $request->headers->remove('Authorization');
            self::assertSame(204, $middleware->handle($request, fn () => new Response('', 204))->getStatusCode());
        }
    }

    public function test_daemon_unknown_wrong_valid_and_non_string_tokens_keep_original_decisions(): void
    {
        self::assertStringContainsString('test', DB::connection()->getDatabaseName());
        DB::beginTransaction();
        try {
            $node = Node::factory()->withLocation()->create(['daemon_token_id' => 'gdv2-test-token', 'daemon_token' => Crypt::encrypt('original-secret')]);
            foreach (['en', 'de'] as $language) {
                $this->app->setLocale($language);
                $middleware = new DaemonAuthenticate;
                foreach (['unknown-gdv2.secret', 'gdv2-test-token.wrong-secret'] as $bearer) {
                    $request = $this->request();
                    $request->headers->set('Authorization', 'Bearer '.$bearer);
                    $this->denied(fn () => $middleware->handle($request, $this->neverNext()), 403, $language === 'de' ? 'Du hast keine Berechtigung für den Zugriff auf diese Ressource.' : 'You are not authorized to access this resource.');
                    self::assertNull($request->attributes->get('node'));
                }
                $request = $this->request();
                $request->headers->set('Authorization', 'Bearer gdv2-test-token.original-secret');
                self::assertSame(204, $middleware->handle($request, fn () => new Response('', 204))->getStatusCode());
                self::assertSame($node->id, $request->attributes->get('node')->id);
                $node->forceFill(['daemon_token' => Crypt::encrypt(['not-string'])])->save();
                $this->denied(fn () => $middleware->handle($request, $this->neverNext()), 403, $language === 'de' ? 'Das angegebene Authentifizierungstoken ist ungültig.' : 'The authentication token provided is not valid.');
                $node->forceFill(['daemon_token' => Crypt::encrypt('original-secret')])->save();
            }
        } finally {
            DB::rollBack();
        }
    }

    public function test_captcha_and_two_factor_rejections_preserve_status_events_and_redirects(): void
    {
        Event::fake([FailedCaptcha::class]);
        foreach (['en', 'de'] as $language) {
            $this->app->setLocale($language);
            $german = $language === 'de';
            config(['recaptcha.enabled' => true, 'recaptcha.verify_domain' => true]);
            $request = $this->request();
            $this->denied(fn () => (new VerifyReCaptcha)->handle($request, $this->neverNext()), 400, $german ? 'Die reCAPTCHA-Daten konnten nicht überprüft werden.' : 'Failed to validate reCAPTCHA data.');
            Event::assertDispatched(FailedCaptcha::class, fn ($event) => $event->ip === '127.0.0.1' && $event->domain === 'unknown');
            config(['recaptcha.enabled' => false]);
            self::assertSame(204, (new VerifyReCaptcha)->handle($request, fn () => new Response('', 204))->getStatusCode());
            $previous = new RuntimeException('English previous');
            $error = new TwoFactorAuthRequiredException($previous);
            self::assertSame($previous, $error->getPrevious());
            self::assertSame(400, $error->getStatusCode());
            self::assertSame($german ? 'Für den Zugriff auf diesen Endpunkt muss die Zwei-Faktor-Authentifizierung für dieses Konto aktiviert sein.' : 'Two-factor authentication is required on this account in order to access this endpoint.', $error->getMessage());
            $invalid = new TwoFactorAuthenticationTokenInvalid;
            self::assertSame(400, $invalid->getStatusCode());
            self::assertSame($german ? 'Der angegebene Zwei-Faktor-Code ist ungültig.' : 'The provided two-factor authentication token was not valid.', $invalid->getMessage());
            config(['pterodactyl.auth.2fa_required' => RequireTwoFactorAuthentication::LEVEL_ALL]);
            $user = $this->account(false);
            $user->use_totp = false;
            $api = $this->request($user);
            $this->denied(fn () => (new RequireTwoFactorAuthentication)->handle($api, $this->neverNext()), 400, $error->getMessage());
            $web = $this->request($user);
            $web->server->set('REQUEST_URI', '/server/test');
            self::assertStringEndsWith('/account', (new RequireTwoFactorAuthentication)->handle($web, $this->neverNext())->getTargetUrl());
            $user->use_totp = true;
            self::assertSame(204, (new RequireTwoFactorAuthentication)->handle($api, fn () => new Response('', 204))->getStatusCode());
        }
    }

    public function test_api_error_envelope_keeps_codes_status_headers_and_debug_policy(): void
    {
        foreach (['en', 'de'] as $language) {
            $this->app->setLocale($language);
            config(['app.debug' => false]);
            $error = ApiErrorResponse::render(new RuntimeException('sensitive English detail'));
            self::assertSame(500, $error->getStatusCode());
            self::assertSame(['errors' => [['code' => 'RuntimeException', 'status' => '500', 'detail' => $language === 'de' ? 'Beim Verarbeiten dieser Anfrage ist ein unerwarteter Fehler aufgetreten. Bitte versuche es erneut.' : 'An unexpected error was encountered while processing this request, please try again.']]], $error->getData(true));
            $missing = ApiErrorResponse::render(new NotFoundHttpException('private model', new ModelNotFoundException));
            self::assertSame(404, $missing->getStatusCode());
            self::assertSame($language === 'de' ? 'Die angeforderte Ressource wurde auf dem Server nicht gefunden.' : 'The requested resource could not be found on the server.', $missing->getData(true)['errors'][0]['detail']);
            config(['app.debug' => true]);
            $debug = ApiErrorResponse::toArray(new RuntimeException('English debug detail'))['errors'][0];
            self::assertSame('English debug detail', $debug['detail']);
            self::assertArrayHasKey('source', $debug);
            self::assertArrayHasKey('trace', $debug['meta']);
        }
    }

    public function test_missing_user_context_keeps_401_and_exception_class(): void
    {
        foreach (['en', 'de'] as $language) {
            $this->app->setLocale($language);
            try {
                (new RequireClientApiKey)->handle($this->request(), $this->neverNext());
                self::fail('Expected authentication failure.');
            } catch (AuthenticationException $error) {
                self::assertSame($language === 'de' ? 'Dieser Endpunkt erfordert einen angemeldeten Benutzer.' : 'This endpoint requires an authenticated user.', $error->getMessage());
                $response = ApiErrorResponse::render($error);
                self::assertSame(401, $response->getStatusCode());
                self::assertSame('AuthenticationException', $response->getData(true)['errors'][0]['code']);
            }
        }
    }

    private function request(?User $user = null, string $method = 'GET'): Request
    {
        $request = Request::create('/api/test', $method);
        $request->setUserResolver(fn () => $user);
        $route = new Route($method, '/api/test', fn () => null);
        $route->name('gdv2.test');
        $request->setRouteResolver(fn () => $route);

        return $request;
    }

    private function account(bool $admin, ApiKey|TransientToken|null $token = null): User
    {
        $user = $this->user('en');
        $user->root_admin = $admin;
        if ($token !== null) {
            $user->withAccessToken($token);
        }

        return $user;
    }

    private function key(int $type): ApiKey
    {
        $key = new ApiKey;
        $key->forceFill(['key_type' => $type, 'identifier' => 'test-key']);

        return $key;
    }

    private function neverNext(): Closure
    {
        return function () {
            self::fail('Rejected request reached the downstream handler.');
        };
    }

    private function denied(Closure $action, int $status, string $message): Illuminate\Http\JsonResponse
    {
        try {
            $action();
            self::fail('Expected request rejection.');
        } catch (HttpException $error) {
            self::assertSame($status, $error->getStatusCode());
            self::assertSame($message, $error->getMessage());
            $response = ApiErrorResponse::render($error);
            self::assertSame($status, $response->getStatusCode());
            self::assertSame($message, $response->getData(true)['errors'][0]['detail']);

            return $response;
        }
    }
}
