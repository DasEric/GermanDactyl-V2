<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\TransientToken;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use Pterodactyl\Actions\Allocations\AssignAllocation;
use Pterodactyl\Actions\Allocations\AssignAvailableAllocation;
use Pterodactyl\Actions\Allocations\CreateAllocations;
use Pterodactyl\Actions\Allocations\UnassignAllocation;
use Pterodactyl\Actions\Backups\CompleteBackup;
use Pterodactyl\Actions\Backups\DeleteBackup;
use Pterodactyl\Actions\Backups\GenerateBackupDownloadLink;
use Pterodactyl\Actions\Backups\InitiateBackup;
use Pterodactyl\Actions\Backups\PresignBackupUpload;
use Pterodactyl\Actions\Backups\RestoreBackup;
use Pterodactyl\Actions\Backups\RestoreBackupStatus;
use Pterodactyl\Actions\Databases\CreateDatabase;
use Pterodactyl\Actions\Databases\DeployServerDatabase;
use Pterodactyl\Actions\Schedules\CreateSchedule;
use Pterodactyl\Actions\Schedules\CreateScheduleTask;
use Pterodactyl\Actions\Schedules\ProcessSchedule;
use Pterodactyl\Actions\Schedules\UpdateSchedule;
use Pterodactyl\Actions\Schedules\UpdateScheduleTask;
use Pterodactyl\Contracts\Allocations\AssignsAvailableAllocations;
use Pterodactyl\Contracts\Backups\DeletesBackups;
use Pterodactyl\Contracts\Backups\GeneratesBackupDownloadLinks;
use Pterodactyl\Contracts\Backups\InitiatesBackups;
use Pterodactyl\Contracts\Databases\CreatesDatabases;
use Pterodactyl\Exceptions\ApiErrorResponse;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Exceptions\Http\HttpForbiddenException;
use Pterodactyl\Exceptions\Repository\DuplicateDatabaseNameException;
use Pterodactyl\Exceptions\Service\Allocation\AutoAllocationNotEnabledException;
use Pterodactyl\Exceptions\Service\Allocation\NoAutoAllocationSpaceAvailableException;
use Pterodactyl\Exceptions\Service\Backup\BackupLockedException;
use Pterodactyl\Exceptions\Service\Backup\TooManyBackupsException;
use Pterodactyl\Exceptions\Service\Database\DatabaseClientFeatureNotEnabledException;
use Pterodactyl\Exceptions\Service\Database\NoSuitableDatabaseHostException;
use Pterodactyl\Exceptions\Service\Database\TooManyDatabasesException;
use Pterodactyl\Exceptions\Service\ServiceLimitExceededException;
use Pterodactyl\Extensions\Backups\BackupManager;
use Pterodactyl\Http\Requests\Api\Client\Servers\Schedules\ViewScheduleRequest;
use Pterodactyl\Jobs\Schedule\RunTaskJob;
use Pterodactyl\Models\Backup;
use Pterodactyl\Models\Database;
use Pterodactyl\Models\DatabaseHost;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Schedule;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Task;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Nodes\NodeJwt;
use Pterodactyl\Tests\Support\Fakes\FakeBackupManager;
use Pterodactyl\Tests\Support\Fakes\FakeDaemonBackup;
use Pterodactyl\Tests\Support\Fakes\FakeDatabaseHostGateway;
use Pterodactyl\Tests\Support\Fakes\FakeDynamicDatabaseConnection;
use Pterodactyl\Tests\Support\Fakes\FakeS3Filesystem;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

final class OperationTranslationTest extends PanelTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('germandactyl_test', DB::connection()->getDatabaseName());
        DB::beginTransaction();
        Http::preventStrayRequests();
        Bus::fake();
        config(['backups.default' => 'wings', 'backups.throttles.period' => 0, 'app.debug' => false]);
    }

    protected function tearDown(): void
    {
        try {
            DB::rollBack();
            $this->travelBack();
        } finally {
            parent::tearDown();
        }
    }

    public function test_named_exceptions_keep_types_limits_and_statuses(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            foreach ([
                [new BackupLockedException, 'backup.locked', [], 400],
                [new TooManyBackupsException(7), 'backup.limit', ['limit' => 7], 400],
                [new AutoAllocationNotEnabledException, 'allocation.disabled', [], 400],
                [new NoAutoAllocationSpaceAvailableException, 'allocation.exhausted', [], 400],
                [new DatabaseClientFeatureNotEnabledException, 'database.disabled', [], 500],
                [new NoSuitableDatabaseHostException, 'database.host_missing', [], 400],
                [new TooManyDatabasesException, 'database.too_many', [], 400],
            ] as [$exception, $key, $replace, $status]) {
                self::assertSame(trans('server/operations.'.$key, $replace), $exception->getMessage());
                self::assertSame($status, ApiErrorResponse::render($exception)->getStatusCode());
            }
        }
    }

    public function test_invalid_cron_create_and_update_leave_saved_schedules_unchanged(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $server = Server::factory()->withRelationships()->create();
            $input = ['name' => 'My schedule :name', 'minute' => 'invalid', 'hour' => '*', 'day_of_month' => '*', 'month' => '*', 'day_of_week' => '*'];
            $this->error(fn () => (new CreateSchedule)->create($server, $input), DisplayException::class, 'schedule.cron_invalid');
            self::assertSame(0, $server->schedules()->count());
            $input['minute'] = '*/5';
            $schedule = (new CreateSchedule)->create($server, $input);
            self::assertSame('My schedule :name', $schedule->name);
            self::assertSame('*/5', $schedule->cron_minute);
            $original = $schedule->getRawOriginal();
            $input['minute'] = '61';
            $this->error(fn () => (new UpdateSchedule)->update($schedule, $input), DisplayException::class, 'schedule.cron_invalid');
            self::assertSame($original, $schedule->fresh()->getRawOriginal());
        }
        Http::assertNothingSent();
        Bus::assertNothingDispatched();
    }

    public function test_backup_task_zero_limit_rejects_create_and_update_without_changing_existing_task(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $server = Server::factory()->withRelationships()->create(['backup_limit' => 0]);
            $schedule = Schedule::factory()->create(['server_id' => $server->id]);
            $task = Task::factory()->create(['schedule_id' => $schedule->id, 'sequence_id' => 1, 'payload' => 'say ORIGINAL']);
            $input = ['action' => 'backup', 'payload' => null, 'time_offset' => 0];
            $this->error(fn () => (new CreateScheduleTask)->create($schedule, $input), HttpForbiddenException::class, 'schedule.backups_disabled');
            $this->error(fn () => (new UpdateScheduleTask)->update($schedule, $task, $input), HttpForbiddenException::class, 'schedule.backups_disabled');
            self::assertSame(1, $schedule->tasks()->count());
            self::assertSame('command', $task->fresh()->action);
            self::assertSame('say ORIGINAL', $task->fresh()->payload);
        }
        Http::assertNothingSent();
    }

    public function test_task_limit_keeps_sequence_and_successful_payloads_are_not_translated(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            config(['pterodactyl.client_features.schedules.per_schedule_task_limit' => 2]);
            $schedule = Schedule::factory()->create();
            $first = Task::factory()->create(['schedule_id' => $schedule->id, 'sequence_id' => 1]);
            $second = Task::factory()->create(['schedule_id' => $schedule->id, 'sequence_id' => 2]);
            $input = ['action' => 'command', 'payload' => 'say Grüße :limit', 'time_offset' => 42, 'sequence_id' => 1, 'continue_on_failure' => true];
            $this->error(fn () => (new CreateScheduleTask)->create($schedule, $input), ServiceLimitExceededException::class, 'schedule.task_limit', ['limit' => 2]);
            self::assertSame(1, $first->fresh()->sequence_id);
            self::assertSame(2, $second->fresh()->sequence_id);
            config(['pterodactyl.client_features.schedules.per_schedule_task_limit' => 3]);
            $added = (new CreateScheduleTask)->create($schedule, $input);
            self::assertSame('say Grüße :limit', $added->payload);
            self::assertSame(42, $added->time_offset);
            self::assertTrue($added->continue_on_failure);
            self::assertSame(1, $added->sequence_id);
            self::assertSame(2, $first->fresh()->sequence_id);
            self::assertSame(3, $second->fresh()->sequence_id);
        }
    }

    public function test_processing_and_empty_schedule_guards_publish_no_jobs(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $schedule = Schedule::factory()->create(['is_processing' => false]);
            $this->error(fn () => (new ProcessSchedule)->process($schedule, true), DisplayException::class, 'schedule.empty');
            self::assertFalse($schedule->fresh()->is_processing);
            $task = Task::factory()->create(['schedule_id' => $schedule->id, 'is_queued' => false]);
            $schedule->update(['is_processing' => true]);
            $this->error(fn () => (new ProcessSchedule)->process($schedule), DisplayException::class, 'schedule.processing');
            self::assertTrue($schedule->fresh()->is_processing);
            self::assertFalse($task->fresh()->is_queued);
        }
        Bus::assertNothingDispatched();
        Http::assertNothingSent();
    }

    public function test_invalid_job_action_preserves_original_action_and_queued_state(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $task = new Task(['action' => 'external:action', 'is_queued' => true]);
            $task->setRelation('schedule', new Schedule(['is_active' => true]));
            $task->setRelation('server', new Server(['status' => null]));
            $backups = $this->createMock(InitiatesBackups::class);
            $backups->expects(self::never())->method('initiate');
            $this->error(fn () => (new RunTaskJob($task))->handle($backups), InvalidArgumentException::class, 'schedule.action_invalid', ['action' => 'external:action']);
            self::assertTrue($task->is_queued);
            self::assertSame('external:action', $task->action);
        }
        Http::assertNothingSent();
        Bus::assertNothingDispatched();
    }

    public function test_allocation_limits_primary_protection_feature_switch_and_exhaustion(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $server = Server::factory()->withRelationships()->create(['allocation_limit' => 1]);
            $allocator = $this->createMock(AssignsAvailableAllocations::class);
            $allocator->expects(self::never())->method('assignAvailable');
            $this->error(fn () => (new AssignAllocation($allocator))->assign($server), DisplayException::class, 'allocation.limit');
            $this->error(fn () => (new UnassignAllocation)->unassign($server, $server->allocation), DisplayException::class, 'allocation.primary_delete');
            $server->allocation_limit = 0;
            $this->error(fn () => (new UnassignAllocation)->unassign($server, $server->allocation), DisplayException::class, 'allocation.limit_missing');
            config(['pterodactyl.client_features.allocations.enabled' => false]);
            $available = new AssignAvailableAllocation(new CreateAllocations);
            $this->error(fn () => $available->assignAvailable($server), AutoAllocationNotEnabledException::class, 'allocation.disabled');
            config(['pterodactyl.client_features.allocations.enabled' => true, 'pterodactyl.client_features.allocations.range_start' => $server->allocation->port, 'pterodactyl.client_features.allocations.range_end' => $server->allocation->port]);
            $this->error(fn () => $available->assignAvailable($server), NoAutoAllocationSpaceAvailableException::class, 'allocation.exhausted');
            self::assertSame($server->id, $server->allocation->fresh()->server_id);
            self::assertSame(1, $server->allocations()->count());
        }
    }

    public function test_invalid_allocation_ip_keeps_original_cause_and_creates_no_rows(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $node = Node::factory()->withLocation()->create();
            try {
                (new CreateAllocations)->create($node, ['allocation_ip' => '999.999.999.999', 'allocation_ports' => [25565]]);
                self::fail('Invalid address accepted.');
            } catch (DisplayException $exception) {
                self::assertNotNull($exception->getPrevious());
                self::assertSame(trans('server/operations.allocation.ip_invalid', ['ip' => '999.999.999.999', 'error' => $exception->getPrevious()->getMessage()]), $exception->getMessage());
                self::assertSame(400, $exception->getStatusCode());
            }
            self::assertSame(0, $node->allocations()->count());
        }
    }

    public function test_database_guards_preserve_rows_and_never_provision_remote_databases(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $server = Server::factory()->withRelationships()->create(['database_limit' => 0]);
            $dynamic = new FakeDynamicDatabaseConnection;
            $gateway = new FakeDatabaseHostGateway;
            $action = new CreateDatabase($dynamic, $gateway);
            config(['pterodactyl.client_features.databases.enabled' => false]);
            $this->error(fn () => $action->create($server, []), DatabaseClientFeatureNotEnabledException::class, 'database.disabled');
            config(['pterodactyl.client_features.databases.enabled' => true]);
            $this->error(fn () => $action->create($server, []), TooManyDatabasesException::class, 'database.too_many');
            $creator = $this->createMock(CreatesDatabases::class);
            $creator->expects(self::never())->method('create');
            $deploy = new DeployServerDatabase($creator);
            $this->error(fn () => $deploy->deploy($server, ['database' => 'example', 'remote' => '%']), DisplayException::class, 'database.limit');
            $server->database_limit = 5;
            config(['pterodactyl.client_features.databases.allow_random' => false]);
            $this->error(fn () => $deploy->deploy($server, ['database' => 'example', 'remote' => '%']), NoSuitableDatabaseHostException::class, 'database.host_missing');
            $host = DatabaseHost::factory()->create(['node_id' => $server->node_id]);
            $name = 's'.$server->id.'_existing';
            $existing = Database::factory()->create(['server_id' => $server->id, 'database_host_id' => $host->id, 'database' => $name]);
            $this->error(fn () => $action->create($server, ['database_host_id' => $host->id, 'database' => $name, 'remote' => '%']), DuplicateDatabaseNameException::class, 'database.duplicate');
            self::assertSame(1, $server->databases()->count());
            self::assertSame($name, $existing->fresh()->database);
            self::assertSame([], $gateway->calls);
        }
    }

    public function test_backup_throttle_keeps_numeric_retry_after_and_includes_deleted_backups(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-16 10:00:00', 'UTC'));
        config(['backups.throttles.limit' => 2, 'backups.throttles.period' => 60]);
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $server = Server::factory()->withRelationships()->create(['backup_limit' => 5]);
            Backup::factory()->create(['server_id' => $server->id, 'created_at' => CarbonImmutable::now()->subSeconds(30)]);
            $latest = Backup::factory()->create(['server_id' => $server->id, 'created_at' => CarbonImmutable::now()->subSeconds(10)]);
            $latest->delete();
            $deletes = $this->createMock(DeletesBackups::class);
            $deletes->expects(self::never())->method('delete');
            $exception = $this->error(fn () => (new InitiateBackup($deletes, new BackupManager($this->app)))->initiate($server), TooManyRequestsHttpException::class, 'backup.throttled', ['limit' => 2, 'period' => 60]);
            self::assertSame(429, $exception->getStatusCode());
            self::assertSame('50', ApiErrorResponse::render($exception)->headers->get('Retry-After'));
            self::assertSame(2, $server->backups()->withTrashed()->count());
        }
        Http::assertNothingSent();
    }

    public function test_generated_backup_name_is_localized_but_custom_names_and_ignored_paths_are_preserved(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-16 10:00:00', 'UTC'));
        $fake = new FakeDaemonBackup;
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $server = Server::factory()->withRelationships()->create(['backup_limit' => 5]);
            $deletes = $this->createMock(DeletesBackups::class);
            $deletes->expects(self::never())->method('delete');
            $action = new InitiateBackup($deletes, new BackupManager($this->app));
            $action->setIgnoredFiles(['0', 'logs/ä :date', ''])->setIsLocked(true);
            $backup = $action->initiate($server);
            self::assertSame($language === 'de' ? 'Backup vom 2026-11-16 10:00:00' : 'Backup at 2026-11-16 10:00:00', $backup->name);
            self::assertSame(['0', 'logs/ä :date'], $backup->ignored_files);
            self::assertTrue($backup->is_locked);
            $fake->assertBackedUp($backup->uuid);
            $custom = $action->initiate($server, 'My backup :date');
            self::assertSame('My backup :date', $custom->name);
            $fake->assertBackedUp($custom->uuid);
        }
    }

    public function test_backup_restore_delete_and_download_guards_do_not_modify_data(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $server = Server::factory()->withRelationships()->create();
            $backup = Backup::factory()->create(['server_id' => $server->id, 'is_locked' => true]);
            $manager = new BackupManager($this->app);
            $links = $this->createMock(GeneratesBackupDownloadLinks::class);
            $links->expects(self::never())->method('generate');
            $restore = new RestoreBackup($links);
            $server->status = Server::STATUS_SUSPENDED;
            $this->error(fn () => $restore->restore($server, $backup, $this->user($language), true), BadRequestHttpException::class, 'backup.server_state');
            $server->status = null;
            $incomplete = new Backup(['is_successful' => true, 'completed_at' => null]);
            $this->error(fn () => $restore->restore($server, $incomplete, $this->user($language), false), BadRequestHttpException::class, 'backup.incomplete');
            $this->error(fn () => (new DeleteBackup($manager))->delete($backup), BackupLockedException::class, 'backup.locked');
            self::assertFalse($backup->fresh()->trashed());
            $otherNode = Node::factory()->withLocation()->create();
            $server->update(['status' => Server::STATUS_RESTORING_BACKUP]);
            $this->error(fn () => (new RestoreBackupStatus)->restoreStatus($backup->uuid, $otherNode, true), HttpForbiddenException::class, 'backup.node_denied');
            self::assertSame(Server::STATUS_RESTORING_BACKUP, $server->fresh()->status);
            $unknown = new Backup(['disk' => 'external-disk']);
            $this->error(fn () => (new GenerateBackupDownloadLink($manager, new NodeJwt))->generate($unknown, $this->user($language)), BadRequestHttpException::class, 'backup.disk_unknown');
        }
        Http::assertNothingSent();
    }

    public function test_adapter_configuration_and_upload_guards_keep_technical_names(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $manager = new BackupManager($this->app);
            config(['backups.disks.unconfigured' => [], 'backups.disks.unsupported' => ['adapter' => 'external-driver'], 'backups.disks.empty-s3' => ['adapter' => 's3']]);
            $this->error(fn () => $manager->adapter('unconfigured'), InvalidArgumentException::class, 'backup.adapter_missing', ['name' => 'unconfigured']);
            $this->error(fn () => $manager->adapter('unsupported'), InvalidArgumentException::class, 'backup.adapter_unsupported', ['adapter' => 'external-driver']);
            $this->error(fn () => $manager->adapter('empty-s3'), InvalidArgumentException::class, 'backup.bucket_missing');
            $this->error(fn () => (new PresignBackupUpload($manager))->presign(new Backup, 1024), BadRequestHttpException::class, 'backup.s3_required');
            $wrong = $this->createStub(BackupManager::class);
            $wrong->method('adapter')->willReturn(new InMemoryFilesystemAdapter);
            $backup = new Backup(['disk' => Backup::ADAPTER_AWS_S3]);
            $this->error(fn () => (new GenerateBackupDownloadLink($wrong, new NodeJwt))->generate($backup, $this->user($language)), LogicException::class, 'backup.s3_misconfigured');
            $this->error(fn () => (new DeleteBackup($wrong))->delete($backup), LogicException::class, 'backup.s3_misconfigured');
        }
        Http::assertNothingSent();
    }

    public function test_missing_multipart_upload_rolls_back_completion_flags(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $backup = Backup::factory()->create(['disk' => Backup::ADAPTER_AWS_S3, 'upload_id' => null, 'is_successful' => false, 'completed_at' => null, 'bytes' => 0]);
            $manager = new FakeBackupManager(new FakeS3Filesystem);
            $this->error(fn () => (new CompleteBackup($manager))->complete($backup, ['successful' => true, 'checksum' => 'original', 'checksum_type' => 'sha256', 'size' => 100]), DisplayException::class, 'backup.upload_missing');
            self::assertFalse($backup->fresh()->is_successful);
            self::assertNull($backup->fresh()->completed_at);
            self::assertSame(0, $backup->fresh()->bytes);
        }
    }

    public function test_schedule_resource_guard_and_real_backup_endpoint_use_user_language(): void
    {
        config(['app.locale' => 'en', 'pterodactyl.auth.2fa_required' => 0]);
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $server = Server::factory()->withRelationships()->create(['backup_limit' => 0]);
            $owner = User::findOrFail($server->owner_id);
            $owner->language = $language;
            $this->actingAs($owner->withAccessToken(new TransientToken), 'sanctum');
            $this->postJson('/api/client/servers/'.$server->uuid.'/backups', ['name' => 'UNCHANGED'])
                ->assertStatus(400)->assertJsonPath('errors.0.detail', trans('server/operations.backup.limit', ['limit' => 0], $language));
            self::assertSame(0, $server->backups()->count());
            $request = ViewScheduleRequest::create('/probe');
            $route = new Route('GET', '/probe', fn () => null);
            $route->bind($request);
            $route->setParameter('server', $server);
            $schedule = new Schedule(['server_id' => $server->id + 1]);
            $route->setParameter('schedule', $schedule);
            $request->setRouteResolver(fn () => $route);
            $request->setUserResolver(fn () => $owner);
            $this->error(fn () => $request->authorize(), NotFoundHttpException::class, 'schedule.resource_missing');
            $schedule->server_id = $server->id;
            self::assertTrue($request->authorize());
        }
        Http::assertNothingSent();
    }

    private function error(Closure $callback, string $class, string $key, array $replace = []): Throwable
    {
        try {
            $callback();
            self::fail('Expected operation rejection: '.$key);
        } catch (Throwable $exception) {
            self::assertInstanceOf($class, $exception);
            self::assertSame(trans('server/operations.'.$key, $replace), $exception->getMessage());

            return $exception;
        }
    }
}
