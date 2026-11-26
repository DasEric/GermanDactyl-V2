<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\TransientToken;
use Pterodactyl\Enum\Permissions;
use Pterodactyl\Exceptions\ApiErrorResponse;
use Pterodactyl\Http\Requests\Api\Admin\Extensions\InstallExtensionRequest;
use Pterodactyl\Http\Requests\Api\Admin\Extensions\UploadExtensionSettingFileRequest;
use Pterodactyl\Http\Requests\Api\Admin\Nodes\StoreNodeRequest;
use Pterodactyl\Http\Requests\Api\Admin\Themes\UploadThemeImageRequest;
use Pterodactyl\Http\Requests\Api\Application\Servers\StoreServerRequest;
use Pterodactyl\Http\Requests\Api\Client\Servers\Backups\ViewBackupRequest;
use Pterodactyl\Http\Requests\Api\Client\Servers\Subusers\StoreSubuserRequest;
use Pterodactyl\Http\Requests\Api\Remote\RemoteRequestNode;
use Pterodactyl\Http\Requests\Concerns\FiltersDeployTags;
use Pterodactyl\Http\Requests\Concerns\ValidatesExtensionFields;
use Pterodactyl\Models\Backup;
use Pterodactyl\Models\Database;
use Pterodactyl\Models\DatabaseHost;
use Pterodactyl\Models\Location;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Subuser;
use Pterodactyl\Models\Tag;
use Pterodactyl\Models\User;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class FormRequestTranslationTest extends PanelTestCase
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

    public function test_all_explicit_attribute_maps_keep_keys_and_select_labels(): void
    {
        $user = ['external_id' => 'external_id', 'name_first' => 'first_name', 'name_last' => 'last_name', 'root_admin' => 'root_admin'];
        $node = ['daemon_base' => 'daemon_base', 'upload_size' => 'upload_size', 'location_id' => 'location', 'public' => 'node_visibility'];
        $maps = [
            'Admin\\ApiKeys\\StoreApiKeyRequest' => ['memo' => 'description'],
            'Admin\\Users\\StoreUserRequest' => $user,
            'Application\\Users\\StoreUserRequest' => $user,
            'Admin\\Locations\\StoreLocationRequest' => ['short' => 'location_identifier', 'long' => 'location_description'],
            'Application\\Locations\\StoreLocationRequest' => ['long' => 'location_description', 'short' => 'location_identifier'],
            'Admin\\Extensions\\InstallExtensionRequest' => ['package' => 'extension_package'],
            'Admin\\Settings\\UpdateGeneralSettingsRequest' => ['branding.name' => 'company_name', 'misc.required_2fa' => 'required_2fa', 'misc.user_avatars_enabled' => 'user_avatars', 'default_locale' => 'default_language'],
            'Admin\\Settings\\UpdateAdvancedSettingsRequest' => ['recaptcha:enabled' => 'recaptcha_enabled', 'recaptcha:secret_key' => 'recaptcha_secret', 'recaptcha:website_key' => 'recaptcha_website', 'pterodactyl:guzzle:timeout' => 'http_timeout', 'pterodactyl:guzzle:connect_timeout' => 'http_connect_timeout', 'pterodactyl:client_features:allocations:enabled' => 'auto_allocations', 'pterodactyl:client_features:allocations:range_start' => 'starting_port', 'pterodactyl:client_features:allocations:range_end' => 'ending_port'],
            'Admin\\Nodes\\StoreNodeRequest' => $node,
            'Application\\Nodes\\StoreNodeRequest' => $node,
            'Admin\\Nodes\\Allocations\\StoreAllocationRequest' => ['ip' => 'ip', 'alias' => 'ip_alias', 'ports' => 'ports'],
            'Admin\\Nodes\\Allocations\\UpdateAllocationRequest' => ['alias' => 'ip_alias'],
            'Admin\\Servers\\UpdateServerDetailsRequest' => ['owner_id' => 'user_id', 'name' => 'server_name'],
            'Application\\Servers\\UpdateServerDetailsRequest' => ['user' => 'user_id', 'name' => 'server_name'],
            'Admin\\Servers\\UpdateServerBuildConfigurationRequest' => ['add_allocation_ids' => 'allocations_add', 'remove_allocation_ids' => 'allocations_remove', 'add_allocation_ids.*' => 'allocation_add', 'remove_allocation_ids.*' => 'allocation_remove', 'database_limit' => 'database_limit', 'allocation_limit' => 'allocation_limit', 'backup_limit' => 'backup_limit'],
            'Application\\Servers\\UpdateServerBuildConfigurationRequest' => ['add_allocations' => 'allocations_add', 'remove_allocations' => 'allocations_remove', 'add_allocations.*' => 'allocation_add', 'remove_allocations.*' => 'allocation_remove', 'feature_limits.databases' => 'database_limit', 'feature_limits.allocations' => 'allocation_limit', 'feature_limits.backups' => 'backup_limit'],
            'Admin\\Servers\\Databases\\StoreDatabaseRequest' => ['database_host_id' => 'database_host', 'remote' => 'remote_connection', 'database' => 'database_name', 'max_connections' => 'max_connections'],
            'Application\\Servers\\Databases\\StoreServerDatabaseRequest' => ['host' => 'database_host', 'remote' => 'remote_connection', 'database' => 'database_name'],
        ];
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            foreach ($maps as $suffix => $map) {
                $class = 'Pterodactyl\\Http\\Requests\\Api\\'.$suffix;
                $attributes = (new $class)->attributes();
                self::assertSame(array_keys($map), array_keys($attributes));
                foreach ($map as $field => $key) {
                    self::assertSame(trans('request_fields.'.$key), $attributes[$field]);
                    self::assertNotSame('request_fields.'.$key, $attributes[$field]);
                }
            }
        }
    }

    public function test_attribute_replacement_keeps_wildcard_and_colon_field_metadata(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $request = new Pterodactyl\Http\Requests\Api\Admin\Servers\UpdateServerBuildConfigurationRequest;
            $input = ['add_allocation_ids' => ['unchanged']];
            $validator = Validator::make($input, ['add_allocation_ids.*' => ['integer']], [], $request->attributes());
            self::assertFalse($validator->passes());
            self::assertSame($input, $validator->getData());
            $body = ApiErrorResponse::validation(new ValidationException($validator))->getData(true);
            self::assertSame('add_allocation_ids.0', $body['errors'][0]['meta']['source_field']);
            self::assertSame('integer', $body['errors'][0]['meta']['rule']);
            self::assertSame($language === 'de' ? 'Die hinzuzufügende Zuweisung muss eine ganze Zahl sein.' : 'The allocation to add must be an integer.', $body['errors'][0]['detail']);
            $request = new Pterodactyl\Http\Requests\Api\Admin\Settings\UpdateAdvancedSettingsRequest;
            $validator = Validator::make(['pterodactyl:guzzle:timeout' => 'unchanged'], ['pterodactyl:guzzle:timeout' => ['integer']], [], $request->attributes());
            self::assertFalse($validator->passes());
            $body = ApiErrorResponse::validation(new ValidationException($validator))->getData(true);
            self::assertSame('pterodactyl:guzzle:timeout', $body['errors'][0]['meta']['source_field']);
            self::assertSame($language === 'de' ? 'Das Zeitlimit für HTTP-Anfragen muss eine ganze Zahl sein.' : 'The HTTP Request Timeout must be an integer.', $body['errors'][0]['detail']);
        }
    }

    public function test_node_mixed_content_guard_keeps_exact_transport_conditions(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            foreach ([['https', 'http', true], ['http', 'http', false], ['https', 'https', false], ['http', 'https', false]] as [$panel, $node, $fails]) {
                $request = StoreNodeRequest::create($panel.'://panel.example.test/node', 'POST', ['scheme' => $node]);
                $validator = Validator::make([], []);
                foreach ($request->after() as $callback) {
                    $callback($validator);
                }
                self::assertSame($fails ? ['scheme' => [trans('requests.node_mixed_content')]] : [], $validator->errors()->toArray());
                self::assertSame($node, $request->input('scheme'));
            }
            $admin = User::factory()->create(['root_admin' => true, 'language' => $language]);
            $this->actingAs($admin->withAccessToken(new TransientToken), 'sanctum');
            $count = Node::count();
            $location = Location::factory()->create();
            $this->postJson('https://panel.example.test/api/admin/nodes', ['name' => 'Node', 'location_id' => $location->id, 'scheme' => 'http', 'fqdn' => '192.0.2.1', 'memory' => 1024, 'memory_overallocate' => 0, 'disk' => 1024, 'disk_overallocate' => 0, 'daemon_listen' => 8080, 'daemon_sftp' => 2022])
                ->assertUnprocessable()->assertJsonPath('errors.0.meta.source_field', 'scheme')->assertJsonPath('errors.0.detail', trans('requests.node_mixed_content', [], $language));
            self::assertSame($count, Node::count());
        }
        Http::assertNothingSent();
    }

    public function test_extension_value_structure_depth_and_ignored_extensions_are_preserved(): void
    {
        $deep = 'UNCHANGED';
        for ($i = 0; $i < 12; $i++) {
            $deep = ['nested' => $deep];
        }
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            foreach ([
                ['not-object', 'extensions', 'extension_values_object'],
                [['list'], 'extensions', 'extension_values_object'],
                [['sample:tag' => 'string'], 'extensions.sample:tag', 'extension_fields_object'],
                [['sample:tag' => ['list']], 'extensions.sample:tag', 'extension_fields_object'],
                [['sample:tag' => $deep], 'extensions.sample:tag', 'extension_fields_depth'],
            ] as [$input, $field, $key]) {
                $request = $this->extensionProbe($input);
                $validator = Validator::make([], []);
                self::assertSame([], $request->inspectSubmitted($validator, ['sample:tag']));
                self::assertSame([$field => [trans('requests.'.$key, ['extension' => 'sample:tag'])]], $validator->errors()->toArray());
                self::assertSame($input, $request->input('extensions'));
            }
            $values = ['sample:tag' => ['text' => 'ä :tag', 'secret' => 'unchanged'], 'inactive' => $deep];
            $request = $this->extensionProbe($values);
            $validator = Validator::make([], []);
            self::assertSame(['sample:tag' => $values['sample:tag']], $request->inspectSubmitted($validator, ['sample:tag']));
            self::assertSame([], $validator->errors()->toArray());
            self::assertSame($values, $request->input('extensions'));
        }
    }

    public function test_deploy_tags_keep_id_slug_legacy_and_placeholder_values(): void
    {
        $tag = Tag::factory()->create(['slug' => 'gdv2-premium']);
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $request = new class extends FormRequest
            {
                use FiltersDeployTags { validateDeployTagsExist as public check;
                    resolveDeployTagSlugs as public slugs; }
            };
            $input = ['GDV2-PREMIUM', $tag->id, '999999999', ' missing:attribute ', 'missing:attribute'];
            $request->merge(['deploy' => ['tags' => $input]]);
            $validator = Validator::make([], []);
            $request->check($validator);
            self::assertSame(['deploy.tags' => [trans('requests.deploy_tag_missing', ['tag' => 'missing:attribute'])]], $validator->errors()->toArray());
            self::assertSame([$tag->slug], $request->slugs());
            self::assertSame($input, $request->input('deploy.tags'));
            $rules = (new StoreServerRequest)->rules()['deploy.tags.*'];
            foreach ([true, 1.5, [], new stdClass] as $invalid) {
                $errors = [];
                $rules[0]('deploy.tags.0', $invalid, function (string $message) use (&$errors): void {
                    $errors[] = $message;
                });
                self::assertSame([trans('requests.deploy_tag_reference', ['attribute' => 'deploy.tags.0'])], $errors);
            }
            foreach ([$tag->id, 'gdv2-premium', '999999999'] as $valid) {
                $rules[0]('deploy.tags.0', $valid, fn () => self::fail('Valid tag reference rejected.'));
            }
        }
    }

    public function test_upload_and_remote_guards_keep_identity_payload_and_exception_types(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            foreach ([[new InstallExtensionRequest, 'payload', 'package', 'upload_package_missing'], [new UploadThemeImageRequest, 'upload', 'file', 'upload_image_missing'], [new UploadExtensionSettingFileRequest, 'upload', 'file', 'upload_setting_missing']] as [$request, $method, $field, $key]) {
                try {
                    $request->$method();
                    self::fail('Missing upload accepted.');
                } catch (UnexpectedValueException $exception) {
                    self::assertSame(trans('requests.'.$key), $exception->getMessage());
                }
                $file = UploadedFile::fake()->createWithContent('Grüße.pteroext', 'original :payload bytes');
                // file() caches the first lookup; success gets its own incoming request.
                $class = $request::class;
                $request = new $class;
                $request->files->set($field, $file);
                $result = $request->$method();
                if ($method === 'payload') {
                    self::assertSame(['package' => $file, 'enable' => false, 'replace' => false], $result);
                } else {
                    self::assertSame($file, $result);
                }
                self::assertSame('original :payload bytes', $file->getContent());
            }
            $request = new Request;
            try {
                RemoteRequestNode::get($request);
                self::fail('Missing node accepted.');
            } catch (UnexpectedValueException $exception) {
                self::assertSame(trans('requests.remote_node_missing'), $exception->getMessage());
            }
            $node = new Node;
            $request->attributes->set('node', $node);
            self::assertSame($node, RemoteRequestNode::get($request));
        }
    }

    public function test_subuser_assignment_and_deletion_rejections_keep_existing_access(): void
    {
        foreach (['de', 'en'] as $language) {
            $server = Server::factory()->withRelationships()->create();
            $actor = User::factory()->create(['language' => $language]);
            $target = User::factory()->create();
            Subuser::factory()->create(['server_id' => $server->id, 'user_id' => $actor->id, 'permissions' => [Permissions::UserCreate->value, Permissions::UserDelete->value, Permissions::UserRead->value]]);
            $membership = Subuser::factory()->create(['server_id' => $server->id, 'user_id' => $target->id, 'permissions' => [Permissions::ControlStart->value, Permissions::WebsocketConnect->value]]);
            // Creating the existing memberships sends invitations; isolate the rejected operations.
            Notification::fake();
            $this->actingAs($actor->withAccessToken(new TransientToken), 'sanctum');
            $count = $server->subusers()->count();
            $base = '/api/client/servers/'.$server->uuid.'/users';
            $this->postJson($base, ['email' => 'not-created-'.$language.'@example.test', 'permissions' => [Permissions::ControlStart->value]])
                ->assertForbidden()->assertJsonPath('errors.0.code', 'HttpForbiddenException')->assertJsonPath('errors.0.detail', trans('requests.subuser_assign_denied', [], $language));
            $this->deleteJson($base.'/'.$target->uuid)
                ->assertForbidden()->assertJsonPath('errors.0.detail', trans('requests.subuser_remove_denied', [], $language));
            self::assertSame($count, $server->subusers()->count());
            self::assertSame([Permissions::ControlStart->value, Permissions::WebsocketConnect->value], $membership->fresh()->permissions);
            self::assertFalse(User::where('email', 'not-created-'.$language.'@example.test')->exists());
            Notification::assertNothingSent();
        }
        Notification::assertNothingSent();
        Http::assertNothingSent();
    }

    public function test_database_duplicate_and_extension_shape_errors_use_user_language(): void
    {
        foreach (['de', 'en'] as $language) {
            $server = Server::factory()->withRelationships()->create(['database_limit' => 5]);
            $owner = User::findOrFail($server->owner_id);
            $owner->language = $language;
            $this->actingAs($owner->withAccessToken(new TransientToken), 'sanctum');
            $host = DatabaseHost::factory()->create();
            $database = Database::factory()->create(['server_id' => $server->id, 'database_host_id' => $host->id, 'database' => 's'.$server->id.'_same']);
            $this->postJson('/api/client/servers/'.$server->uuid.'/databases', ['database' => 'same', 'remote' => '%'])
                ->assertBadRequest()->assertJsonPath('errors.0.code', 'DuplicateDatabaseNameException')->assertJsonPath('errors.0.detail', trans('server/operations.database.duplicate', [], $language));
            self::assertSame(1, $server->databases()->count());
            self::assertSame('s'.$server->id.'_same', $database->fresh()->database);
            // The existing routed uniqueness query falls through to the action's 400.
            // Exercise the request's message override separately without changing that behavior.
            $request = new Pterodactyl\Http\Requests\Api\Client\Servers\Databases\StoreDatabaseRequest;
            $validator = Validator::make(['database' => $database->database], ['database' => ['unique:databases,database']], $request->messages());
            self::assertFalse($validator->passes());
            $response = ApiErrorResponse::validation(new ValidationException($validator));
            self::assertSame(422, $response->getStatusCode());
            self::assertSame(trans('requests.database_name_taken'), $response->getData(true)['errors'][0]['detail']);
            $admin = User::factory()->create(['root_admin' => true, 'language' => $language]);
            $this->actingAs($admin->withAccessToken(new TransientToken), 'sanctum');
            $count = User::count();
            $this->postJson('/api/admin/users', ['email' => 'not-created-'.$language.'@example.test', 'username' => 'valid_'.$language, 'name_first' => 'First', 'name_last' => 'Last', 'extensions' => 'wrong-shape'])
                ->assertUnprocessable()->assertJsonPath('errors.0.meta.source_field', 'extensions')->assertJsonPath('errors.0.detail', trans('requests.extension_values_object', [], $language));
            self::assertSame($count, User::count());
        }
        Notification::assertNothingSent();
        Http::assertNothingSent();
    }

    public function test_backup_and_subuser_internal_context_guards_keep_resource_binding(): void
    {
        $server = Server::factory()->withRelationships()->create();
        $owner = User::findOrFail($server->owner_id);
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $backupRequest = new class($server) extends ViewBackupRequest
            {
                public function __construct(private Server $fixtureServer)
                {
                    parent::__construct();
                }

                public function parameter(string $key, string $expect): Model
                {
                    return $this->fixtureServer;
                }
            };
            $subuserRequest = new class($server) extends StoreSubuserRequest
            {
                public function __construct(private Server $fixtureServer)
                {
                    parent::__construct();
                }

                public function parameter(string $key, string $expect): Model
                {
                    return $this->fixtureServer;
                }
            };
            foreach ([[$backupRequest, 'backup_route_missing'], [$subuserRequest, 'subuser_route_missing']] as [$request, $key]) {
                $request->setUserResolver(fn () => $owner);
                try {
                    $request->authorize();
                    self::fail('Missing route accepted.');
                } catch (UnexpectedValueException $exception) {
                    self::assertSame(trans('requests.'.$key), $exception->getMessage());
                }
            }
            try {
                $subuserRequest->subuser();
                self::fail('Missing subuser accepted.');
            } catch (UnexpectedValueException $exception) {
                self::assertSame(trans('requests.subuser_attribute_missing'), $exception->getMessage());
            }
            $subuser = new Subuser;
            $subuserRequest->attributes->set('subuser', $subuser);
            self::assertSame($subuser, $subuserRequest->subuser());
            $route = new Route('GET', '/probe', fn () => null);
            $route->bind($backupRequest);
            $backup = new Backup(['server_id' => $server->id + 1]);
            $route->setParameter('backup', $backup);
            $backupRequest->setRouteResolver(fn () => $route);
            try {
                $backupRequest->authorize();
                self::fail('Foreign backup accepted.');
            } catch (NotFoundHttpException $exception) {
                self::assertSame(404, $exception->getStatusCode());
                self::assertSame(trans('requests.backup_resource_missing'), $exception->getMessage());
            }
            $backup->server_id = $server->id;
            self::assertTrue($backupRequest->authorize());
        }
    }

    private function extensionProbe(mixed $input): FormRequest
    {
        $request = new class extends FormRequest
        {
            use ValidatesExtensionFields { submittedExtensionValues as public inspectSubmitted; }

            protected function extensionFieldsModel(): Model|string
            {
                return User::class;
            }
        };
        $request->merge(['extensions' => $input]);

        return $request;
    }
}
