<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Pterodactyl\Contracts\Extensions\ReplacesExtensionSettingFiles;
use Pterodactyl\Contracts\Extensions\UpdatesExtensionSettings;
use Pterodactyl\Exceptions\Extensions\InvalidExtensionException;
use Pterodactyl\Http\Controllers\Api\Admin\Themes\ThemeController;
use Pterodactyl\Http\Requests\Api\Admin\Themes\GetThemesRequest;
use Pterodactyl\Http\Requests\Api\Admin\Themes\UpdateThemeRequest;
use Pterodactyl\Http\Requests\Api\Admin\Themes\UpdateThemeSettingsRequest;
use Pterodactyl\Http\Resources\Api\Admin\ThemeResource;
use Pterodactyl\Services\Extensions\ExtensionManifest;
use Pterodactyl\Services\Extensions\ExtensionManifestValidator;
use Pterodactyl\Services\Extensions\ExtensionRepository;
use Pterodactyl\Services\Themes\ThemeRepository;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class ThemeTranslationTest extends PanelTestCase
{
    public function test_core_theme_metadata_is_localized_without_changing_external_metadata(): void
    {
        $item = ['theme' => null, 'icon_url' => null, 'enabled' => true, 'active' => true, 'previewing' => false, 'problem' => null];
        $this->app->setLocale('de');
        $classic = (new ThemeResource($item))->toArray(new Request);
        self::assertSame('classic', $classic['id']);
        self::assertSame('Classic', $classic['name']);
        self::assertSame('Das panel-eigene Design, das in jeder Installation enthalten ist.', $classic['description']);
        self::assertTrue($classic['active']);
        $item['theme'] = $this->manifest('english-theme');
        $external = (new ThemeResource($item))->toArray(new Request);
        self::assertSame('English name', $external['name']);
        self::assertSame('English description', $external['description']);
        self::assertSame('English author', $external['author']);
        $this->app->setLocale('en');
        $item['theme'] = null;
        self::assertSame("The panel's own look, built into every installation.", (new ThemeResource($item))->toArray(new Request)['description']);
    }

    public function test_disabled_missing_and_unavailable_themes_retain_their_guards_in_both_languages(): void
    {
        $repository = $this->repository(['english-theme' => $this->manifest('english-theme')], []);
        $this->app->setLocale('de');
        config(['extensions.enabled' => false]);
        self::assertSame('Erweiterungen sind in diesem Panel deaktiviert.', $repository->activationProblem('english-theme'));
        self::assertNull($repository->activationProblem('classic'));
        config(['extensions.enabled' => true]);
        self::assertSame('"missing" ist kein installiertes Theme.', $repository->activationProblem('missing'));
        self::assertSame('Theme "english-theme" ist nicht aktiviert oder konnte nicht geladen werden.', $repository->activationProblem('english-theme'));
        $this->app->setLocale('en');
        self::assertSame('"missing" is not an installed theme.', $repository->activationProblem('missing'));
        self::assertSame('Theme "english-theme" is not enabled or failed to load.', $repository->activationProblem('english-theme'));
    }

    public function test_theme_chain_order_and_parent_errors_remain_unchanged(): void
    {
        config(['extensions.enabled' => true]);
        $this->app->setLocale('de');
        $base = $this->manifest('base');
        $child = $this->manifest('child', 'base');
        $repository = $this->repository(['base' => $base, 'child' => $child], ['base' => $base, 'child' => $child]);
        self::assertSame(['base', 'child'], array_map(fn ($theme) => $theme->id, $repository->chain('child')));
        self::assertSame(['dark'], $repository->schemes($repository->chain('child')));
        $missing = $this->repository(['child' => $child], ['child' => $child]);
        self::assertSame('Theme "child" erweitert "base", das nicht als Theme installiert ist.', $missing->activationProblem('child'));
        $loop = $this->manifest('loop', 'loop');
        $circular = $this->repository(['loop' => $loop], ['loop' => $loop]);
        self::assertSame('Theme "loop" erweitert sich über "loop" selbst.', $circular->activationProblem('loop'));
        $this->app->setLocale('en');
        self::assertSame('Theme "child" extends "base", which is not an installed theme.', $missing->activationProblem('child'));
        self::assertSame('Theme "loop" extends itself through "loop".', $circular->activationProblem('loop'));
    }

    public function test_active_theme_guard_still_throws_and_catalog_placeholders_match(): void
    {
        $repository = $this->repository([], []);
        $active = new ReflectionProperty(ThemeRepository::class, 'active');
        $active->setValue($repository, 'english-theme');
        $this->app->setLocale('de');
        $repository->assertNotActive('another-theme');
        try {
            $repository->assertNotActive('english-theme');
            self::fail('Active theme was not protected.');
        } catch (InvalidExtensionException $error) {
            self::assertSame('Theme "english-theme" ist aktiv. Aktiviere zuerst ein anderes Theme oder setze das Panel auf Classic zurück.', $error->getMessage());
        }
        $english = require resource_path('lang/en/themes.php');
        $german = require resource_path('lang/de/themes.php');
        self::assertSame(array_keys($english), array_keys($german));
        foreach ($english as $key => $text) {
            preg_match_all('/:[a-z_]+/', $text, $en);
            preg_match_all('/:[a-z_]+/', $german[$key], $de);
            sort($en[0]);
            sort($de[0]);
            self::assertSame($en[0], $de[0], $key);
        }
        self::assertSame('Einstellung "English-key" ist keine Bildeinstellung.', trans('themes.not_image_setting', ['setting' => 'English-key']));
    }

    public function test_controller_errors_keep_404_and_never_mutate_settings(): void
    {
        $repository = $this->repository([], []);
        $controller = $this->app->make(ThemeController::class);
        $updates = $this->createMock(UpdatesExtensionSettings::class);
        $updates->expects(self::never())->method('update');
        $files = $this->createMock(ReplacesExtensionSettingFiles::class);
        $files->expects(self::never())->method('replace');
        $cases = [
            [fn () => $controller->settings(new GetThemesRequest, $repository, 'English-id'),
                'Theme "English-id" ist nicht installiert.', 'Theme "English-id" is not installed.'],
            [fn () => $controller->updateSettings(new UpdateThemeSettingsRequest, $updates, $repository, 'classic'),
                'Das Classic-Theme hat keine Einstellungen.', 'The classic theme has no settings.'],
            [fn () => $controller->clearImage(new UpdateThemeRequest, $files, $repository, 'classic', 'English-key'),
                'Einstellung "English-key" ist keine Bildeinstellung.', 'Setting "English-key" is not an image setting.'],
        ];
        foreach (['de' => 1, 'en' => 2] as $language => $index) {
            $this->app->setLocale($language);
            foreach ($cases as $case) {
                try {
                    $case[0]();
                    self::fail('Expected HTTP 404.');
                } catch (HttpException $error) {
                    self::assertSame(404, $error->getStatusCode());
                    self::assertSame($case[$index], $error->getMessage());
                }
            }
        }
    }

    private function manifest(string $id, string $parent = 'classic'): ExtensionManifest
    {
        return ExtensionManifest::fromValidatedData('/tmp/gdv2-theme-fixture/'.$id, [
            'id' => $id, 'type' => 'theme', 'name' => 'English name', 'description' => 'English description',
            'author' => 'English author', 'version' => '1.0.0', 'theme' => ['extends' => $parent],
        ], [], null, 'isolated', null);
    }

    private function repository(array $discovered, array $enabled): ThemeRepository
    {
        $extensions = $this->createStub(ExtensionRepository::class);
        $extensions->method('discovered')->willReturn(new Collection($discovered));
        $extensions->method('enabled')->willReturn(new Collection($enabled));

        return new ThemeRepository($extensions, $this->app->make(ExtensionManifestValidator::class));
    }
}
