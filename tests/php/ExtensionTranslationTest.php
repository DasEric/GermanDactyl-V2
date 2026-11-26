<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Pterodactyl\Contracts\Extensions\ReplacesExtensionSettingFiles;
use Pterodactyl\Contracts\Extensions\UpdatesExtensionSettings;
use Pterodactyl\Exceptions\Extensions\ExtensionAlreadyInstalledException;
use Pterodactyl\Http\Controllers\Api\Admin\Extensions\ExtensionController;
use Pterodactyl\Http\Requests\Api\Admin\Extensions\GetExtensionsRequest;
use Pterodactyl\Http\Requests\Api\Admin\Extensions\UpdateExtensionRequest;
use Pterodactyl\Http\Requests\Api\Admin\Extensions\UpdateExtensionSettingsRequest;
use Pterodactyl\Http\Requests\Api\Admin\Extensions\UploadExtensionSettingFileRequest;
use Pterodactyl\Services\Extensions\ExtensionAssetPublisher;
use Pterodactyl\Services\Extensions\ExtensionManifest;
use Pterodactyl\Services\Extensions\ExtensionRepository;
use Pterodactyl\Services\Extensions\ExtensionSettings;
use Pterodactyl\Services\Extensions\ExtensionSettingsDefinition;
use Pterodactyl\Services\Extensions\ExtensionSettingsRegistry;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class ExtensionTranslationTest extends PanelTestCase
{
    public function test_replacement_conflict_keeps_status_code_metadata_and_html_behavior(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            foreach (['1.0.0', null] as $installedVersion) {
                $error = new ExtensionAlreadyInstalledException('votes', $installedVersion, '2.0.0', true);
                $response = $error->render(Request::create('/api/admin/extensions', 'POST'));
                self::assertSame(409, $response->getStatusCode());
                $data = $response->getData(true)['errors'][0];
                self::assertSame('ExtensionAlreadyInstalledException', $data['code']);
                self::assertSame('409', $data['status']);
                $version = $installedVersion === null ? '' : ' v1.0.0';
                self::assertSame($language === 'de'
                    ? 'Erweiterung "votes"'.$version.' ist bereits installiert. Das Ersetzen durch v2.0.0 muss bestätigt werden.'
                    : 'Extension "votes"'.$version.' is already installed; replacing it with v2.0.0 must be confirmed.',
                    $data['detail']);
                self::assertSame('votes', $data['meta']['identifier']);
                self::assertSame($installedVersion, $data['meta']['installed_version']);
                self::assertSame('2.0.0', $data['meta']['version']);
                self::assertTrue($data['meta']['enabled']);
                self::assertNull($error->render(Request::create('/admin/extensions')));
                $json = Request::create('/admin/extensions');
                $json->headers->set('Accept', 'application/json');
                self::assertSame(409, $error->render($json)->getStatusCode());
            }
        }
    }

    public function test_missing_extension_settings_and_icons_keep_404_and_do_not_mutate(): void
    {
        $controller = new ExtensionController;
        $repository = $this->createStub(ExtensionRepository::class);
        $repository->method('discovered')->willReturn(new Collection);
        $registry = new ExtensionSettingsRegistry;
        $assets = $this->createStub(ExtensionAssetPublisher::class);
        $updates = $this->createMock(UpdatesExtensionSettings::class);
        $updates->expects(self::never())->method('update');
        $files = $this->createMock(ReplacesExtensionSettingFiles::class);
        $files->expects(self::never())->method('replace');
        $cases = [
            [fn () => $controller->icon(new GetExtensionsRequest, $repository, $assets, 'votes'), 'Erweiterung "votes" hat kein Bildsymbol.', 'Extension "votes" has no image icon.'],
            [fn () => $controller->settings(new GetExtensionsRequest, $repository, $registry, 'votes'), 'Erweiterung "votes" ist nicht installiert.', 'Extension "votes" is not installed.'],
            [fn () => $controller->updateSettings(new UpdateExtensionSettingsRequest, $updates, $registry, 'votes'), 'Erweiterung "votes" hat keine Einstellungen registriert (sie ist möglicherweise deaktiviert).', 'Extension "votes" has not registered settings (it may be disabled).'],
            [fn () => $controller->uploadSettingFile(new UploadExtensionSettingFileRequest, $files, $registry, 'votes', 'logo'), 'Erweiterung "votes" hat keine Einstellungen registriert (sie ist möglicherweise deaktiviert).', 'Extension "votes" has not registered settings (it may be disabled).'],
            [fn () => $controller->clearSettingFile(new UpdateExtensionRequest, $files, $registry, 'votes', 'logo'), 'Erweiterung "votes" hat keine Einstellungen registriert (sie ist möglicherweise deaktiviert).', 'Extension "votes" has not registered settings (it may be disabled).'],
        ];
        foreach (['de' => 1, 'en' => 2] as $language => $index) {
            $this->app->setLocale($language);
            foreach ($cases as $case) {
                $this->assert404($case[0], $case[$index]);
            }
        }
    }

    public function test_non_file_setting_guards_remain_404_without_file_mutation(): void
    {
        $registry = new ExtensionSettingsRegistry;
        $registry->register('votes', new ExtensionSettingsDefinition(new ExtensionSettings('votes'), []));
        $controller = new ExtensionController;
        $files = $this->createMock(ReplacesExtensionSettingFiles::class);
        $files->expects(self::never())->method('replace');
        foreach (['de' => 'Einstellung "logo" ist keine Dateieinstellung.', 'en' => 'Setting "logo" is not a file setting.'] as $language => $message) {
            $this->app->setLocale($language);
            $this->assert404(fn () => $controller->uploadSettingFile(new UploadExtensionSettingFileRequest, $files, $registry, 'votes', 'logo'), $message);
            $this->assert404(fn () => $controller->clearSettingFile(new UpdateExtensionRequest, $files, $registry, 'votes', 'logo'), $message);
        }
    }

    public function test_invalid_manifest_metadata_and_unregistered_settings_preserve_structure(): void
    {
        $repository = $this->createStub(ExtensionRepository::class);
        $manifest = ExtensionManifest::fromValidatedData('/tmp/gdv2-extension-fixture/votes', [
            'id' => 'votes', 'name' => 'English name', 'version' => '1.0.0',
        ], [], null, 'isolated', null);
        $repository->method('discovered')->willReturn(new Collection(['votes' => $manifest]));
        $controller = new ExtensionController;
        $registry = new ExtensionSettingsRegistry;
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $response = $controller->settings(new GetExtensionsRequest, $repository, $registry, 'votes');
            self::assertSame(200, $response->getStatusCode());
            self::assertSame(['data' => ['registered' => false, 'schema' => []]], $response->getData(true));
        }
        $invalid = $this->createStub(ExtensionRepository::class);
        $invalid->method('discovered')->willReturn(new Collection);
        $invalid->method('records')->willReturn(new Collection);
        $invalid->method('discoveryErrors')->willReturn(['broken' => 'English diagnostic']);
        $assets = $this->createStub(ExtensionAssetPublisher::class);
        foreach (['de' => '(ungültiges Manifest)', 'en' => '(invalid manifest)'] as $language => $name) {
            $this->app->setLocale($language);
            $data = $controller->index(new GetExtensionsRequest, $invalid, $assets)->getData(true)['data'][0];
            self::assertSame($name, $data['name']);
            self::assertSame('broken', $data['id']);
            self::assertSame('English diagnostic', $data['error']);
            self::assertSame('invalid', $data['state']);
            self::assertSame('manifest', $data['error_phase']);
            self::assertFalse($data['enabled']);
        }
    }

    private function assert404(Closure $action, string $message): void
    {
        try {
            $action();
            self::fail('Expected HTTP 404.');
        } catch (HttpException $error) {
            self::assertSame(404, $error->getStatusCode());
            self::assertSame($message, $error->getMessage());
        }
    }
}
