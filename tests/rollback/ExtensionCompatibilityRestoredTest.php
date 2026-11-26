<?php

declare(strict_types=1);

use Pterodactyl\Exceptions\Extensions\InvalidExtensionException;
use Pterodactyl\Services\Extensions\ExtensionCompatibility;
use Pterodactyl\Services\Extensions\ExtensionManifest;

final class ExtensionCompatibilityRestoredTest extends PanelTestCase
{
    public function test_original_dependency_messages_are_restored_even_with_german_locale(): void
    {
        $this->app->setLocale('de');
        config(['extensions.panel_version' => '2.0.0', 'extensions.sdk_version' => '2.0.0-beta.1']);
        $manifest = ExtensionManifest::fromValidatedData('', ['id' => 'child', 'name' => 'child', 'version' => '1.0.0', 'requires' => ['extensions' => ['base' => '^1.0']]], [], null, 'native', null);
        $service = new ExtensionCompatibility;
        $result = $service->resolve(collect(['child' => $manifest]));
        self::assertSame([], $result['manifests']->all());
        self::assertSame(['child' => 'Extension "child" requires enabled extension "base" ^1.0.'], $result['errors']);
        try {
            $service->assertCanDisable('base', collect(['child' => $manifest]));
            self::fail('The original dependency guard must still reject.');
        } catch (InvalidExtensionException $error) {
            self::assertSame('Disable dependent extension "child" before "base".', $error->getMessage());
        }
        self::assertFileDoesNotExist(resource_path('lang/de/extensions.php'));
    }
}
