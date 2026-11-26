<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\TransientToken;
use PragmaRX\Google2FA\Google2FA;
use Pterodactyl\Actions\Api\CreateAccountApiKey;
use Pterodactyl\Actions\Api\CreateApiKey;
use Pterodactyl\Actions\Users\ToggleTwoFactor;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Exceptions\Service\User\TwoFactorAuthenticationTokenInvalid;
use Pterodactyl\Http\Controllers\Api\Admin\Settings\MailController;
use Pterodactyl\Http\Requests\Api\Admin\Settings\UpdateMailSettingsRequest;
use Pterodactyl\Models\ActivityLog;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\Setting;
use Pterodactyl\Models\User;
use Pterodactyl\Validation\Concerns\ValidatesAllowedIps;

final class AccountSettingsTranslationTest extends PanelTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('germandactyl_test', DB::connection()->getDatabaseName());
        DB::beginTransaction();
        Http::preventStrayRequests();
        Notification::fake();
        config(['app.locale' => 'en', 'pterodactyl.auth.2fa_required' => 0]);
    }

    protected function tearDown(): void
    {
        try {
            DB::rollBack();
        } finally {
            parent::tearDown();
        }
    }

    public function test_ip_guard_preserves_types_indices_ranges_and_literal_values(): void
    {
        $probe = new class
        {
            use ValidatesAllowedIps {
                validateAllowedIps as public inspect;
            }
        };
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            foreach ([false, 5, null, ['original']] as $value) {
                $input = ['allowed_ips' => [2 => $value]];
                $validator = Validator::make($input, []);
                $probe->inspect($validator);
                self::assertSame(['allowed_ips.2' => [$language === 'de' ? 'Die IP-Adresse oder der CIDR-Bereich muss als Text angegeben werden.' : 'The IP address or CIDR range must be a string.']], $validator->errors()->toArray());
                self::assertSame($input, $validator->getData());
            }
            foreach (['hodor', 'hodor/24', 'ä :ip "original"', '192.0.2.1/99', '::1/129'] as $ip) {
                $validator = Validator::make(['allowed_ips' => [$ip]], []);
                $probe->inspect($validator);
                self::assertSame($language === 'de' ? '„'.$ip.'“ ist keine gültige IP-Adresse und kein gültiger CIDR-Bereich.' : '"'.$ip.'" is not a valid IP address or CIDR range.', $validator->errors()->first('allowed_ips.0'));
                self::assertSame($ip, $validator->getData()['allowed_ips'][0]);
            }
            foreach ([null, 'not-a-list', [], ['127.0.0.1', '192.168.10.10/28', '::1', '::ffff:7f00:1', '::1/128']] as $ips) {
                $validator = Validator::make(['allowed_ips' => $ips], []);
                $probe->inspect($validator);
                self::assertSame([], $validator->errors()->toArray());
                self::assertSame($ips, $validator->getData()['allowed_ips']);
            }
        }
    }

    public function test_api_and_direct_actions_reject_ips_without_creating_keys(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $user = User::factory()->create(['language' => $language]);
            $this->actingAs($user->withAccessToken(new TransientToken), 'sanctum');
            $count = ApiKey::count();
            $activity = ActivityLog::count();
            $ip = 'literal :ip ä';
            $message = $language === 'de' ? '„'.$ip.'“ ist keine gültige IP-Adresse und kein gültiger CIDR-Bereich.' : '"'.$ip.'" is not a valid IP address or CIDR range.';
            $this->postJson('/api/client/account/api-keys', ['description' => 'Unchanged', 'allowed_ips' => ['127.0.0.1', $ip]])
                ->assertUnprocessable()->assertJsonPath('errors.0.meta.source_field', 'allowed_ips.1')->assertJsonPath('errors.0.detail', $message)
                ->assertJsonMissingPath('meta.secret_token');
            foreach ([
                fn () => (new CreateAccountApiKey)->create($user, 'Unchanged', ['127.0.0.1', $ip]),
                fn () => (new CreateApiKey)->create(ApiKey::TYPE_APPLICATION, ['memo' => 'Unchanged', 'user_id' => $user->id, 'allowed_ips' => ['127.0.0.1', $ip]]),
            ] as $create) {
                try {
                    $create();
                    self::fail('An invalid IP must reject before creating a key.');
                } catch (ValidationException $error) {
                    self::assertSame(['allowed_ips.1' => [$message]], $error->errors());
                }
            }
            self::assertSame($count, ApiKey::count());
            self::assertSame($activity, ActivityLog::count());
        }
        Http::assertNothingSent();
    }

    public function test_account_limit_counts_only_own_account_keys_and_keeps_secrets(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $user = User::factory()->create(['language' => $language]);
            $other = User::factory()->create();
            ApiKey::factory()->count(25)->for($other)->create(['key_type' => ApiKey::TYPE_ACCOUNT]);
            ApiKey::factory()->count(2)->for($user)->create(['key_type' => ApiKey::TYPE_APPLICATION]);
            ApiKey::factory()->count(24)->for($user)->create(['key_type' => ApiKey::TYPE_ACCOUNT]);
            $ips = ['192.168.10.10/28', '::1'];
            $created = (new CreateAccountApiKey)->create($user, 'Literal :attribute ä', $ips);
            $key = $created->accessToken->refresh();
            self::assertSame('Literal :attribute ä', $key->memo);
            self::assertSame($ips, $key->allowed_ips);
            self::assertSame(ApiKey::TYPE_ACCOUNT, $key->key_type);
            self::assertSame(Crypt::decrypt($key->token), $created->plainTextToken);
            self::assertStringStartsWith('ptlc_', $key->identifier);
            self::assertSame(25, $user->apiKeys()->count());
            $keys = ApiKey::query()->orderBy('id')->get()->map(fn (ApiKey $key) => $key->getAttributes())->all();
            $activity = ActivityLog::count();
            $message = $language === 'de' ? 'Du hast die maximale Anzahl an API-Schlüsseln für dein Konto erreicht.' : 'You have reached the account limit for number of API keys.';
            try {
                (new CreateAccountApiKey)->create($user, 'One too many', null);
                self::fail('The account limit must reject.');
            } catch (DisplayException $error) {
                self::assertSame(400, $error->getStatusCode());
                self::assertSame($message, $error->getMessage());
            }
            $this->actingAs($user->withAccessToken(new TransientToken), 'sanctum');
            $this->postJson('/api/client/account/api-keys', ['description' => 'One too many', 'allowed_ips' => ['127.0.0.1']])
                ->assertStatus(400)->assertJsonPath('errors.0.code', 'DisplayException')->assertJsonPath('errors.0.detail', $message)->assertJsonMissingPath('meta.secret_token');
            self::assertSame($keys, ApiKey::query()->orderBy('id')->get()->map(fn (ApiKey $key) => $key->getAttributes())->all());
            self::assertSame($activity, ActivityLog::count());
        }
    }

    public function test_api_key_type_messages_do_not_change_prefixes_or_lengths(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            foreach ([ApiKey::TYPE_ACCOUNT => 'ptlc_', ApiKey::TYPE_APPLICATION => 'ptla_'] as $type => $prefix) {
                self::assertSame($prefix, ApiKey::getPrefixForType($type));
                $id = ApiKey::generateTokenIdentifier($type);
                self::assertStringStartsWith($prefix, $id);
                self::assertSame(16, mb_strlen($id));
            }
            foreach ([-1, 0, 3, PHP_INT_MAX] as $type) {
                try {
                    ApiKey::getPrefixForType($type);
                    self::fail('Unsupported types must reject.');
                } catch (InvalidArgumentException $error) {
                    self::assertSame($language === 'de' ? 'Der API-Schlüsseltyp ['.$type.'] wird nicht unterstützt.' : 'Unsupported API key type ['.$type.'].', $error->getMessage());
                }
            }
        }
    }

    public function test_smtp_guard_preserves_rejection_and_successful_secret_handling(): void
    {
        $input = ['smtp' => ['host' => 'mail.example.test', 'port' => 587, 'encryption' => 'tls', 'username' => 'literal-user', 'password' => 'literal :ip ä', 'from_address' => 'sender@example.test', 'from_name' => 'Original Sender']];
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $user = User::factory()->create(['root_admin' => true, 'language' => $language]);
            $this->actingAs($user->withAccessToken(new TransientToken), 'sanctum');
            config(['mail.default' => 'array']);
            $before = Setting::query()->orderBy('id')->get()->toArray();
            $message = $language === 'de' ? 'Diese Funktion ist nur verfügbar, wenn SMTP als E-Mail-Treiber des Panels ausgewählt ist.' : 'This feature is only available if SMTP is the selected email driver for the Panel.';
            $this->putJson('/api/admin/settings/mail', $input)->assertStatus(400)->assertJsonPath('errors.0.detail', $message)->assertJsonPath('errors.0.code', 'DisplayException');
            $kernel = $this->createMock(Kernel::class);
            $kernel->expects(self::never())->method('call');
            try {
                (new MailController)(UpdateMailSettingsRequest::create('/', 'PUT', $input), $kernel);
                self::fail('Non-SMTP settings must reject.');
            } catch (DisplayException $error) {
                self::assertSame($message, $error->getMessage());
                self::assertSame(400, $error->getStatusCode());
            }
            self::assertSame($before, Setting::query()->orderBy('id')->get()->toArray());
            config(['mail.default' => 'smtp']);
            $kernel = $this->createMock(Kernel::class);
            $kernel->expects(self::exactly(3))->method('call')->with('queue:restart')->willReturn(0);
            $controller = new MailController;
            self::assertSame(204, $controller(UpdateMailSettingsRequest::create('/', 'PUT', $input), $kernel)->getStatusCode());
            $encrypted = Setting::fetch('settings::mail:mailers:smtp:password');
            self::assertNotSame($input['smtp']['password'], $encrypted);
            self::assertSame($input['smtp']['password'], Crypt::decrypt($encrypted));
            self::assertSame('mail.example.test', Setting::fetch('settings::mail:mailers:smtp:host'));
            self::assertSame('587', Setting::fetch('settings::mail:mailers:smtp:port'));
            $empty = $input;
            $empty['smtp']['password'] = '';
            $controller(UpdateMailSettingsRequest::create('/', 'PUT', $empty), $kernel);
            self::assertSame($encrypted, Setting::fetch('settings::mail:mailers:smtp:password'));
            $empty['smtp']['password'] = '!e';
            $controller(UpdateMailSettingsRequest::create('/', 'PUT', $empty), $kernel);
            self::assertSame('', Setting::fetch('settings::mail:mailers:smtp:password'));
        }
        Notification::assertNothingSent();
        Http::assertNothingSent();
    }

    public function test_two_factor_rejections_leave_secret_and_recovery_state_unchanged(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $user = User::factory()->create(['language' => $language, 'use_totp' => true, 'totp_secret' => Crypt::encrypt(['literal secret'])]);
            $this->actingAs($user->withAccessToken(new TransientToken), 'sanctum');
            $before = $user->fresh()->getAttributes();
            $activity = ActivityLog::count();
            $this->getJson('/api/client/account/two-factor')->assertStatus(400)->assertJsonPath('errors.0.code', 'BadRequestHttpException')
                ->assertJsonPath('errors.0.detail', $language === 'de' ? 'Die Zwei-Faktor-Authentifizierung ist für dieses Konto bereits aktiviert.' : 'Two-factor authentication is already enabled on this account.');
            $google = $this->createMock(Google2FA::class);
            $google->expects(self::never())->method('verifyKey');
            try {
                (new ToggleTwoFactor($google))->toggle($user, '123456', true);
                self::fail('A non-string secret must reject before verification.');
            } catch (UnexpectedValueException $error) {
                self::assertSame($language === 'de' ? 'Der entschlüsselte Schlüssel für die Zwei-Faktor-Authentifizierung muss ein Text sein.' : 'The decrypted two-factor secret must be a string.', $error->getMessage());
                self::assertStringNotContainsString('literal secret', $error->getMessage());
            }
            self::assertSame($before, $user->fresh()->getAttributes());
            self::assertSame(0, $user->recoveryTokens()->count());
            self::assertSame($activity, ActivityLog::count());
        }
    }

    public function test_two_factor_token_verification_and_recovery_generation_are_unchanged(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $user = User::factory()->create(['language' => $language, 'use_totp' => false, 'totp_secret' => Crypt::encrypt('ABCDEFGHIJKLMNOP')]);
            $google = $this->createMock(Google2FA::class);
            $google->expects(self::exactly(2))->method('verifyKey')->with('ABCDEFGHIJKLMNOP', '123456', config('pterodactyl.auth.2fa.window'))->willReturnOnConsecutiveCalls(false, true);
            $toggle = new ToggleTwoFactor($google);
            try {
                $toggle->toggle($user, '123456', true);
                self::fail('An invalid token must reject.');
            } catch (TwoFactorAuthenticationTokenInvalid) {
                self::assertFalse($user->fresh()->use_totp);
                self::assertSame(0, $user->recoveryTokens()->count());
            }
            $tokens = $toggle->toggle($user, '123456', true);
            self::assertTrue($user->fresh()->use_totp);
            self::assertCount(10, $tokens);
            self::assertCount(10, array_unique($tokens));
            $stored = $user->recoveryTokens()->orderBy('id')->get();
            self::assertCount(10, $stored);
            foreach ($tokens as $index => $token) {
                self::assertSame(10, mb_strlen($token));
                self::assertNotSame($token, $stored[$index]->token);
                self::assertTrue(Hash::check($token, $stored[$index]->token));
            }
        }
    }
}
