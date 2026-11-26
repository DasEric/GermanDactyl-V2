<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\TransientToken;
use Pterodactyl\Exceptions\ApiErrorResponse;
use Pterodactyl\Models\Mount;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\User;

final class FrameworkCatalogTranslationTest extends PanelTestCase
{
    public function test_every_installed_framework_runtime_message_has_a_direct_german_value(): void
    {
        $files = glob(base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/*.php'));
        self::assertNotEmpty($files);
        foreach ($files as $file) {
            $group = basename($file, '.php');
            $framework = require $file;
            // These are user-defined maps/example data, not framework messages.
            unset($framework['attributes'], $framework['custom']);
            $german = require resource_path('lang/de/'.$group.'.php');
            foreach (Arr::dot($framework) as $key => $english) {
                $path = $group.'.'.$key;
                self::assertIsString($english, $path);
                self::assertTrue(Arr::has($german, $key), 'Missing direct German message: '.$path);
                $translated = Arr::get($german, $key);
                self::assertIsString($translated, $path);
                self::assertNotSame('', mb_trim($translated), $path);
                self::assertNotSame($english, $translated, 'English fallback copied into German: '.$path);
                preg_match_all('/:([a-zA-Z_][a-zA-Z0-9_]*)/', $english, $en);
                preg_match_all('/:([a-zA-Z_][a-zA-Z0-9_]*)/', $translated, $de);
                $en = array_values(array_unique($en[1]));
                $de = array_values(array_unique($de[1]));
                sort($en);
                sort($de);
                self::assertSame($en, $de, 'Required replacement values changed: '.$path);
                self::assertSame($translated, $this->app['translator']->get($path, [], 'de', false), 'Fallback-free lookup mismatch: '.$path);
            }
        }
    }

    public function test_missing_framework_rules_render_german_and_preserve_acceptance(): void
    {
        $badFile = UploadedFile::fake()->createWithContent('original.exe', 'unchanged bytes');
        $goodFile = UploadedFile::fake()->createWithContent('original.txt', 'unchanged bytes');
        $cases = [
            ['any_of', Rule::anyOf([['integer:strict'], ['string']]), ['field' => false], ['field' => 12], 'Feld ist ungültig.'],
            ['array_keys', 'array_keys:allowed', ['field' => ['wrong' => 'unchanged']], ['field' => ['allowed' => 'unchanged']], 'Feld darf nur folgende Schlüssel enthalten: allowed.'],
            ['base64', 'base64', ['field' => 'not base64!'], ['field' => 'YWJj'], 'Feld muss eine gültige Base64-Zeichenfolge sein.'],
            ['contains', 'contains:required', ['field' => ['other']], ['field' => ['required']], 'In Feld fehlt ein erforderlicher Wert.'],
            ['doesnt_contain', 'doesnt_contain:blocked', ['field' => ['blocked']], ['field' => ['allowed']], 'Feld darf keinen der folgenden Werte enthalten: blocked.'],
            ['encoding', 'encoding:UTF-8', ['field' => "\xFF"], ['field' => 'Grüße'], 'Feld muss in UTF-8 kodiert sein.'],
            ['extensions', 'extensions:txt', ['field' => $badFile], ['field' => $goodFile], 'Feld muss eine Datei mit einer dieser Endungen sein: txt.'],
            ['in_array_keys', 'in_array_keys:required', ['field' => ['other' => 1]], ['field' => ['required' => 1]], 'Feld muss mindestens einen der folgenden Schlüssel enthalten: required.'],
            ['missing', 'missing', ['field' => 'original'], [], 'Feld darf nicht vorhanden sein.'],
            ['missing_if', 'missing_if:state,on', ['field' => 'original', 'state' => 'on'], ['field' => 'original', 'state' => 'off'], 'Feld darf nicht vorhanden sein, wenn Status den Wert on hat.'],
            ['missing_unless', 'missing_unless:state,on', ['field' => 'original', 'state' => 'off'], ['field' => 'original', 'state' => 'on'], 'Feld darf nur vorhanden sein, wenn Status den Wert on hat.'],
            ['missing_with', 'missing_with:state', ['field' => 'original', 'state' => 'on'], ['field' => 'original'], 'Feld darf nicht vorhanden sein, wenn Status vorhanden ist.'],
            ['missing_with_all', 'missing_with_all:state,other', ['field' => 'original', 'state' => 'on', 'other' => 'yes'], ['field' => 'original', 'state' => 'on'], 'Feld darf nicht vorhanden sein, wenn alle folgenden Felder vorhanden sind: Status / Zusatz.'],
            ['present_if', 'present_if:state,on', ['state' => 'on'], ['field' => null, 'state' => 'on'], 'Feld muss vorhanden sein, wenn Status den Wert on hat.'],
            ['present_unless', 'present_unless:state,on', ['state' => 'off'], ['state' => 'on'], 'Feld muss vorhanden sein, sofern Status nicht den Wert on hat.'],
            ['present_with', 'present_with:state', ['state' => 'on'], ['field' => null, 'state' => 'on'], 'Feld muss vorhanden sein, wenn Status vorhanden ist.'],
            ['present_with_all', 'present_with_all:state,other', ['state' => 'on', 'other' => 'yes'], ['state' => 'on'], 'Feld muss vorhanden sein, wenn alle folgenden Felder vorhanden sind: Status / Zusatz.'],
            ['prohibited_if_accepted', 'prohibited_if_accepted:state', ['field' => 'original', 'state' => 'yes'], ['field' => 'original', 'state' => 'no'], 'Feld ist nicht erlaubt, wenn Status akzeptiert wird.'],
            ['prohibited_if_declined', 'prohibited_if_declined:state', ['field' => 'original', 'state' => 'no'], ['field' => 'original', 'state' => 'yes'], 'Feld ist nicht erlaubt, wenn Status abgelehnt wird.'],
            ['required_if_declined', 'required_if_declined:state', ['state' => 'no'], ['field' => 'original', 'state' => 'no'], 'Feld ist erforderlich, wenn Status abgelehnt wird.'],
        ];
        $attributes = ['field' => 'Feld', 'state' => 'Status', 'other' => 'Zusatz'];
        foreach ($cases as [$key, $rule, $input, $valid, $german]) {
            $errors = [];
            $failed = [];
            foreach (['de', 'en'] as $language) {
                $this->app->setLocale($language);
                $validator = Validator::make($input, ['field' => [$rule]], [], $attributes);
                self::assertFalse($validator->passes(), $language.':'.$key);
                self::assertSame($input, $validator->getData(), $key);
                $errors[$language] = $validator->errors()->first('field');
                $failed[$language] = $validator->failed();
                $passing = Validator::make($valid, ['field' => [$rule]], [], $attributes);
                self::assertTrue($passing->passes(), $language.':'.$key);
                self::assertSame(array_intersect_key($valid, ['field' => true]), $passing->validated(), $key);
                self::assertSame($valid, $passing->getData(), $key);
            }
            self::assertSame($german, $errors['de'], $key);
            self::assertNotSame($errors['en'], $errors['de'], $key);
            self::assertStringNotContainsString('validation.', $errors['en'], $key);
            self::assertSame($failed['en'], $failed['de'], $key);
        }
        self::assertSame('unchanged bytes', $badFile->getContent());
        self::assertSame('unchanged bytes', $goodFile->getContent());
    }

    public function test_gate_rule_translation_keeps_permission_decisions_and_payload(): void
    {
        $user = $this->user('de');
        $this->actingAs($user);
        $seen = [];
        Gate::define('gdv2-framework-probe', function (User $actor, string $value) use ($user, &$seen): bool {
            self::assertSame($user, $actor);
            $seen[] = $value;

            return $value === 'allowed';
        });
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $validator = Validator::make(['field' => 'denied:original'], ['field' => Rule::can('gdv2-framework-probe')]);
            self::assertFalse($validator->passes());
            self::assertSame($language === 'de' ? 'field enthält einen Wert, für den die Berechtigung fehlt.' : 'The field field contains an unauthorized value.', $validator->errors()->first('field'));
            self::assertTrue(Validator::make(['field' => 'allowed'], ['field' => Rule::can('gdv2-framework-probe')])->passes());
        }
        self::assertSame(['denied:original', 'allowed', 'denied:original', 'allowed'], $seen);
    }

    public function test_auth_and_validation_lookups_do_not_use_english_fallback(): void
    {
        $translator = $this->app['translator'];
        self::assertSame('Das angegebene Passwort ist falsch.', $translator->get('auth.password', [], 'de', false));
        self::assertSame('The provided password is incorrect.', $translator->get('auth.password', [], 'en', false));
        self::assertSame('Feld muss vorhanden sein, wenn Status den Wert Original hat.', $translator->get('validation.present_if', ['attribute' => 'Feld', 'other' => 'Status', 'value' => 'Original'], 'de', false));
    }

    public function test_wildcard_validation_keeps_field_rule_and_status_metadata(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $input = ['nodes' => [false]];
            $validator = Validator::make($input, ['nodes.*' => [Rule::anyOf([['integer:strict'], ['string']])]]);
            self::assertFalse($validator->passes());
            $response = ApiErrorResponse::validation(new ValidationException($validator));
            self::assertSame(422, $response->getStatusCode());
            $error = $response->getData(true)['errors'][0];
            self::assertSame('nodes.0', $error['meta']['source_field']);
            self::assertSame('any_of', $error['meta']['rule']);
            self::assertSame($language === 'de' ? 'nodes.0 ist ungültig.' : 'The nodes.0 field is invalid.', $error['detail']);
            self::assertSame($input, $validator->getData());
        }
    }

    public function test_real_admin_mount_request_translates_framework_failure_before_mutation(): void
    {
        self::assertSame('germandactyl_test', DB::connection()->getDatabaseName());
        DB::beginTransaction();
        Http::preventStrayRequests();
        config(['app.locale' => 'en', 'pterodactyl.auth.2fa_required' => 0]);
        try {
            $mount = Mount::factory()->create();
            $node = Node::factory()->withLocation()->create();
            $mount->nodes()->attach($node);
            foreach (['de', 'en'] as $language) {
                $admin = User::factory()->create(['root_admin' => true, 'language' => $language]);
                $this->actingAs($admin->withAccessToken(new TransientToken), 'sanctum');
                $this->postJson('/api/admin/mounts/'.$mount->id.'/nodes', ['nodes' => [false]])
                    ->assertUnprocessable()->assertJsonPath('errors.0.meta.source_field', 'nodes.0')->assertJsonPath('errors.0.meta.rule', 'any_of')
                    ->assertJsonPath('errors.0.detail', $language === 'de' ? 'nodes.0 ist ungültig.' : 'The nodes.0 field is invalid.');
                self::assertSame([$node->id], $mount->nodes()->pluck('nodes.id')->all());
            }
            Http::assertNothingSent();
        } finally {
            DB::rollBack();
        }
    }
}
