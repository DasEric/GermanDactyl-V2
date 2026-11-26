<?php

declare(strict_types=1);

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\TransientToken;
use Pterodactyl\Actions\Nodes\CreateNode;
use Pterodactyl\Exceptions\ApiErrorResponse;
use Pterodactyl\Http\Requests\Api\Admin\Settings\UpdateMailSettingsRequest;
use Pterodactyl\Http\Requests\Api\Application\Users\StoreUserRequest;
use Pterodactyl\Models\Setting;
use Pterodactyl\Models\User;

final class ImplicitFieldTranslationTest extends PanelTestCase
{
    public function test_reviewed_labels_replace_only_display_names(): void
    {
        $labels = [
            'first_name' => 'Der Vorname',
            'last_name' => 'Der Nachname',
            'current_password' => 'Das aktuelle Passwort',
            'code' => 'Der Code',
            'public_key' => 'Der öffentliche Schlüssel',
            'fingerprint' => 'Der Schlüsselfingerabdruck',
            'external_id' => 'Die externe Kennung',
            'root_admin' => 'Der Administratorstatus',
            'preferences.language' => 'Die Sprache',
            'allowed_ips' => 'Die Liste erlaubter IP-Adressen',
            'allowed_ips.*' => 'Die erlaubte IP-Adresse oder der CIDR-Bereich',
            'smtp.host' => 'Der SMTP-Host',
            'smtp.port' => 'Der SMTP-Port',
            'smtp.encryption' => 'Die SMTP-Verschlüsselung',
            'smtp.username' => 'Der SMTP-Benutzername',
            'smtp.password' => 'Das SMTP-Passwort',
            'smtp.from_address' => 'Die Absenderadresse',
            'smtp.from_name' => 'Der Absendername',
            'branding.name' => 'Der Firmenname',
            'misc.required_2fa' => 'Die Pflicht zur Zwei-Faktor-Authentifizierung',
            'default_locale' => 'Die Standardsprache',
            'location_id' => 'Der Standort',
            'public' => 'Die öffentliche Sichtbarkeit',
            'fqdn' => 'Der Hostname',
            'scheme' => 'Das Verbindungsprotokoll',
            'behind_proxy' => 'Der Betrieb hinter einem Proxy',
            'maintenance_mode' => 'Der Wartungsmodus',
            'memory_overallocate' => 'Die Überbelegung des Arbeitsspeichers',
            'disk_overallocate' => 'Die Überbelegung des Speicherplatzes',
            'upload_size' => 'Das Größenlimit für Datei-Uploads',
            'daemon_listen' => 'Der Daemon-Port',
            'daemon_sftp' => 'Der SFTP-Port',
            'daemon_base' => 'Das Basisverzeichnis des Daemons',
        ];
        $catalog = require resource_path('lang/de/validation.php');
        foreach ($labels as $field => $label) {
            self::assertSame($label, $catalog['attributes'][$field]);
            $actual = str_replace('*', '0', $field);
            $input = [];
            Arr::set($input, $actual, null);
            foreach (['de', 'en'] as $language) {
                $this->app->setLocale($language);
                $validator = Validator::make($input, [$field => 'required']);
                self::assertFalse($validator->passes());
                self::assertSame($input, $validator->getData());
                $response = ApiErrorResponse::validation(new ValidationException($validator));
                self::assertSame(422, $response->getStatusCode());
                $error = $response->getData(true)['errors'][0];
                self::assertSame($actual, $error['meta']['source_field']);
                self::assertSame('required', $error['meta']['rule']);
                if ($language === 'de') {
                    self::assertSame($label.' ist erforderlich.', $error['detail']);
                } else {
                    $raw = str_contains($field, '*') ? $actual : str_replace('_', ' ', $actual);
                    self::assertSame('The '.$raw.' field is required.', $error['detail']);
                }
                $valid = [];
                Arr::set($valid, $actual, 'literal :attribute / ä 123');
                $passing = Validator::make($valid, [$field => 'required']);
                self::assertTrue($passing->passes());
                self::assertSame($valid, $passing->validated());
            }
        }
    }

    public function test_smtp_rules_and_normalization_keep_secrets_and_technical_values(): void
    {
        $input = ['smtp' => ['host' => 'mail.example.test', 'port' => 587, 'encryption' => 'tls', 'username' => 'literal-user', 'password' => ':attribute ä secret', 'from_address' => 'sender@example.test', 'from_name' => 'Original Sender']];
        $expected = ['mail:mailers:smtp:host' => 'mail.example.test', 'mail:mailers:smtp:port' => 587, 'mail:mailers:smtp:encryption' => 'tls', 'mail:mailers:smtp:username' => 'literal-user', 'mail:from:address' => 'sender@example.test', 'mail:from:name' => 'Original Sender', 'mail:mailers:smtp:password' => ':attribute ä secret'];
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $request = UpdateMailSettingsRequest::create('/', 'PUT', $input);
            self::assertSame([], $request->attributes());
            $validator = Validator::make($input, $request->rules());
            self::assertTrue($validator->passes());
            self::assertSame($input, $validator->validated());
            self::assertSame($expected, $request->normalize());
            foreach (['', null] as $empty) {
                $withoutPassword = $input;
                $withoutPassword['smtp']['password'] = $empty;
                self::assertArrayNotHasKey('mail:mailers:smtp:password', UpdateMailSettingsRequest::create('/', 'PUT', $withoutPassword)->normalize());
            }
            $sentinel = $input;
            $sentinel['smtp']['password'] = '!e';
            self::assertSame('!e', UpdateMailSettingsRequest::create('/', 'PUT', $sentinel)->normalize()['mail:mailers:smtp:password']);
            foreach ([
                ['port', 0, 'Der SMTP-Port muss zwischen 1 und 65535 liegen.', 'The smtp.port must be between 1 and 65535.'],
                ['encryption', 'Deutsch', 'Der ausgewählte Wert für Die SMTP-Verschlüsselung ist ungültig.', 'The selected smtp.encryption is invalid.'],
                ['from_address', 'bad address', 'Die Absenderadresse muss eine gültige E-Mail-Adresse sein.', 'The smtp.from address must be a valid email address.'],
            ] as [$field, $value, $de, $en]) {
                $invalid = $input;
                $invalid['smtp'][$field] = $value;
                $validator = Validator::make($invalid, $request->rules());
                self::assertFalse($validator->passes());
                self::assertSame($language === 'de' ? $de : $en, $validator->errors()->first('smtp.'.$field));
                self::assertSame($invalid, $validator->getData());
            }
        }
    }

    public function test_application_api_name_aliases_use_labels_without_changing_mapping(): void
    {
        $request = new StoreUserRequest;
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $rules = Arr::only($request->rules(), ['first_name', 'last_name']);
            self::assertSame(['first_name', 'last_name'], array_keys($rules));
            $validator = Validator::make([], $rules, [], $request->attributes());
            self::assertFalse($validator->passes());
            self::assertSame($language === 'de' ? 'Der Vorname ist erforderlich.' : 'The first name field is required.', $validator->errors()->first('first_name'));
            self::assertSame($language === 'de' ? 'Der Nachname ist erforderlich.' : 'The last name field is required.', $validator->errors()->first('last_name'));
            $input = ['first_name' => 'Original First', 'last_name' => 'Original Last'];
            $validator = Validator::make($input, $rules, [], $request->attributes());
            self::assertTrue($validator->passes());
            self::assertSame($input, $validator->validated());
        }
    }

    public function test_node_action_rules_use_global_labels_and_keep_boundaries(): void
    {
        $rules = CreateNode::rules();
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            foreach (['daemon_listen' => 'Der Daemon-Port', 'daemon_sftp' => 'Der SFTP-Port'] as $field => $label) {
                foreach ([0, 65536] as $invalid) {
                    $validator = Validator::make([$field => $invalid], [$field => $rules[$field]]);
                    self::assertFalse($validator->passes());
                    $message = $language === 'de' ? $label.' muss zwischen 1 und 65535 liegen.' : 'The '.str_replace('_', ' ', $field).' must be between 1 and 65535.';
                    self::assertSame($message, $validator->errors()->first($field));
                }
                foreach ([1, 65535] as $valid) {
                    $validator = Validator::make([$field => $valid], [$field => $rules[$field]]);
                    self::assertSame([$field => $valid], $validator->validated());
                }
            }
            foreach (['memory_overallocate', 'disk_overallocate'] as $field) {
                self::assertFalse(Validator::make([$field => -2], [$field => $rules[$field]])->passes());
                self::assertTrue(Validator::make([$field => -1], [$field => $rules[$field]])->passes());
            }
        }
    }

    public function test_explicit_and_extension_labels_still_take_precedence(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $validator = Validator::make(['smtp' => ['port' => 'unchanged']], ['smtp.port' => 'integer'], [], ['smtp.port' => 'Vendor Port :secret']);
            self::assertFalse($validator->passes());
            self::assertSame($language === 'de' ? 'Vendor Port :secret muss eine ganze Zahl sein.' : 'The Vendor Port :secret must be an integer.', $validator->errors()->first());
            $validator = Validator::make(['extensions' => ['sample' => ['smtp' => ['port' => 'unchanged']]]], ['extensions.sample.smtp.port' => 'integer']);
            self::assertFalse($validator->passes());
            self::assertStringContainsString('extensions.sample.smtp.port', $validator->errors()->first());
        }
    }

    public function test_german_api_rejections_preserve_settings_accounts_and_error_keys(): void
    {
        self::assertSame('germandactyl_test', DB::connection()->getDatabaseName());
        DB::beginTransaction();
        Http::preventStrayRequests();
        Notification::fake();
        config(['app.locale' => 'en', 'pterodactyl.auth.2fa_required' => 0]);
        try {
            foreach (['de', 'en'] as $language) {
                $user = User::factory()->create(['root_admin' => true, 'language' => $language]);
                $this->actingAs($user->withAccessToken(new TransientToken), 'sanctum');
                $settings = Setting::query()->orderBy('id')->get()->toArray();
                $users = User::count();
                $input = ['smtp' => ['host' => 'mail.example.test', 'port' => 0, 'encryption' => 'tls', 'from_address' => 'sender@example.test']];
                $this->putJson('/api/admin/settings/mail', $input)->assertUnprocessable()
                    ->assertJsonPath('errors.0.meta.source_field', 'smtp.port')
                    ->assertJsonPath('errors.0.detail', $language === 'de' ? 'Der SMTP-Port muss zwischen 1 und 65535 liegen.' : 'The smtp.port must be between 1 and 65535.');
                self::assertSame($settings, Setting::query()->orderBy('id')->get()->toArray());
                $this->postJson('/api/admin/users', ['preferences' => ['language' => 'invalid-language']])->assertUnprocessable()
                    ->assertJsonFragment(['source_field' => 'preferences.language', 'rule' => 'in'])
                    ->assertJsonFragment(['detail' => $language === 'de' ? 'Der ausgewählte Wert für Die Sprache ist ungültig.' : 'The selected preferences.language is invalid.']);
                self::assertSame($users, User::count());
                self::assertSame($language, $user->fresh()->language);
            }
            Http::assertNothingSent();
            Notification::assertNothingSent();
        } finally {
            DB::rollBack();
        }
    }
}
