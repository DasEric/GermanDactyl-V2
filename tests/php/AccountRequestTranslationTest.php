<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\TransientToken;
use phpseclib3\Crypt\EC;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Crypt\RSA;
use Pterodactyl\Actions\Users\UpdateUserEmail;
use Pterodactyl\Contracts\Users\UpdatesUsers;
use Pterodactyl\Exceptions\ApiErrorResponse;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Http\Middleware\Api\IsValidJson;
use Pterodactyl\Http\Requests\Api\Client\Account\StoreSSHKeyRequest;
use Pterodactyl\Models\User;
use Pterodactyl\Models\UserSSHKey;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

final class AccountRequestTranslationTest extends PanelTestCase
{
    public function test_email_throttle_localizes_body_and_returns_numeric_retry_after_without_mutation(): void
    {
        $this->travelTo(now()->startOfSecond());
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $user = $this->user($language);
            $user->uuid = 'gdv2-email-throttle-'.$language;
            $key = 'user:update-email:'.$user->uuid;
            RateLimiter::clear($key);
            $updates = $this->createMock(UpdatesUsers::class);
            $updates->expects(self::never())->method('update');
            Activity::shouldReceive('event')->never();
            try {
                for ($i = 0; $i < 3; $i++) {
                    RateLimiter::hit($key, 86400);
                }
                $this->travel(17)->seconds();
                foreach (['changed@example.test', $user->email] as $email) {
                    try {
                        (new UpdateUserEmail($updates))->update($user, $email);
                        self::fail('Throttled update reached the action.');
                    } catch (TooManyRequestsHttpException $exception) {
                        $message = $language === 'de'
                            ? 'Du hast deine E-Mail-Adresse heute zu oft geändert. Bitte versuche es später erneut.'
                            : 'Your email address has been changed too many times today. Please try again later.';
                        self::assertSame($message, $exception->getMessage());
                        self::assertSame(429, $exception->getStatusCode());
                        self::assertSame(86383, (int) $exception->getHeaders()['Retry-After']);
                        $response = ApiErrorResponse::render($exception);
                        self::assertSame(429, $response->getStatusCode());
                        self::assertSame('86383', $response->headers->get('Retry-After'));
                        self::assertSame($message, $response->getData(true)['errors'][0]['detail']);
                        self::assertSame('TooManyRequestsHttpException', $response->getData(true)['errors'][0]['code']);
                        self::assertSame('joerg+test@example.test', $user->email);
                        self::assertSame(3, RateLimiter::attempts($key));
                    }
                }
            } finally {
                RateLimiter::clear($key);
            }
        }
        $this->travelBack();
    }

    public function test_email_changes_keep_three_per_day_case_insensitive_noop_and_audit_payload(): void
    {
        $this->app->setLocale('de');
        $this->travelTo(now()->startOfSecond());
        $user = $this->user('de');
        $user->uuid = 'gdv2-email-success';
        $key = 'user:update-email:'.$user->uuid;
        RateLimiter::clear($key);
        $updates = $this->createMock(UpdatesUsers::class);
        $updates->expects(self::exactly(4))->method('update')->willReturnCallback(function (User $passed, array $input) use ($user): User {
            self::assertSame($user, $passed);
            self::assertSame(['email'], array_keys($input));
            $passed->email = $input['email'];

            return $passed;
        });
        $action = new UpdateUserEmail($updates);
        try {
            $noop = $action->update($user, 'JOERG+TEST@example.test');
            self::assertSame(['user' => $user, 'original' => 'joerg+test@example.test', 'email' => 'JOERG+TEST@example.test', 'changed' => false], $noop);
            self::assertSame(0, RateLimiter::attempts($key));
            Activity::shouldReceive('event')->times(4)->with('user:account.email-changed')->andReturnSelf();
            Activity::shouldReceive('subject')->times(4)->with($user)->andReturnSelf();
            Activity::shouldReceive('log')->times(4);
            for ($i = 1; $i <= 4; $i++) {
                if ($i === 4) {
                    self::assertTrue(RateLimiter::tooManyAttempts($key, 3));
                    $this->travel(86401)->seconds();
                    self::assertFalse(RateLimiter::tooManyAttempts($key, 3));
                }
                $old = $user->email;
                $email = 'joerg+'.$i.'@example.test';
                Activity::shouldReceive('property')->once()->with(['old' => $old, 'new' => $email])->andReturnSelf();
                self::assertSame(['user' => $user, 'original' => $old, 'email' => $email, 'changed' => true], $action->update($user, $email));
                self::assertSame($i === 4 ? 1 : $i, RateLimiter::attempts($key));
            }
            self::assertSame(0, RateLimiter::attempts('user:update-email:another-user'));
        } finally {
            RateLimiter::clear($key);
            $this->travelBack();
        }
    }

    public function test_json_parser_errors_keep_codes_previous_exception_and_400_envelope(): void
    {
        $cases = [
            [str_repeat('[', 512).str_repeat(']', 512), JSON_ERROR_DEPTH, 'Die maximale Verschachtelungstiefe wurde überschritten.'],
            ['[1}', JSON_ERROR_STATE_MISMATCH, 'Die JSON-Struktur ist ungültig oder fehlerhaft.'],
            ["\"a\x01b\"", JSON_ERROR_CTRL_CHAR, 'Die Daten enthalten ein ungültiges oder falsch kodiertes Steuerzeichen.'],
            ['{"secret":}', JSON_ERROR_SYNTAX, 'Die JSON-Syntax ist ungültig.'],
            ["\"\xB1\"", JSON_ERROR_UTF8, 'Die Daten enthalten ungültig kodierte UTF-8-Zeichen.'],
            ['"\uD800"', JSON_ERROR_UTF16, 'Eine Unicode-Escape-Sequenz enthält ein unvollständiges UTF-16-Zeichenpaar.'],
        ];
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            foreach ($cases as [$body, $code, $german]) {
                $request = Request::create('/api/client/probe', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body);
                try {
                    (new IsValidJson)->handle($request, fn () => self::fail('Invalid JSON reached the next handler.'));
                    self::fail('Invalid JSON was accepted.');
                } catch (BadRequestHttpException $exception) {
                    self::assertInstanceOf(JsonException::class, $exception->getPrevious());
                    self::assertSame($code, $exception->getPrevious()->getCode());
                    $message = $language === 'de'
                        ? 'Die JSON-Daten in der Anfrage sind fehlerhaft: '.$german
                        : 'The JSON data passed in the request appears to be malformed: '.$exception->getPrevious()->getMessage();
                    self::assertSame($message, $exception->getMessage());
                    $response = ApiErrorResponse::render($exception);
                    self::assertSame(400, $response->getStatusCode());
                    self::assertSame($message, $response->getData(true)['errors'][0]['detail']);
                    self::assertSame('BadRequestHttpException', $response->getData(true)['errors'][0]['code']);
                    self::assertSame($body, $request->getContent());
                    self::assertStringNotContainsString('secret', $response->getContent());
                }
            }
        }
    }

    public function test_real_email_endpoint_keeps_password_check_before_localized_throttle(): void
    {
        self::assertSame('germandactyl_test', DB::connection()->getDatabaseName());
        config(['app.locale' => 'en', 'pterodactyl.auth.2fa_required' => 0]);
        $this->travelTo(now()->startOfSecond());
        DB::beginTransaction();
        try {
            foreach (['de', 'en'] as $language) {
                $user = User::factory()->create(['language' => $language]);
                $original = $user->email;
                $key = 'user:update-email:'.$user->uuid;
                RateLimiter::clear($key);
                try {
                    for ($i = 0; $i < 3; $i++) {
                        RateLimiter::hit($key, 86400);
                    }
                    $this->actingAs($user->withAccessToken(new TransientToken), 'sanctum');
                    $this->putJson('/api/client/account/email', ['email' => 'changed@example.test', 'password' => 'wrong-password'])
                        ->assertStatus(400)->assertJsonPath('errors.0.code', 'InvalidPasswordProvidedException');
                    $this->putJson('/api/client/account/email', ['email' => 'changed@example.test', 'password' => 'password'])
                        ->assertStatus(429)->assertHeader('Retry-After', '86400')
                        ->assertJsonPath('errors.0.code', 'TooManyRequestsHttpException')
                        ->assertJsonPath('errors.0.detail', $language === 'de'
                            ? 'Du hast deine E-Mail-Adresse heute zu oft geändert. Bitte versuche es später erneut.'
                            : 'Your email address has been changed too many times today. Please try again later.');
                    self::assertSame($original, $user->fresh()->email);
                    self::assertSame(3, RateLimiter::attempts($key));
                } finally {
                    RateLimiter::clear($key);
                }
            }
        } finally {
            DB::rollBack();
            $this->travelBack();
        }
    }

    public function test_json_acceptance_and_request_bytes_are_unchanged(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            foreach (['', '0', 'false', 'null', '[]', '"Grüße"', '{"path":"/srv/ä","token":"KEEP-123"}', str_repeat('[', 511).str_repeat(']', 511)] as $body) {
                foreach (['application/json', 'application/problem+json'] as $contentType) {
                    $request = Request::create('/api/client/probe', 'POST', [], [], [], ['CONTENT_TYPE' => $contentType], $body);
                    $response = new Response('untouched', 202);
                    self::assertSame($response, (new IsValidJson)->handle($request, function ($passed) use ($request, $body, $response) {
                        self::assertSame($request, $passed);
                        self::assertSame($body, $passed->getContent());

                        return $response;
                    }));
                }
            }
            $request = Request::create('/upload', 'POST', [], [], [], ['CONTENT_TYPE' => 'text/plain'], '{not json');
            self::assertSame(204, (new IsValidJson)->handle($request, fn () => new Response('', 204))->getStatusCode());
        }
    }

    public function test_real_api_json_rejection_uses_user_language_before_validation(): void
    {
        config(['app.locale' => 'en', 'pterodactyl.auth.2fa_required' => 0]);
        Route::middleware('api')->post('/api/gdv2-json-probe', fn () => response()->noContent());
        foreach (['de', 'en'] as $language) {
            $user = $this->user($language)->withAccessToken(new TransientToken);
            $this->actingAs($user, 'sanctum');
            $response = $this->call('POST', '/api/gdv2-json-probe', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], '{bad');
            $response->assertStatus(400)->assertJsonPath('errors.0.detail', $language === 'de'
                ? 'Die JSON-Daten in der Anfrage sind fehlerhaft: Die JSON-Syntax ist ungültig.'
                : 'The JSON data passed in the request appears to be malformed: Syntax error');
        }
    }

    public function test_real_ssh_validation_rejects_invalid_private_dsa_and_weak_rsa_keys(): void
    {
        self::assertSame('germandactyl_test', DB::connection()->getDatabaseName());
        config(['app.locale' => 'en', 'pterodactyl.auth.2fa_required' => 0]);
        DB::beginTransaction();
        try {
            $cases = [
                ['invalid', 'invalid'],
                ['ssh-ed25519 not-base64', 'invalid'],
                [EC::createKey('Ed25519')->toString('PKCS8'), 'invalid'],
                ["ssh-ed25519 a\0b", 'invalid'],
                [file_get_contents(base_path('tests/Fixtures/keys/x509-certificate.pem')), 'invalid'],
                [UserSSHKey::factory()->dsa()->make()->public_key, 'dsa_unsupported'],
                [UserSSHKey::factory()->rsa(true)->make()->public_key, 'rsa_too_short'],
            ];
            foreach (['de', 'en'] as $language) {
                $user = User::factory()->create(['language' => $language]);
                $this->actingAs($user->withAccessToken(new TransientToken), 'sanctum');
                foreach ($cases as [$key, $reason]) {
                    $response = $this->postJson('/api/client/account/ssh-keys', ['name' => 'My laptop', 'public_key' => $key]);
                    $response->assertUnprocessable()->assertJsonPath('errors.0.detail', trans('requests.ssh.'.$reason, [], $language))->assertJsonPath('errors.0.meta.source_field', 'public_key');
                    self::assertSame(0, $user->sshKeys()->count());
                }
                $this->postJson('/api/client/account/ssh-keys', ['name' => 'My laptop', 'public_key' => 'ssh-ed25519 '.str_repeat('A', 16400)])
                    ->assertUnprocessable()->assertJsonPath('errors.0.meta.rule', 'max');
                $this->postJson('/api/client/account/ssh-keys', ['name' => ['invalid']])->assertUnprocessable()->assertJsonCount(2, 'errors');
                self::assertSame(0, $user->sshKeys()->count());
            }
        } finally {
            DB::rollBack();
        }
    }

    public function test_ssh_valid_keys_fingerprints_names_duplicate_scope_and_soft_deletes(): void
    {
        self::assertSame('germandactyl_test', DB::connection()->getDatabaseName());
        config(['app.locale' => 'en', 'pterodactyl.auth.2fa_required' => 0]);
        DB::beginTransaction();
        try {
            $keys = [EC::createKey('Ed25519')->getPublicKey(), EC::createKey('secp256r1')->getPublicKey(), RSA::createKey(2048)->getPublicKey()];
            foreach (['de', 'en'] as $language) {
                $user = User::factory()->create(['language' => $language]);
                $other = User::factory()->create(['language' => $language]);
                foreach ($keys as $key) {
                    $public = $key->toString('OpenSSH');
                    $fingerprint = $key->getFingerprint('sha256');
                    $name = 'My laptop / Büro';
                    $this->actingAs($other->withAccessToken(new TransientToken), 'sanctum');
                    $this->postJson('/api/client/account/ssh-keys', ['name' => $name, 'public_key' => $public])->assertOk();
                    $this->actingAs($user->withAccessToken(new TransientToken), 'sanctum');
                    $this->postJson('/api/client/account/ssh-keys', ['name' => $name, 'public_key' => '  '.$public."  \n"])
                        ->assertOk()->assertJsonPath('attributes.name', $name)->assertJsonPath('attributes.fingerprint', $fingerprint)->assertJsonPath('attributes.public_key', $key->toString('PKCS8'));
                    $saved = $user->sshKeys()->where('fingerprint', $fingerprint)->sole();
                    self::assertSame($fingerprint, PublicKeyLoader::loadPublicKey($saved->public_key)->getFingerprint('sha256'));
                    $this->postJson('/api/client/account/ssh-keys', ['name' => 'Duplicate', 'public_key' => $public])->assertUnprocessable()->assertJsonPath('errors.0.detail', trans('requests.ssh.duplicate', [], $language));
                    self::assertSame(1, $user->sshKeys()->where('fingerprint', $fingerprint)->count());
                    $this->postJson('/api/client/account/ssh-keys/remove', ['fingerprint' => $fingerprint])->assertNoContent();
                    self::assertSame(1, $other->sshKeys()->where('fingerprint', $fingerprint)->count());
                    $this->postJson('/api/client/account/ssh-keys', ['name' => $name, 'public_key' => $public])->assertOk();
                    self::assertSame(2, $user->sshKeys()->withTrashed()->where('fingerprint', $fingerprint)->count());
                }
            }
        } finally {
            DB::rollBack();
        }
    }

    public function test_unloaded_ssh_key_remains_an_exception_in_both_languages(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            foreach (['getPublicKey', 'getKeyFingerprint'] as $method) {
                try {
                    (new StoreSSHKeyRequest)->$method();
                    self::fail('An unloaded key was returned.');
                } catch (UnexpectedValueException $exception) {
                    self::assertSame($language === 'de' ? 'Der öffentliche Schlüssel wurde für diese Anfrage nicht ordnungsgemäß geladen.' : 'The public key was not properly loaded for this request.', $exception->getMessage());
                }
            }
        }
    }
}
