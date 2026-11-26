<?php

declare(strict_types=1);

final class RestoredStateTest extends PanelTestCase
{
    public function test_german_catalog_and_language_option_are_removed(): void
    {
        self::assertDirectoryDoesNotExist(resource_path('lang/de'));
        self::assertArrayNotHasKey('de', $this->user('en')->getAvailableLanguages());
        self::assertFileDoesNotExist(resource_path('scripts/lib/localeText.ts'));
        self::assertFileDoesNotExist(resource_path('lang/en/notifications.php'));
        self::assertFileDoesNotExist(resource_path('lang/en/themes.php'));
        self::assertFileDoesNotExist(resource_path('lang/de/themes.php'));
        self::assertFileDoesNotExist(resource_path('lang/en/extensions.php'));
        self::assertFileDoesNotExist(resource_path('lang/de/extensions.php'));
        self::assertFileDoesNotExist(resource_path('lang/en/security.php'));
        self::assertFileDoesNotExist(resource_path('lang/de/security.php'));
        self::assertFileDoesNotExist(resource_path('scripts/lib/activityText.ts'));
        self::assertFileDoesNotExist(resource_path('scripts/components/elements/codemirror/locale.ts'));
        self::assertFileDoesNotExist(resource_path('scripts/themes/classic/views/server/users/permissionText.ts'));
    }
}
