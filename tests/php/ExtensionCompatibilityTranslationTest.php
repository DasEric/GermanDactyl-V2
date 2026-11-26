<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\TransientToken;
use Pterodactyl\Actions\Extensions\SetExtensionEnabled;
use Pterodactyl\Exceptions\Extensions\InvalidExtensionException;
use Pterodactyl\Models\Extension;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionCompatibility;
use Pterodactyl\Services\Extensions\ExtensionComposerInspector;
use Pterodactyl\Services\Extensions\ExtensionDirectories;
use Pterodactyl\Services\Extensions\ExtensionLock;
use Pterodactyl\Services\Extensions\ExtensionManifest;
use Pterodactyl\Services\Extensions\ExtensionRepository;

final class ExtensionCompatibilityTranslationTest extends PanelTestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/gdv2-compatibility-'.bin2hex(random_bytes(8));
        File::ensureDirectoryExists($this->directory);
        config(['extensions.panel_version' => '2.0.0', 'extensions.sdk_version' => '2.0.0-beta.1', 'extensions.directory' => $this->directory.'/extensions', 'extensions.assets_directory' => $this->directory.'/assets']);
    }

    protected function tearDown(): void
    {
        try {
            File::deleteDirectory($this->directory);
        } finally {
            parent::tearDown();
        }
    }

    public function test_dependencies_runtime_versions_cycles_and_order_are_unchanged(): void
    {
        $service = new ExtensionCompatibility;
        $enabled = collect([
            'child' => $this->manifest('child', ['requires' => ['extensions' => ['base' => '^1.0']]]),
            'base' => $this->manifest('base'),
            'future' => $this->manifest('future', ['requires' => ['panel' => '^3.0']]),
            'dependent' => $this->manifest('dependent', ['requires' => ['extensions' => ['future' => '*']]]),
            'missing' => $this->manifest('missing', ['requires' => ['extensions' => ['absent' => '*']]]),
            'cycle-a' => $this->manifest('cycle-a', ['requires' => ['extensions' => ['cycle-b' => '*']]]),
            'cycle-b' => $this->manifest('cycle-b', ['requires' => ['extensions' => ['cycle-a' => '*']]]),
        ]);
        foreach (['de', 'en', 'de'] as $language) {
            $this->app->setLocale($language);
            $de = $language === 'de';
            $result = $service->resolve($enabled);
            self::assertSame(['base', 'child'], $result['manifests']->keys()->all());
            self::assertSame(['future', 'missing', 'dependent', 'cycle-a', 'cycle-b'], array_keys($result['errors']));
            self::assertSame($de ? 'Erweiterung "dependent" benötigt die nicht verfügbare Erweiterung "future".' : 'Extension "dependent" requires unavailable extension "future".', $result['errors']['dependent']);
            self::assertSame($de ? 'Erweiterung "missing" benötigt die aktivierte Erweiterung "absent" *.' : 'Extension "missing" requires enabled extension "absent" *.', $result['errors']['missing']);
            self::assertSame($de ? 'Erweiterung "cycle-a" hat eine zyklische Erweiterungsabhängigkeit.' : 'Extension "cycle-a" has a circular extension dependency.', $result['errors']['cycle-a']);
            self::assertSame($de ? 'Deaktiviere die abhängige Erweiterung "child" vor "base".' : 'Disable dependent extension "child" before "base".', $this->failure(fn () => $service->assertCanDisable('base', $enabled)));
            $service->assertCanDisable('child', $enabled);
            $service->assertCompatible($this->manifest('independent'), $enabled);
            self::assertSame($de ? 'Erweiterung "child" benötigt die aktivierte Erweiterung "base" ^1.0.' : 'Extension "child" requires enabled extension "base" ^1.0.', $this->failure(fn () => $service->assertCompatible($this->manifest('base', ['version' => '2.0.0']), $enabled)));
            foreach (['panel' => '2.0.0', 'sdk' => '2.0.0-beta.1', 'php' => PHP_VERSION] as $runtime => $version) {
                $message = $this->failure(fn () => $service->assertRuntimeCompatible($this->manifest('future', ['requires' => [$runtime => '>=99.0']])));
                self::assertSame($de ? "Erweiterung \"future\" benötigt {$runtime} >=99.0; installiert ist Version {$version}." : "Extension \"future\" requires {$runtime} >=99.0; installed version is {$version}.", $message);
            }
            self::assertSame('1.0.0', $enabled['base']->version);
            self::assertSame('child', $enabled->keys()->first());
        }
    }

    public function test_namespace_path_style_and_theme_conflicts_keep_literal_identifiers(): void
    {
        $service = new ExtensionCompatibility;
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $de = $language === 'de';
            foreach ([
                [['routes' => ['root' => ['go']]], [], $de ? 'Erweiterung "first" kann den Stammpfad "/go" nicht beanspruchen: Die aktivierte Erweiterung "second" deklariert ihn ebenfalls.' : 'Extension "first" cannot claim root path "/go": enabled extension "second" also declares it.'],
                [['ui' => ['prefix' => 'shared']], [], $de ? 'Erweiterung "first" kann das Tailwind-Präfix "shared" nicht verwenden: Die aktivierte Erweiterung "second" deklariert es ebenfalls.' : 'Extension "first" cannot use Tailwind prefix "shared": enabled extension "second" also declares it.'],
                [[], ['Acme\\Billing\\' => 'src'], $de ? 'Erweiterung "first" kann "Acme\\Billing\\" nicht automatisch laden: Die aktivierte Erweiterung "second" lädt "Acme\\Billing\\" automatisch.' : 'Extension "first" cannot autoload "Acme\\Billing\\": enabled extension "second" autoloads "Acme\\Billing\\".'],
            ] as [$data, $autoload, $message]) {
                $first = $this->manifest('first', $data, $autoload);
                $second = $this->manifest('second', $data, $autoload);
                self::assertSame($message, $this->failure(fn () => $service->assertCompatible($first, collect(['second' => $second]))));
                $service->assertCompatible($first, collect(['first' => $first]));
                $service->assertCompatible($first, collect());
            }
            $theme = $this->manifest('child', ['type' => 'theme', 'theme' => ['extends' => 'base']]);
            self::assertSame($de ? 'Theme "child" erweitert "base", das kein aktiviertes Theme ist.' : 'Theme "child" extends "base", which is not an enabled theme.', $this->failure(fn () => $service->assertCompatible($theme, collect(['base' => $this->manifest('base')]))));
            $parent = $this->manifest('base', ['type' => 'theme', 'theme' => ['extends' => 'classic']]);
            self::assertSame(['base', 'child'], $service->resolve(collect(['child' => $theme, 'base' => $parent]))['manifests']->keys()->all());
        }
    }

    public function test_migration_and_autoloader_collisions_preserve_recovery_instructions(): void
    {
        $service = new ExtensionCompatibility;
        $core = basename(glob(database_path('migrations').'/*_*.php')[0], '.php');
        $suffix = ExtensionComposerInspector::autoloaderSuffix(base_path());
        self::assertNotNull($suffix);
        $first = $this->manifest('first');
        $second = $this->manifest('second');
        foreach ([$first, $second] as $manifest) {
            File::ensureDirectoryExists($manifest->path('database', 'migrations'));
            File::ensureDirectoryExists($manifest->path('vendor'));
            File::put($manifest->path('database', 'migrations', '2026_01_01_000000_shared.php'), '<?php');
            File::put($manifest->path('vendor', 'autoload.php'), '<?php return ComposerAutoloaderInitShared::getLoader();');
        }
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $de = $language === 'de';
            $message = $this->failure(fn () => $service->assertMigrationsAreUnique($first, collect(['second' => $second])));
            self::assertSame($de ? 'Erweiterung "first" kann die Migration "2026_01_01_000000_shared" nicht ausführen: Erweiterung "second" hat eine gleichnamige Migration, die Laravel als bereits ausgeführt behandeln würde. Benenne die Migrationsdatei um.' : 'Extension "first" cannot run migration "2026_01_01_000000_shared": extension "second" has a migration with the same name, which Laravel would treat as already run. Rename the migration file.', $message);
            $service->assertMigrationsAreUnique($first, collect(['first' => $first]));
            File::put($first->path('database', 'migrations', $core.'.php'), '<?php');
            self::assertStringContainsString($de ? 'das Panel hat eine gleichnamige Migration' : 'the panel has a migration with the same name', $this->failure(fn () => $service->assertMigrationsAreUnique($first, collect())));
            File::delete($first->path('database', 'migrations', $core.'.php'));
            $message = $this->failure(fn () => $service->assertCompatible($first, collect(['second' => $second])));
            self::assertSame($de ? 'Erweiterung "first" kann ihre vendor/autoload.php nicht laden: die aktivierte Erweiterung "second" verwendet denselben Composer-Autoloader (ComposerAutoloaderInitShared). Lege "config.autoloader-suffix" in ihrer composer.json fest und führe composer dump-autoload aus.' : 'Extension "first" cannot load its vendor/autoload.php: enabled extension "second" uses the same Composer autoloader (ComposerAutoloaderInitShared). Set "config.autoloader-suffix" in its composer.json and run composer dump-autoload.', $message);
            File::put($first->path('vendor', 'autoload.php'), '<?php return ComposerAutoloaderInit'.$suffix.'::getLoader();');
            self::assertStringContainsString($de ? 'das Panel verwendet denselben Composer-Autoloader' : 'the panel uses the same Composer autoloader', $this->failure(fn () => $service->assertCompatible($first, collect())));
            File::put($first->path('vendor', 'autoload.php'), '<?php return ComposerAutoloaderInitShared::getLoader();');
            $service->assertCompatible($first, collect(['first' => $first]));
        }
    }

    public function test_directory_errors_deduplicate_paths_and_do_not_create_directories(): void
    {
        $service = new ExtensionDirectories;
        $one = $this->directory.'/blocked-one';
        $two = $this->directory.'/blocked-two';
        File::put($one, 'unchanged');
        File::put($two, 'unchanged');
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $user = posix_getpwuid(posix_geteuid())['name'];
            config(['extensions.directory' => $one.'/missing', 'extensions.assets_directory' => $one.'/other']);
            self::assertSame($language === 'de' ? "Das Panel hat keinen Schreibzugriff auf {$one}. Erteile dem Benutzer \"{$user}\" Schreibzugriff darauf und versuche es erneut." : "The panel cannot write to {$one}. Give the {$user} user write access to it, then try again.", $this->failure($service->assertWritable(...)));
            config(['extensions.assets_directory' => $two]);
            self::assertSame($language === 'de' ? "Das Panel hat keinen Schreibzugriff auf {$one}, {$two}. Erteile dem Benutzer \"{$user}\" Schreibzugriff auf diese Pfade und versuche es erneut." : "The panel cannot write to {$one}, {$two}. Give the {$user} user write access to them, then try again.", $this->failure($service->assertWritable(...)));
            config(['extensions.directory' => $this->directory.'/writable/missing', 'extensions.assets_directory' => $this->directory.'/writable/other']);
            $service->assertWritable();
            self::assertDirectoryDoesNotExist($this->directory.'/writable');
            self::assertSame('unchanged', File::get($one));
            self::assertSame('unchanged', File::get($two));
        }
    }

    public function test_locks_remain_exclusive_reentrant_and_release_after_failure(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $first = new ExtensionLock;
            $second = new ExtensionLock;
            self::assertSame(42, $first->run('one', function () use ($first, $second, $language): int {
                self::assertSame(7, $first->run('nested', fn () => 7));
                self::assertSame($language === 'de' ? 'Ein anderer Vorgang aktualisiert gerade Erweiterungen. "two" kann noch nicht aktualisiert werden.' : 'Another operation is updating extensions; cannot update "two" yet.', $this->failure(fn () => $second->run('two', fn () => self::fail('Lock must exclude the second operation.'))));

                return 42;
            }));
            $sentinel = new RuntimeException('unchanged cause');
            try {
                $first->run('one', fn () => throw $sentinel);
                self::fail('Callback failure must propagate.');
            } catch (RuntimeException $error) {
                self::assertSame($sentinel, $error);
            }
            self::assertSame('released', $second->run('two', fn () => 'released'));
        }
    }

    public function test_lock_open_failure_and_missing_package_reject_before_changes(): void
    {
        $repository = $this->createMock(ExtensionRepository::class);
        $repository->expects(self::exactly(2))->method('discovered')->willReturn(collect());
        $repository->expects(self::never())->method('flushDiscovery');
        $this->app->instance(ExtensionRepository::class, $repository);
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            self::assertSame($language === 'de' ? 'Erweiterung "absent" ist nicht installiert.' : 'Extension "absent" is not installed.', $this->failure(fn () => $this->app->make(SetExtensionEnabled::class)->setEnabled('absent', true)));
        }
        $path = config('extensions.directory').'/.locks/packages';
        File::delete($path);
        File::ensureDirectoryExists($path);
        // A directory in place of the lock file deterministically makes fopen fail, even as root.
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            set_error_handler(static fn (int $severity): bool => $severity === E_WARNING);
            try {
                self::assertSame($language === 'de' ? 'Das Erweiterungspaket konnte nicht gesperrt werden.' : 'Unable to lock extension package.', $this->failure(fn () => (new ExtensionLock)->acquire('one')));
            } finally {
                restore_error_handler();
            }
        }
    }

    public function test_migration_failure_retains_command_arguments_and_recovery_message(): void
    {
        $manifest = $this->manifest('migrating');
        $path = $manifest->path('database', 'migrations');
        File::ensureDirectoryExists($path);
        $migrator = $this->createMock(Migrator::class);
        $migrator->expects(self::exactly(3))->method('path')->with($path);
        $this->app->instance(Migrator::class, $migrator);
        Artisan::shouldReceive('call')->times(3)->with('migrate', ['--force' => true, '--path' => $path, '--realpath' => true])->andReturn(1, 1, 0);
        $action = $this->app->make(SetExtensionEnabled::class);
        $method = new ReflectionMethod($action, 'runMigrations');
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            self::assertSame($language === 'de' ? 'Die Migrationen der Erweiterung "migrating" sind fehlgeschlagen. Bereits vorgenommene Datenbankänderungen müssen möglicherweise manuell rückgängig gemacht werden.' : 'Extension "migrating" migrations failed. Completed database changes may require manual recovery.', $this->failure(fn () => $method->invoke($action, $manifest)));
        }
        self::assertNull($method->invoke($action, $manifest));
        self::assertNull($method->invoke($action, $this->manifest('no-migrations')));
    }

    public function test_catalog_keys_placeholders_and_fallback_user_are_complete(): void
    {
        $en = Arr::dot(require resource_path('lang/en/extensions.php'));
        $de = Arr::dot(require resource_path('lang/de/extensions.php'));
        self::assertSame(array_keys($en), array_keys($de));
        foreach ($en as $key => $message) {
            preg_match_all('/:[a-z_]+/', $message, $english);
            preg_match_all('/:[a-z_]+/', $de[$key], $german);
            sort($english[0]);
            sort($german[0]);
            self::assertSame($english[0], $german[0], $key);
            self::assertNotSame($message, $de[$key], $key);
        }
        self::assertSame('Das Panel hat keinen Schreibzugriff auf /literal. Erteile dem Benutzer, unter dem das Panel läuft, Schreibzugriff darauf und versuche es erneut.', trans('extensions.directory_not_writable', ['paths' => '/literal', 'user' => trans('extensions.process_user', [], 'de')], 'de'));
    }

    public function test_admin_api_uses_account_language_and_preserves_failed_activation_state(): void
    {
        self::assertSame('germandactyl_test', DB::connection()->getDatabaseName());
        DB::beginTransaction();
        Notification::fake();
        config(['app.debug' => false, 'extensions.enabled' => true, 'pterodactyl.auth.2fa_required' => 0]);
        $package = config('extensions.directory').'/future';
        File::ensureDirectoryExists($package);
        $json = json_encode(['id' => 'future', 'name' => 'Literal Name', 'version' => '1.0.0', 'requires' => ['panel' => '^3.0']], JSON_THROW_ON_ERROR);
        File::put($package.'/extension.json', $json);
        $this->app->make(ExtensionRepository::class)->flushDiscovery();
        try {
            $before = Extension::query()->orderBy('id')->get()->map(fn (Extension $extension) => $extension->getAttributes())->all();
            foreach (['de', 'en'] as $language) {
                $this->app->setLocale('en');
                $user = User::factory()->create(['root_admin' => true, 'language' => $language]);
                $this->actingAs($user->withAccessToken(new TransientToken), 'sanctum');
                $this->postJson('/api/admin/extensions/future/enable')->assertStatus(422)
                    ->assertJsonPath('errors.0.code', 'InvalidExtensionException')
                    ->assertJsonPath('errors.0.detail', $language === 'de' ? 'Erweiterung "future" benötigt panel ^3.0; installiert ist Version 2.0.0.' : 'Extension "future" requires panel ^3.0; installed version is 2.0.0.')
                    ->assertJsonMissingPath('errors.0.meta');
                $lock = new ExtensionLock;
                $lock->run('held', function () use ($language): void {
                    $this->postJson('/api/admin/extensions/future/enable')->assertStatus(422)
                        ->assertJsonPath('errors.0.detail', $language === 'de' ? 'Ein anderer Vorgang aktualisiert gerade Erweiterungen. "future" kann noch nicht aktualisiert werden.' : 'Another operation is updating extensions; cannot update "future" yet.');
                });
                self::assertSame($before, Extension::query()->orderBy('id')->get()->map(fn (Extension $extension) => $extension->getAttributes())->all());
                self::assertSame($json, File::get($package.'/extension.json'));
                self::assertDirectoryDoesNotExist(config('extensions.assets_directory').'/future');
            }
        } finally {
            DB::rollBack();
        }
    }

    private function manifest(string $id, array $data = [], array $autoload = []): ExtensionManifest
    {
        return ExtensionManifest::fromValidatedData($this->directory.'/'.$id, array_replace(['id' => $id, 'name' => $id, 'version' => '1.0.0'], $data), $autoload, null, 'native', null);
    }

    private function failure(Closure $call): string
    {
        try {
            $call();
        } catch (InvalidExtensionException $error) {
            self::assertSame(0, $error->getCode());
            self::assertNull($error->getPrevious());

            return $error->getMessage();
        }
        self::fail('Expected the extension guard to reject the operation.');
    }
}
