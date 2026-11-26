<?php

declare(strict_types=1);

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\TransientToken;
use Pterodactyl\Exceptions\ApiErrorResponse;
use Pterodactyl\Models\Location;
use Pterodactyl\Models\Mount;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Tag;
use Pterodactyl\Models\User;
use Pterodactyl\Rules\DockerImageList;
use Pterodactyl\Rules\ExtensionFieldValue;
use Pterodactyl\Rules\Fqdn;
use Pterodactyl\Rules\NotInPathHierarchy;
use Pterodactyl\Rules\TagSlug;
use Pterodactyl\Rules\UserEmail;
use Pterodactyl\Rules\Username;
use Pterodactyl\Rules\ValidExtensionSettingColor;
use Pterodactyl\Rules\ValidExtensionSettingType;

final class RuleTranslationTest extends PanelTestCase
{
    public function test_all_new_rule_messages_are_selected_in_both_languages(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $cases = [
                [new Username, '_alice', 'username'],
                [new UserEmail, '-alice@example.test', 'email_dash'],
                [new Fqdn, ['192.0.2.1'], 'fqdn_unresolved'],
                [Fqdn::make('scheme')->setData(['scheme' => 'https']), '192.0.2.1', 'fqdn_https_ip'],
                [new DockerImageList, " \n\t", 'docker_images_empty'],
                [new DockerImageList, 'invalid$image', 'docker_image_invalid', ['image' => 'invalid$image']],
                [new NotInPathHierarchy(['/etc/pterodactyl']), '/etc/pterodactyl/config', 'path_hierarchy', ['attribute' => 'field', 'path' => '/etc/pterodactyl']],
                [new NotInPathHierarchy(['/home/container'], false), '/home/container', 'path_exact', ['attribute' => 'field', 'path' => '/home/container']],
                [new ExtensionFieldValue, ['nested' => ['value']], 'extension_field'],
                [new TagSlug, '0123', 'tag_slug_numeric'],
                [new ValidExtensionSettingColor, 'red', 'setting_color'],
                [new ValidExtensionSettingType('number'), '1', 'setting_number'],
                [new ValidExtensionSettingType('toggle'), 1, 'setting_toggle'],
                [new ValidExtensionSettingType('select', [1]), '1', 'setting_select'],
                [new ValidExtensionSettingType('text'), true, 'setting_text'],
            ];
            foreach ($cases as $case) {
                [$rule, $value, $key] = $case;
                $expected = trans('rules.'.$key, $case[3] ?? []);
                self::assertNotSame('rules.'.$key, $expected);
                self::assertSame([$expected], $this->messages($rule, $value), $language.':'.$key);
            }
        }
    }

    public function test_username_and_email_boundaries_do_not_change(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            foreach (['Alice', 'a_b', 'a.b', 'a-b', '123', 'A1B'] as $value) {
                self::assertSame([], $this->messages(new Username, $value));
            }
            foreach (['ab', '_alice', 'alice_', '-alice', 'alice.', 'jörg', 'alice name', 'alice+1', 123, null, []] as $value) {
                self::assertCount(1, $this->messages(new Username, $value));
            }
            foreach (['-a@example.test', '"-a"@example.test', '-a'] as $value) {
                self::assertCount(1, $this->messages(new UserEmail, $value));
            }
            foreach (['a-b@example.test', '"a-b"@example.test', '_alice@example.test', 'a+tag@example.test', null, [], 123] as $value) {
                self::assertSame([], $this->messages(new UserEmail, $value));
            }
        }
    }

    public function test_fqdn_type_and_https_guards_keep_ipv4_ipv6_and_nested_scheme_handling(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            foreach (['192.0.2.17', '2001:db8::17'] as $ip) {
                self::assertSame([], $this->messages(new Fqdn, $ip));
                self::assertSame([], $this->messages(Fqdn::make('node.scheme')->setData(['node' => ['scheme' => 'http']]), $ip));
                $rule = Fqdn::make('node.scheme')->setData(['node' => ['scheme' => 'https']]);
                self::assertSame([trans('rules.fqdn_https_ip')], $this->messages($rule, $ip));
            }
            foreach ([null, false, 123, [], new stdClass] as $value) {
                self::assertSame([trans('rules.fqdn_unresolved')], $this->messages(new Fqdn, $value));
            }
        }
    }

    public function test_path_guards_preserve_normalization_descendant_boundary_and_literal_paths(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            foreach ([true, false] as $descendants) {
                $rule = new NotInPathHierarchy(['/etc//pterodactyl/'], $descendants);
                foreach (['/etc/pterodactyl', '/etc//pterodactyl/', '/etc/temp/../pterodactyl', '/etc/pterodactyl/child/..'] as $value) {
                    self::assertSame([trans($descendants ? 'rules.path_hierarchy' : 'rules.path_exact', ['attribute' => 'source', 'path' => '/etc/pterodactyl'])], $this->messages($rule, $value, 'source'));
                }
                foreach (['/etc/pterodactyl/config', '/etc/pterodactyl/./keys'] as $value) {
                    self::assertCount($descendants ? 1 : 0, $this->messages($rule, $value));
                }
                foreach (['/etc/pterodactyl-other', '/etc/pterodactyl/../elsewhere', '/srv/data', null, []] as $value) {
                    self::assertSame([], $this->messages($rule, $value));
                }
            }
            $message = $this->messages(new NotInPathHierarchy(['/srv/:date/Grüße']), '/srv/:date/Grüße/secret', 'source.0');
            self::assertStringContainsString('[/srv/:date/Grüße]', $message[0]);
            self::assertStringContainsString('source.0', $message[0]);
        }
    }

    public function test_docker_list_checks_each_line_and_retains_truncation_and_input(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $valid = " Java 21|ghcr.io/pterodactyl/yolks:java_21 \r\n\nregistry.example.test/image:latest\n";
            self::assertSame([], $this->messages(new DockerImageList, $valid));
            self::assertSame(['Java 21|ghcr.io/pterodactyl/yolks:java_21', 'registry.example.test/image:latest'], DockerImageList::lines($valid));
            $bad = '$'.str_repeat('x', 100).':tag';
            self::assertSame([trans('rules.docker_image_invalid', ['image' => Str::limit($bad, 64)])], $this->messages(new DockerImageList, "alpine:latest\n".$bad."\nother$bad"));
            foreach ([null, [], 123] as $value) {
                self::assertSame([], $this->messages(new DockerImageList, $value));
            }
        }
    }

    public function test_extension_value_and_setting_types_preserve_strict_choices_and_nulls(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            foreach ([null, true, false, 0, 1.25, ':value', [], [null, 'a', 12, false]] as $value) {
                self::assertSame([], $this->messages(new ExtensionFieldValue, $value));
            }
            foreach ([new stdClass, [['nested']], ['key' => 'value']] as $value) {
                self::assertCount(1, $this->messages(new ExtensionFieldValue, $value));
            }
            $cases = [
                ['number', [], [null, 0, 1.25], ['1', false, []]],
                ['toggle', [], [null, true, false], [1, 0, 'true']],
                ['select', [0, false, 'one'], [null, 0, false, 'one'], ['0', true, 1]],
                ['text', [], [null, 'secret :value', 12, 1.25], [true, [], new stdClass]],
                ['password', [], [null, 'secret :value', 12], [true, [], new stdClass]],
            ];
            foreach ($cases as [$type, $choices, $allowed, $rejected]) {
                foreach ($allowed as $value) {
                    self::assertSame([], $this->messages(new ValidExtensionSettingType($type, $choices), $value));
                }
                foreach ($rejected as $value) {
                    self::assertCount(1, $this->messages(new ValidExtensionSettingType($type, $choices), $value));
                }
            }
            $deep = 'value';
            for ($i = 0; $i < 11; $i++) {
                $deep = [$deep];
            }
            self::assertSame([trans('rules.setting_text')], $this->messages(new ValidExtensionSettingType('custom'), $deep));
            foreach (['#fff', '#1F2933', '#1f2933ff', 'oklch(0.62 0.19 259.8)', 'OKLCH(62% 0.19 259.8 / 50%)'] as $value) {
                self::assertSame([], $this->messages(new ValidExtensionSettingColor, $value));
            }
            foreach (['red', '#fffff', 'rgb(0,0,0)', 'var(--color)', [], null] as $value) {
                self::assertCount(1, $this->messages(new ValidExtensionSettingColor, $value));
            }
        }
    }

    public function test_numeric_tag_reservation_is_not_relaxed(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            foreach (['0', '000', '123456'] as $value) {
                self::assertTrue(TagSlug::isReserved($value));
                self::assertSame([trans('rules.tag_slug_numeric')], $this->messages(new TagSlug, $value));
            }
            foreach (['tag-123', '123-tag', '-1', '1.2', 'mixed_TAG'] as $value) {
                self::assertFalse(TagSlug::isReserved($value));
                self::assertSame([], $this->messages(new TagSlug, $value));
            }
        }
    }

    public function test_validator_attributes_and_error_metadata_remain_stable(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $input = ['username' => '_alice', 'settings' => ['limit' => '12']];
            $validator = Validator::make($input, ['username' => [new Username], 'settings.limit' => [new ValidExtensionSettingType('number')]], [], ['settings.limit' => 'Custom extension label']);
            self::assertFalse($validator->passes());
            self::assertSame($input, $validator->getData());
            $errors = $validator->errors()->toArray();
            self::assertSame(['username', 'settings.limit'], array_keys($errors));
            self::assertSame($language === 'de'
                ? 'Der Benutzername muss mit einem Buchstaben oder einer Zahl beginnen und enden und darf nur Buchstaben, Zahlen, Bindestriche, Unterstriche und Punkte enthalten.'
                : 'The username must start and end with alpha-numeric characters and contain only letters, numbers, dashes, underscores, and periods.', $errors['username'][0]);
            self::assertSame($language === 'de' ? 'Custom extension label muss eine Zahl sein.' : 'The Custom extension label must be a number.', $errors['settings.limit'][0]);
            $response = ApiErrorResponse::validation(new ValidationException($validator));
            self::assertSame(422, $response->getStatusCode());
            $body = $response->getData(true)['errors'];
            self::assertSame('username', $body[0]['meta']['source_field']);
            self::assertSame('p_username', $body[0]['meta']['rule']);
            self::assertSame('settings.limit', $body[1]['meta']['source_field']);
            self::assertSame('p_valid_extension_setting_type', $body[1]['meta']['rule']);
        }
    }

    public function test_real_admin_requests_localize_rejections_before_any_mutation(): void
    {
        self::assertSame('germandactyl_test', DB::connection()->getDatabaseName());
        DB::beginTransaction();
        Http::preventStrayRequests();
        Notification::fake();
        config(['app.locale' => 'en', 'pterodactyl.auth.2fa_required' => 0]);
        try {
            $location = Location::factory()->create();
            foreach (['de', 'en'] as $language) {
                $user = User::factory()->create(['root_admin' => true, 'language' => $language]);
                $this->actingAs($user->withAccessToken(new TransientToken), 'sanctum');
                $users = User::count();
                $nodes = Node::count();
                $mounts = Mount::count();
                $tags = Tag::count();
                $this->postJson('/api/admin/users', ['email' => 'new-'.$language.'@example.test', 'username' => '_invalid', 'name_first' => 'First', 'name_last' => 'Last'])
                    ->assertUnprocessable()->assertJsonPath('errors.0.meta.source_field', 'username')
                    ->assertJsonPath('errors.0.detail', trans('rules.username', ['attribute' => $language === 'de' ? 'Der Benutzername' : 'username'], $language));
                $this->postJson('/api/admin/users', ['email' => '-new-'.$language.'@example.test', 'username' => 'valid_'.$language, 'name_first' => 'First', 'name_last' => 'Last'])
                    ->assertUnprocessable()->assertJsonPath('errors.0.meta.source_field', 'email')
                    ->assertJsonPath('errors.0.detail', trans('rules.email_dash', ['attribute' => $language === 'de' ? 'Die E-Mail-Adresse' : 'email'], $language));
                $this->postJson('/api/admin/nodes', ['name' => 'Test node', 'location_id' => $location->id, 'fqdn' => '192.0.2.1', 'scheme' => 'https', 'memory' => 1024, 'memory_overallocate' => 0, 'disk' => 1024, 'disk_overallocate' => 0, 'daemon_listen' => 8080, 'daemon_sftp' => 2022])
                    ->assertUnprocessable()->assertJsonPath('errors.0.meta.source_field', 'fqdn')
                    ->assertJsonPath('errors.0.detail', trans('rules.fqdn_https_ip', ['attribute' => $language === 'de' ? 'Der Hostname' : 'fqdn'], $language));
                $this->postJson('/api/admin/mounts', ['name' => 'Test mount', 'source' => '/etc/pterodactyl/config', 'target' => '/home/container/data'])
                    ->assertUnprocessable()->assertJsonPath('errors.0.meta.source_field', 'source')
                    ->assertJsonPath('errors.0.detail', trans('rules.path_hierarchy', ['attribute' => 'source', 'path' => '/etc/pterodactyl'], $language));
                $this->postJson('/api/admin/tags', ['name' => 'Test tag', 'slug' => '00123456789'])
                    ->assertUnprocessable()->assertJsonPath('errors.0.meta.source_field', 'slug')
                    ->assertJsonPath('errors.0.detail', trans('rules.tag_slug_numeric', [], $language));
                self::assertSame($users, User::count());
                self::assertSame($nodes, Node::count());
                self::assertSame($mounts, Mount::count());
                self::assertSame($tags, Tag::count());
            }
            Notification::assertNothingSent();
            Http::assertNothingSent();
        } finally {
            DB::rollBack();
        }
    }

    private function messages(ValidationRule $rule, mixed $value, string $attribute = 'field'): array
    {
        $before = $value;
        $errors = [];
        $rule->validate($attribute, $value, function (string $message) use (&$errors): void {
            $errors[] = $message;
        });
        self::assertSame($before, $value, 'Validation must not translate input values.');

        return $errors;
    }
}
