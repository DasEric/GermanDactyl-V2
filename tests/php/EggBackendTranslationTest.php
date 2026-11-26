<?php

declare(strict_types=1);

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Laravel\Sanctum\TransientToken;
use Pterodactyl\Data\EggCatalogEntry;
use Pterodactyl\Data\EggImportData;
use Pterodactyl\Exceptions\Service\InvalidFileUploadException;
use Pterodactyl\Models\ActivityLog;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Eggs\EggCatalogService;
use Pterodactyl\Services\Eggs\EggConfigurationService;
use Pterodactyl\Services\Servers\ServerConfigurationStructureService;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class EggBackendTranslationTest extends PanelTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('germandactyl_test', DB::connection()->getDatabaseName());
        DB::beginTransaction();
        Http::preventStrayRequests();
        Notification::fake();
        config(['app.locale' => 'en', 'pterodactyl.auth.2fa_required' => 0, 'cache.default' => 'array']);
        (new EggCatalogService)->refresh();
    }

    protected function tearDown(): void
    {
        try {
            DB::rollBack();
        } finally {
            parent::tearDown();
        }
    }

    public function test_catalog_parsing_keeps_original_entries_and_diagnostic_causes(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            foreach (['{', 'false', '{"error":"original"}', '[{"invalid":true}]'] as $json) {
                $error = $this->failure(fn () => EggCatalogEntry::listFromJson($json), HttpException::class);
                self::assertSame(502, $error->getStatusCode());
                self::assertSame($language === 'de' ? 'Pterodactyl hat einen ungültigen Egg-Katalog zurückgegeben. Bitte versuche es später erneut.' : 'Pterodactyl returned an invalid egg catalog. Please try again later.', $error->getMessage());
                if ($json === '{') {
                    self::assertInstanceOf(JsonException::class, $error->getPrevious());
                    self::assertSame(JSON_ERROR_SYNTAX, $error->getPrevious()->getCode());
                } else {
                    self::assertNull($error->getPrevious());
                }
            }
            self::assertSame([], EggCatalogEntry::listFromJson('[]'));
            $entry = $this->entry();
            $parsed = EggCatalogEntry::listFromJson(json_encode([false, $entry], JSON_THROW_ON_ERROR));
            self::assertCount(1, $parsed);
            self::assertSame(['id' => $entry['id'], 'name' => $entry['name'], 'description' => $entry['description'], 'category' => $entry['category'], 'source_url' => 'https://eggs.pterodactyl.io/egg/literal%20%3Aid'], $parsed[0]->toArray());
        }
    }

    public function test_download_url_guards_and_encoding_are_language_independent(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            foreach ([
                'http://raw.githubusercontent.com/pterodactyl/egg.json',
                'https://example.test/pterodactyl/egg.json',
                'https://raw.githubusercontent.com/other/egg.json',
                'https://user:password@raw.githubusercontent.com/pterodactyl/egg.json',
                'https://raw.githubusercontent.com:444/pterodactyl/egg.json',
                'https://raw.githubusercontent.com/pterodactyl/egg.json?value=1',
                'https://raw.githubusercontent.com/pterodactyl/egg.json#fragment',
            ] as $url) {
                $error = $this->failure(fn () => (new EggCatalogEntry('id', 'name', '', '', $url))->downloadUrl(), HttpException::class);
                self::assertSame(502, $error->getStatusCode());
                self::assertSame($language === 'de' ? 'Das Katalog-Egg hat keine offizielle Pterodactyl-Download-URL.' : 'The catalog egg does not have an official Pterodactyl download URL.', $error->getMessage());
            }
            $error = $this->failure(fn () => (new EggCatalogEntry('id', 'name', '', '', 'https://raw.githubusercontent.com:abc/pterodactyl/egg.json'))->downloadUrl(), HttpException::class);
            self::assertSame($language === 'de' ? 'Das Katalog-Egg hat eine ungültige Download-URL.' : 'The catalog egg has an invalid download URL.', $error->getMessage());
            self::assertInstanceOf(InvalidArgumentException::class, $error->getPrevious());
            self::assertSame('https://raw.githubusercontent.com/pterodactyl/game-eggs/main/My%20Game/egg.json', (new EggCatalogEntry('id', 'name', '', '', 'https://raw.githubusercontent.com/pterodactyl/game-eggs/main/My Game/egg.json'))->downloadUrl());
        }
        Http::assertNothingSent();
    }

    public function test_catalog_failures_allow_retry_and_cache_only_original_data(): void
    {
        $service = new EggCatalogService;
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $service->refresh();
            $this->fake([EggCatalogService::INDEX_URL => Http::sequence()->pushFailedConnection()->push([$this->entry()])->push([])]);
            $error = $this->failure($service->all(...), HttpException::class);
            self::assertSame(502, $error->getStatusCode());
            self::assertSame($language === 'de' ? 'Der Pterodactyl-Egg-Katalog ist nicht erreichbar. Bitte versuche es erneut.' : 'Could not reach the Pterodactyl egg catalog. Please try again.', $error->getMessage());
            self::assertInstanceOf(ConnectionException::class, $error->getPrevious());
            $first = $service->all()[0]->toArray();
            $this->app->setLocale($language === 'de' ? 'en' : 'de');
            self::assertSame($first, $service->all()[0]->toArray());
            Http::assertSentCount(2);
            $service->refresh();
            self::assertSame([], $service->all());
            Http::assertSentCount(3);
            $this->app->setLocale($language);
            foreach ([302, 404, 503] as $status) {
                $service->refresh();
                $this->fake([EggCatalogService::INDEX_URL => Http::sequence()->push('original body', $status, ['Location' => 'https://example.test/ignored'])->push([])]);
                $error = $this->failure($service->all(...), HttpException::class);
                self::assertSame(502, $error->getStatusCode());
                self::assertSame($language === 'de' ? 'Der Download aus dem Pterodactyl-Egg-Katalog ist fehlgeschlagen. Bitte versuche es erneut.' : 'Could not download from the Pterodactyl egg catalog. Please try again.', $error->getMessage());
                self::assertSame([], $service->all());
                Http::assertSentCount(2);
                Http::assertSent(fn ($request) => $request->url() === EggCatalogService::INDEX_URL && $request->hasHeader('Accept', 'application/json'));
            }
        }
    }

    public function test_import_structural_errors_preserve_field_paths_and_strict_types(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            foreach ([
                ['meta.version', 'unsupported'], ['name', false], ['author', null],
                ['config', 'string'], ['scripts.installation', []], ['features', 'string'],
                ['docker_images.Java 21', false], ['file_denylist', [false]],
                ['variables', 'string'], ['variables.0.env_variable', false],
                ['variables.0.user_editable', 1], ['variables.0.user_viewable', 'true'],
                ['tags', [7]],
            ] as [$path, $value]) {
                $data = $this->egg();
                Arr::set($data, $path, $value);
                $json = json_encode($data, JSON_THROW_ON_ERROR);
                $field = $path === 'scripts.installation' ? 'scripts.installation.entrypoint' : $path;
                $error = $this->failure(fn () => EggImportData::fromJson($json), InvalidFileUploadException::class);
                self::assertSame(400, $error->getStatusCode());
                self::assertSame($language === 'de' ? 'Das Egg-Feld „'.$field.'“ fehlt oder ist ungültig.' : 'The egg field "'.$field.'" is missing or invalid.', $error->getMessage());
                self::assertSame($json, json_encode($data, JSON_THROW_ON_ERROR));
            }
            $data = $this->egg();
            $data['author'] = 'invalid';
            $error = $this->failure(fn () => EggImportData::fromJson(json_encode($data, JSON_THROW_ON_ERROR)), InvalidFileUploadException::class);
            self::assertSame($language === 'de' ? 'Das Egg-Feld „author“ ist ungültig: Die E-Mail-Adresse des Autors muss eine gültige E-Mail-Adresse sein.' : 'The egg field "author" is invalid: The author must be a valid email address.', $error->getMessage());
            $data = $this->egg();
            $data['docker_images'] = ['Literal :reason ä' => ';invalid'];
            $error = $this->failure(fn () => EggImportData::fromJson(json_encode($data, JSON_THROW_ON_ERROR)), InvalidFileUploadException::class);
            self::assertStringContainsString('docker_images.Literal :reason ä', $error->getMessage());
            self::assertStringContainsString($language === 'de' ? 'Das Format von Das Docker-Image ist ungültig.' : 'format is invalid.', $error->getMessage());
        }
    }

    public function test_file_failures_and_valid_v1_v2_imports_preserve_contents(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $file = $this->createMock(UploadedFile::class);
            $file->method('getError')->willReturn(UPLOAD_ERR_PARTIAL);
            $file->expects(self::never())->method('openFile');
            $error = $this->failure(fn () => EggImportData::fromFile($file), InvalidFileUploadException::class);
            self::assertSame($language === 'de' ? 'Die ausgewählte Datei ist ungültig und lässt sich nicht importieren.' : 'The selected file is not valid and cannot be imported.', $error->getMessage());
            $stream = $this->getMockBuilder(SplFileObject::class)->setConstructorArgs(['php://temp', 'w+'])->onlyMethods(['fread'])->getMock();
            $stream->expects(self::once())->method('fread')->with(1)->willReturn(false);
            $file = $this->createMock(UploadedFile::class);
            $file->method('getError')->willReturn(UPLOAD_ERR_OK);
            $file->method('isFile')->willReturn(true);
            $file->method('getSize')->willReturn(1);
            $file->expects(self::once())->method('openFile')->willReturn($stream);
            $error = $this->failure(fn () => EggImportData::fromFile($file), InvalidFileUploadException::class);
            self::assertSame($language === 'de' ? 'Die ausgewählte Datei konnte nicht gelesen werden.' : 'The selected file could not be read.', $error->getMessage());
            foreach (['minecraft/egg-paper.json', 'source-engine/egg-garrys-mod.json'] as $path) {
                $bytes = file_get_contents(base_path('database/Seeders/eggs/'.$path));
                $file = UploadedFile::fake()->createWithContent('original.json', $bytes);
                $parsed = EggImportData::fromFile($file);
                $snapshots[$language][$path] = serialize($parsed);
                self::assertSame($bytes, $file->getContent());
            }
        }
        self::assertSame($snapshots['en'], $snapshots['de']);
    }

    public function test_all_new_egg_field_labels_keep_error_keys_and_input_values(): void
    {
        $labels = [
            'catalog_id' => 'Die Katalogkennung', 'import_file' => 'Die Importdatei',
            'author' => 'Die E-Mail-Adresse des Autors', 'docker_images' => 'Die Docker-Images',
            'docker_images.*' => 'Das Docker-Image', 'force_outgoing_ip' => 'Die erzwungene ausgehende IP-Adresse',
            'file_denylist' => 'Die Liste gesperrter Dateien', 'file_denylist.*' => 'Der gesperrte Dateipfad',
            'features' => 'Die Funktionen', 'features.*' => 'Die Funktion', 'startup' => 'Der Startbefehl',
            'config_from' => 'Das Egg für die Konfigurationsübernahme', 'config_stop' => 'Der Stoppbefehl',
            'config_startup' => 'Die Startkonfiguration', 'config_logs' => 'Die Protokollkonfiguration',
            'config_files' => 'Die Dateikonfiguration', 'script_install' => 'Das Installationsskript',
            'script_is_privileged' => 'Der privilegierte Skriptzugriff', 'script_entry' => 'Der Skript-Einstiegspunkt',
            'script_container' => 'Das Skript-Container-Image', 'copy_script_from' => 'Das Egg für die Skriptübernahme',
            'env_variable' => 'Der Name der Umgebungsvariablen', 'rules' => 'Die Validierungsregeln',
            'default_value' => 'Der Standardwert', 'options' => 'Die Optionen', 'options.*' => 'Die Option',
            'variables' => 'Die Variablen', 'variables.*.name' => 'Der Variablenname',
            'variables.*.description' => 'Die Variablenbeschreibung', 'variables.*.env_variable' => 'Der Name der Umgebungsvariablen',
            'variables.*.rules' => 'Die Validierungsregeln', 'variables.*.default_value' => 'Der Standardwert',
        ];
        foreach ($labels as $field => $label) {
            $actual = str_replace('*', '0', $field);
            $input = [];
            Arr::set($input, $actual, null);
            foreach (['de', 'en'] as $language) {
                $this->app->setLocale($language);
                $validator = Validator::make($input, [$field => 'required']);
                self::assertFalse($validator->passes());
                self::assertSame([$actual], $validator->errors()->keys());
                self::assertSame($input, $validator->getData());
                $raw = str_contains($field, '*') ? $actual : str_replace('_', ' ', $actual);
                self::assertSame($language === 'de' ? $label.' ist erforderlich.' : 'The '.$raw.' field is required.', $validator->errors()->first());
            }
        }
    }

    public function test_actual_catalog_import_rejections_and_success_keep_database_state(): void
    {
        foreach (['de', 'en'] as $language) {
            $user = User::factory()->create(['root_admin' => true, 'language' => $language]);
            $this->actingAs($user->withAccessToken(new TransientToken), 'sanctum');
            $before = Egg::count();
            $activity = ActivityLog::count();
            $service = new EggCatalogService;
            $service->refresh();
            $this->fake([EggCatalogService::INDEX_URL => Http::response([$this->entry()])]);
            $this->postJson('/api/admin/eggs/catalog/import', ['catalog_id' => 'https://example.test/arbitrary.json'])->assertNotFound()
                ->assertJsonPath('errors.0.detail', $language === 'de' ? 'Das ausgewählte Egg ist nicht mehr im Pterodactyl-Katalog enthalten. Aktualisiere den Katalog und versuche es erneut.' : 'The selected egg is no longer in the Pterodactyl catalog. Refresh the catalog and try again.');
            Http::assertSentCount(1);
            foreach (['{', '{"meta":{"version":"unknown"}}'] as $invalid) {
                $service->refresh();
                $this->fake([EggCatalogService::INDEX_URL => Http::response([$this->entry()]), $this->entry()['downloadUrl'] => Http::response($invalid)]);
                $this->postJson('/api/admin/eggs/catalog/import', ['catalog_id' => $this->entry()['id']])->assertStatus(502)
                    ->assertJsonPath('errors.0.detail', $language === 'de' ? 'Das ausgewählte Katalog-Egg enthält eine ungültige Definition.' : 'The selected catalog egg contains an invalid definition.');
                Http::assertSentCount(2);
            }
            self::assertSame($before, Egg::count());
            self::assertSame($activity, ActivityLog::count());
            $service->refresh();
            $data = $this->egg();
            $data['name'] = 'Literal :field ä';
            $data['tags'] = [' custom ', 'custom', ''];
            $json = json_encode($data, JSON_THROW_ON_ERROR);
            $this->fake([EggCatalogService::INDEX_URL => Http::response([$this->entry()]), $this->entry()['downloadUrl'] => Http::response($json)]);
            $response = $this->postJson('/api/admin/eggs/catalog/import', ['catalog_id' => $this->entry()['id']])->assertCreated()->assertJsonPath('attributes.name', $data['name']);
            $imported = Egg::findOrFail($response->json('attributes.id'));
            self::assertSame($data['startup'], $imported->startup);
            self::assertSame($data['scripts']['installation']['script'], $imported->script_install);
            self::assertSame($data['docker_images'], $imported->docker_images);
            self::assertSame(count($data['variables']), $imported->variables()->count());
            self::assertSame(['custom'], $imported->tags()->pluck('slug')->all());
            self::assertSame($before + 1, Egg::count());
            Http::assertSentCount(2);
            $service->refresh();
            $this->fake([]);
            $this->postJson('/api/admin/eggs/catalog/import', [])->assertUnprocessable()->assertJsonPath('errors.0.meta.source_field', 'catalog_id')
                ->assertJsonPath('errors.0.detail', $language === 'de' ? 'Die Katalogkennung ist erforderlich.' : 'The catalog id field is required.');
            Http::assertNothingSent();
        }
    }

    public function test_wings_configuration_error_and_payload_preserve_original_semantics(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $structure = $this->createMock(ServerConfigurationStructureService::class);
            $structure->expects(self::once())->method('legacyForServer')->willReturn([]);
            $service = new EggConfigurationService($structure);
            $server = new Server;
            $server->setRelation('egg', null);
            $error = $this->failure(fn () => $service->forServer($server), UnexpectedValueException::class);
            self::assertSame($language === 'de' ? 'Dem Server ist kein Egg zugewiesen.' : 'The server does not have an egg assigned.', $error->getMessage());
            $server->setRelation('egg', (new Egg)->forceFill(['config_files' => '{}', 'config_startup' => '{"done":"Original :field ä","strip_ansi":true}', 'config_stop' => '^sigterm']));
            self::assertSame(['startup' => ['done' => ['Original :field ä'], 'user_interaction' => [], 'strip_ansi' => true], 'stop' => ['type' => 'signal', 'value' => 'SIGTERM'], 'configs' => []], $service->forServer($server));
        }
    }

    private function failure(callable $call, string $type): Throwable
    {
        try {
            $call();
        } catch (Throwable $error) {
            self::assertInstanceOf($type, $error);

            return $error;
        }
        self::fail('Expected rejection: '.$type);
    }

    private function fake(array $responses): void
    {
        // Laravel appends stubs; each scenario needs its own transport factory.
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake($responses);
    }

    private function entry(): array
    {
        return ['id' => 'literal :id', 'name' => 'Original Name', 'description' => 'Original :field ä', 'category' => 'games', 'downloadUrl' => 'https://raw.githubusercontent.com/pterodactyl/game-eggs/main/egg.json'];
    }

    private function egg(): array
    {
        return json_decode(file_get_contents(base_path('database/Seeders/eggs/minecraft/egg-paper.json')), true, flags: JSON_THROW_ON_ERROR);
    }
}
