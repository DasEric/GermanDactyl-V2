<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Access\Response as AccessResponse;
use Illuminate\Http\Client\Response as ClientResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route as Routes;
use Illuminate\Support\Facades\Validator;
use Laravel\Sanctum\TransientToken;
use Pterodactyl\Actions\Servers\SendServerCommand;
use Pterodactyl\Actions\Servers\ToggleServerSuspension;
use Pterodactyl\Actions\Servers\UpdateServerBuild;
use Pterodactyl\Contracts\Files\ListsDirectories;
use Pterodactyl\Contracts\Files\WritesFileContents;
use Pterodactyl\Contracts\Servers\UpdatesServerDockerImage;
use Pterodactyl\Contracts\Servers\UpdatesServerVariable;
use Pterodactyl\Exceptions\ApiErrorResponse;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Exceptions\Http\Server\ServerStateConflictException;
use Pterodactyl\Http\Controllers\Api\Client\Servers\FileController;
use Pterodactyl\Http\Controllers\Api\Client\Servers\SettingsController;
use Pterodactyl\Http\Controllers\Api\Client\Servers\StartupController;
use Pterodactyl\Http\Controllers\Api\Client\Servers\WebsocketController;
use Pterodactyl\Http\Middleware\Api\Client\Server\ResourceBelongsToServer;
use Pterodactyl\Http\Requests\Api\ApiRequest;
use Pterodactyl\Http\Requests\Api\Application\ApplicationApiRequest;
use Pterodactyl\Http\Requests\Api\Client\ClientApiRequest;
use Pterodactyl\Http\Requests\Api\Client\Servers\Files\WriteFileContentRequest;
use Pterodactyl\Http\Requests\Api\Client\Servers\Settings\SetDockerImageRequest;
use Pterodactyl\Http\Requests\Api\Client\Servers\Startup\UpdateStartupVariableRequest;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Backup;
use Pterodactyl\Models\Database;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Schedule;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\ServerTransfer;
use Pterodactyl\Models\Subuser;
use Pterodactyl\Models\Task;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Nodes\NodeJwt;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class GermanDactylDeniedRequest extends ApiRequest
{
    public function authorize(): bool
    {
        return false;
    }

    public function rules(): array
    {
        throw new LogicException('Denied requests must not reach validation.');
    }
}

class GermanDactylPolicyRequest extends ApiRequest
{
    public function authorize(): AccessResponse
    {
        return AccessResponse::deny('Extension-defined policy message', 'opaque-policy-code');
    }
}

final class ServerErrorTranslationTest extends PanelTestCase
{
    public function test_form_request_denial_is_localized_without_replacing_custom_policy_messages(): void
    {
        config(['app.locale' => 'en', 'pterodactyl.auth.2fa_required' => 0]);
        Routes::middleware('api')->get('/api/gdv2-denied-request', fn (GermanDactylDeniedRequest $request) => response()->noContent());
        foreach (['de', 'en'] as $language) {
            $this->actingAs($this->user($language)->withAccessToken(new TransientToken), 'sanctum');
            $this->getJson('/api/gdv2-denied-request')->assertForbidden()->assertJsonPath('errors.0.code', 'AccessDeniedHttpException')
                ->assertJsonPath('errors.0.detail', $language === 'de' ? 'Du hast keine Berechtigung für diese Aktion.' : 'This action is unauthorized.');
            $request = (new GermanDactylPolicyRequest)->setContainer($this->app);
            try {
                $request->validateResolved();
                self::fail('Denied policy was accepted.');
            } catch (AuthorizationException $exception) {
                self::assertSame('Extension-defined policy message', $exception->getMessage());
                self::assertSame('opaque-policy-code', $exception->getCode());
            }
        }
    }

    public function test_server_state_errors_keep_priority_status_and_original_cause(): void
    {
        $cases = [
            [null, false, false, 'unsupported'],
            [Server::STATUS_SUSPENDED, true, true, 'suspended'],
            [Server::STATUS_INSTALLING, true, true, 'maintenance'],
            [Server::STATUS_INSTALLING, false, true, 'installing'],
            [Server::STATUS_INSTALL_FAILED, false, false, 'installing'],
            [Server::STATUS_RESTORING_BACKUP, false, true, 'restoring'],
            [null, false, true, 'transferring'],
        ];
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            foreach ($cases as [$status, $maintenance, $transfer, $key]) {
                $server = $this->server($status, $maintenance, $transfer);
                $previous = new RuntimeException('unchanged internal cause');
                $exception = new ServerStateConflictException($server, $previous);
                self::assertSame(409, $exception->getStatusCode());
                self::assertSame($previous, $exception->getPrevious());
                self::assertSame(trans('server/errors.state.'.$key), $exception->getMessage());
                self::assertSame($status, $server->status);
                $response = ApiErrorResponse::render($exception);
                self::assertSame('409', $response->getData(true)['errors'][0]['status']);
                self::assertSame('ServerStateConflictException', $response->getData(true)['errors'][0]['code']);
            }
        }
    }

    public function test_request_context_errors_keep_parameters_and_exception_types(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $request = new class extends ApiRequest {};
            $this->internalError(fn () => $request->parameter('server', Server::class), InvalidArgumentException::class, 'requests.route_missing');
            $route = new Route('GET', '/probe', fn () => null);
            $route->bind($request);
            $request->setRouteResolver(fn () => $route);
            $route->setParameter('server', 'opaque-id');
            $this->internalError(fn () => $request->parameter('server', Server::class), InvalidArgumentException::class, 'requests.parameter_invalid', ['key' => 'server']);
            $server = $this->server();
            $route->setParameter('server', $server);
            $this->internalError(fn () => $request->parameter('server', Server::class), InvalidArgumentException::class, 'requests.parameter_missing', ['key' => 'server']);
            $server->exists = true;
            self::assertSame($server, $request->parameter('server', Server::class));
            $request->setValidator(Validator::make(['per_page' => 'not-an-integer'], ['per_page' => ['string']]));
            $this->internalError(fn () => $request->perPage(), InvalidArgumentException::class, 'requests.per_page_invalid');
            $request->setValidator(Validator::make(['per_page' => '25'], ['per_page' => ['integer']]));
            self::assertSame(25, $request->perPage());
            $request->setValidator(Validator::make([], []));
            self::assertSame(50, $request->perPage());
            $acl = new class extends ApplicationApiRequest {};
            $this->internalError(fn () => $acl->authorize(), Pterodactyl\Exceptions\PterodactylException::class, 'requests.acl_resource_missing');
            $acl = new class extends ApplicationApiRequest
            {
                protected ?string $resource = 'servers';
            };
            $acl->setUserResolver(fn () => null);
            $this->internalError(fn () => $acl->authorize(), Pterodactyl\Exceptions\PterodactylException::class, 'requests.application_user_missing');
            $acl->setUserResolver(fn () => $this->user($language)->withAccessToken(new TransientToken));
            self::assertTrue($acl->authorize());
        }
    }

    public function test_real_server_routes_localize_state_and_startup_errors(): void
    {
        self::assertSame('germandactyl_test', DB::connection()->getDatabaseName());
        config(['app.locale' => 'en', 'pterodactyl.auth.2fa_required' => 0]);
        Http::fake();
        DB::beginTransaction();
        try {
            foreach (['de', 'en'] as $language) {
                $server = Server::factory()->withRelationships()->create();
                $owner = User::findOrFail($server->owner_id);
                $owner->language = $language;
                $this->actingAs($owner->withAccessToken(new TransientToken), 'sanctum');
                $endpoint = '/api/client/servers/'.$server->uuid;
                $server->update(['status' => Server::STATUS_SUSPENDED]);
                $this->putJson($endpoint.'/startup/variable', ['key' => 'DOES_NOT_EXIST', 'value' => 'UNCHANGED'])
                    ->assertStatus(409)->assertJsonPath('errors.0.detail', trans('server/errors.state.suspended', [], $language));
                $server->update(['status' => null]);
                $this->putJson($endpoint.'/startup/variable', ['key' => 'DOES_NOT_EXIST', 'value' => 'UNCHANGED'])
                    ->assertStatus(400)->assertJsonPath('errors.0.detail', trans('server/errors.variable_missing', [], $language));
                $variable = EggVariable::factory()->create(['egg_id' => $server->egg_id, 'env_variable' => 'READ_ONLY', 'user_viewable' => true, 'user_editable' => false]);
                $this->putJson($endpoint.'/startup/variable', ['key' => 'READ_ONLY', 'value' => 'UNCHANGED'])
                    ->assertStatus(400)->assertJsonPath('errors.0.detail', trans('server/errors.variable_readonly', [], $language));
                self::assertFalse($server->serverVariables()->where('variable_id', $variable->id)->exists());
            }
            Http::assertNothingSent();
        } finally {
            DB::rollBack();
        }
    }

    public function test_wings_error_wrappers_keep_remote_text_ids_status_policy_and_logs(): void
    {
        config(['app.debug' => false]);
        $opaque = 'remote "message" /ä :request_id :error %s';
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            foreach ([200, 302, 400, 401, 404, 422, 429, 500, 502, 504] as $status) {
                foreach ([true, false] as $useStatus) {
                    $previous = new RuntimeException('Original diagnostic');
                    $response = new ClientResponse(new PsrResponse($status, ['X-Request-Id' => 'request-ä-17'], json_encode(['error' => $opaque])));
                    $exception = new DaemonConnectionException($previous, $useStatus, $response);
                    $expectedStatus = ! $useStatus ? 504 : ($status < 400 ? 502 : $status);
                    $fallback = trans('server/errors.connection.failed', ['code' => $status, 'request_id' => 'request-ä-17']);
                    $message = $expectedStatus >= 500 ? $fallback : trans('server/errors.connection.remote', ['error' => $opaque, 'request_id' => 'request-ä-17']);
                    self::assertSame($expectedStatus, $exception->getStatusCode());
                    self::assertSame($previous, $exception->getPrevious());
                    self::assertSame('request-ä-17', $exception->getRequestId());
                    self::assertSame($message, $exception->getMessage());
                    if ($expectedStatus < 500) {
                        self::assertStringContainsString($opaque, $exception->getMessage());
                    } else {
                        self::assertStringNotContainsString($opaque, $exception->getMessage());
                    }
                    self::assertSame($message, ApiErrorResponse::render($exception)->getData(true)['errors'][0]['detail']);
                    Log::shouldReceive('log')->once()->with($expectedStatus >= 500 && $expectedStatus !== 504 ? 'error' : 'warning', 'Original diagnostic', ['request_id' => 'request-ä-17', 'exception' => $previous]);
                    $exception->report();
                }
            }
            foreach (['not-json', '[]', '{"error":null}', '{"error":42}'] as $body) {
                $exception = new DaemonConnectionException(new RuntimeException, true, new ClientResponse(new PsrResponse(400, [], $body)));
                $fallback = trans('server/errors.connection.failed', ['code' => 400, 'request_id' => '']);
                self::assertSame(trans('server/errors.connection.remote', ['error' => $fallback, 'request_id' => '']), $exception->getMessage());
                self::assertSame('', $exception->getRequestId());
            }
            $exception = new DaemonConnectionException(new RuntimeException('Connection failed'));
            self::assertNull($exception->getRequestId());
            self::assertSame(504, $exception->getStatusCode());
            self::assertSame(trans('server/errors.connection.unreachable'), $exception->getMessage());
            self::assertSame(404, (new DaemonConnectionException(Http::failedRequest(['error' => $opaque], 404)))->getStatusCode());
        }
    }

    public function test_server_resource_binding_still_rejects_cross_server_models_and_tasks(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $server = $this->server();
            $server->id = 7;
            foreach ([Allocation::class, Backup::class, Database::class, Schedule::class, Subuser::class] as $modelClass) {
                $model = (new $modelClass)->forceFill(['id' => 11, 'server_id' => 8]);
                $request = $this->requestWithParameters(['server' => $server, 'resource' => $model]);
                $this->httpError(fn () => (new ResourceBelongsToServer)->handle($request, fn () => self::fail('Foreign resource accepted.')), 404, 'server/errors.binding.resource_missing');
                $model->server_id = 7;
                self::assertSame(204, (new ResourceBelongsToServer)->handle($request, fn () => new Response('', 204))->getStatusCode());
            }
            $schedule = (new Schedule)->forceFill(['id' => 20, 'server_id' => 7]);
            $task = (new Task)->forceFill(['schedule_id' => 21]);
            $request = $this->requestWithParameters(['server' => $server, 'schedule' => $schedule, 'task' => $task]);
            $this->httpError(fn () => (new ResourceBelongsToServer)->handle($request, fn () => self::fail('Foreign task accepted.')), 404, 'server/errors.binding.resource_missing');
            $task->schedule_id = 20;
            self::assertSame(204, (new ResourceBelongsToServer)->handle($request, fn () => new Response('', 204))->getStatusCode());
            $this->httpError(fn () => (new ResourceBelongsToServer)->handle($this->requestWithParameters(['server' => $server, 'task' => $task]), fn () => self::fail('Missing schedule accepted.')), 404, 'server/errors.binding.resource_missing');
        }
    }

    public function test_startup_guards_reject_hidden_missing_and_readonly_variables_before_mutation(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            foreach ([null, new EggVariable(['user_viewable' => false]), new EggVariable(['user_viewable' => true, 'user_editable' => false])] as $variable) {
                $request = new class($variable) extends UpdateStartupVariableRequest
                {
                    public function __construct(private readonly ?EggVariable $testVariable)
                    {
                        parent::__construct();
                    }

                    public function variable(): ?EggVariable
                    {
                        return $this->testVariable;
                    }
                };
                $updates = $this->createMock(UpdatesServerVariable::class);
                $updates->expects(self::never())->method('update');
                $key = $variable?->user_viewable ? 'variable_readonly' : 'variable_missing';
                $this->httpError(fn () => (new StartupController)->update($request, $updates, $this->server()), 400, 'server/errors.'.$key);
            }
        }
    }

    public function test_docker_image_guard_preserves_image_and_never_calls_the_action_when_locked(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $server = $this->server();
            $server->image = 'admin/private:unchanged';
            $server->setRelation('egg', new Egg(['docker_images' => ['Java' => 'public/java:21']]));
            $request = SetDockerImageRequest::create('/settings/docker-image', 'PUT', ['docker_image' => 'public/java:21']);
            $updates = $this->createMock(UpdatesServerDockerImage::class);
            $updates->expects(self::never())->method('update');
            $this->httpError(fn () => (new SettingsController)->dockerImage($request, $updates, $server), 400, 'server/errors.image_locked');
            self::assertSame('admin/private:unchanged', $server->image);
        }
    }

    public function test_file_write_checks_existing_file_permission_without_mutating_paths_or_contents(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            foreach ([true, false] as $exists) {
                foreach ([false, true] as $allowed) {
                    $server = $this->server();
                    $path = '/dir/file ä.txt';
                    $content = "  unchanged\n:value ä\0";
                    $request = WriteFileContentRequest::create('/files/write?file='.rawurlencode($path), 'POST', [], [], [], [], $content);
                    $user = $this->createMock(User::class);
                    $user->expects(self::once())->method('can')->with($exists ? 'file.update' : 'file.create', $server)->willReturn($allowed);
                    $request->setUserResolver(fn () => $user);
                    $lister = $this->createMock(ListsDirectories::class);
                    $lister->expects(self::once())->method('list')->with($server, '/dir')->willReturn($exists ? [['name' => 'file ä.txt']] : []);
                    $writer = $this->createMock(WritesFileContents::class);
                    if ($allowed) {
                        $writer->expects(self::once())->method('write')->with($server, $path, $content);
                        self::assertSame(204, (new FileController)->write($request, $writer, $lister, $server)->getStatusCode());
                    } else {
                        $writer->expects(self::never())->method('write');
                        try {
                            (new FileController)->write($request, $writer, $lister, $server);
                            self::fail('Unauthorized file written.');
                        } catch (AuthorizationException $exception) {
                            self::assertSame(trans('security.unauthorized_action'), $exception->getMessage());
                            self::assertSame(403, ApiErrorResponse::render($exception)->getStatusCode());
                        }
                    }
                    self::assertSame($content, $request->getContent());
                }
            }
        }
    }

    public function test_websocket_denials_do_not_issue_credentials(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            foreach ([false, true] as $hasWebsocketPermission) {
                $server = $this->server(null, false, $hasWebsocketPermission);
                $user = $this->createStub(User::class);
                $user->method('cannot')->willReturn(! $hasWebsocketPermission);
                $user->method('permissionsOn')->willReturn(['websocket.connect']);
                $request = new ClientApiRequest;
                $request->setUserResolver(fn () => $user);
                $this->httpError(fn () => (new WebsocketController)($request, new NodeJwt, $server), 403, 'server/errors.'.($hasWebsocketPermission ? 'transfer_logs_denied' : 'websocket_denied'));
            }
        }
    }

    public function test_suspension_transfer_guard_and_noop_keep_status_without_wings_calls(): void
    {
        Http::fake();
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            foreach ([false, true] as $suspended) {
                $server = $this->server($suspended ? Server::STATUS_SUSPENDED : null, false, true);
                $action = $suspended ? 'unsuspend' : 'suspend';
                $this->httpError(fn () => (new ToggleServerSuspension)->toggle($server, $action), 409, 'server/errors.suspension_transfer');
                self::assertSame($suspended, $server->isSuspended());
                (new ToggleServerSuspension)->toggle($server, $suspended ? 'suspend' : 'unsuspend');
                self::assertSame($suspended, $server->isSuspended());
            }
        }
        Http::assertNothingSent();
    }

    public function test_build_allocation_errors_roll_back_assignments_and_never_sync_wings(): void
    {
        self::assertSame('germandactyl_test', DB::connection()->getDatabaseName());
        Http::fake();
        DB::beginTransaction();
        try {
            foreach (['de', 'en'] as $language) {
                $this->app->setLocale($language);
                $server = Server::factory()->withRelationships()->create();
                $originalId = $server->allocation_id;
                $unassigned = Allocation::factory()->create(['node_id' => $server->node_id, 'notes' => 'UNCHANGED']);
                $this->httpError(fn () => (new UpdateServerBuild)->update($server, ['allocation_id' => $unassigned->id]), 400, 'server/errors.allocation_unassigned');
                $this->httpError(fn () => (new UpdateServerBuild)->update($server, ['remove_allocations' => [$originalId]]), 400, 'server/errors.allocation_no_fallback');
                self::assertSame($originalId, $server->fresh()->allocation_id);
                self::assertSame($server->id, $server->allocation->fresh()->server_id);
                self::assertNull($unassigned->fresh()->server_id);
                self::assertSame('UNCHANGED', $unassigned->fresh()->notes);
            }
            Http::assertNothingSent();
        } finally {
            DB::rollBack();
        }
    }

    public function test_offline_commands_keep_502_and_other_wings_errors_keep_their_type(): void
    {
        self::assertSame('germandactyl_test', DB::connection()->getDatabaseName());
        DB::beginTransaction();
        try {
            $server = Server::factory()->withRelationships()->create();
            Http::fake(['*' => Http::sequence()->push(['error' => 'remote-unchanged'], 502)->push(['error' => 'remote-unchanged'], 404)->push(['error' => 'remote-unchanged'], 502)->push(['error' => 'remote-unchanged'], 404)]);
            foreach (['de', 'en'] as $language) {
                $this->app->setLocale($language);
                foreach ([502, 404] as $status) {
                    try {
                        (new SendServerCommand)->send($server, 'say Grüße :token');
                        self::fail('Failed command was accepted.');
                    } catch (HttpExceptionInterface $exception) {
                        self::assertSame($status, $exception->getStatusCode());
                        if ($status === 502) {
                            self::assertSame(trans('server/errors.command_offline'), $exception->getMessage());
                            self::assertInstanceOf(DaemonConnectionException::class, $exception->getPrevious());
                        } else {
                            self::assertInstanceOf(DaemonConnectionException::class, $exception);
                            self::assertStringContainsString('remote-unchanged', $exception->getMessage());
                        }
                    }
                    Http::assertSent(fn ($request) => $request['commands'] === ['say Grüße :token']);
                }
            }
        } finally {
            DB::rollBack();
        }
    }

    private function server(?string $status = null, bool $maintenance = false, bool $transfer = false): Server
    {
        return (new Server)->forceFill(['status' => $status])->setRelation('node', new Node(['maintenance_mode' => $maintenance]))
            ->setRelation('transfer', $transfer ? new ServerTransfer : null);
    }

    private function requestWithParameters(array $parameters): Request
    {
        $request = Request::create('/probe');
        $route = new Route('GET', '/probe', fn () => null);
        $route->bind($request);
        foreach ($parameters as $name => $value) {
            $route->setParameter($name, $value);
        }
        $request->setRouteResolver(fn () => $route);

        return $request;
    }

    private function httpError(Closure $callback, int $status, string $key): void
    {
        try {
            $callback();
            self::fail('Expected rejection did not occur: '.$key);
        } catch (HttpExceptionInterface $exception) {
            self::assertSame($status, $exception->getStatusCode());
            self::assertSame(trans($key), $exception->getMessage());
            self::assertSame($status, ApiErrorResponse::render($exception)->getStatusCode());
        }
    }

    private function internalError(Closure $callback, string $class, string $key, array $replace = []): void
    {
        try {
            $callback();
            self::fail('Expected internal guard: '.$key);
        } catch (Throwable $exception) {
            self::assertInstanceOf($class, $exception);
            self::assertSame(trans($key, $replace), $exception->getMessage());
        }
    }
}
