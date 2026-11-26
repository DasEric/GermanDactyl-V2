<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Pterodactyl\Rules\ValidExtensionSettings;
use Pterodactyl\Services\Extensions\ExtensionSettingValueGuard;

final class ExtensionSettingValidationRestoredTest extends PanelTestCase
{
    public function test_original_english_guard_and_validation_status_are_restored(): void
    {
        $this->app->setLocale('en');
        try {
            ExtensionSettingValueGuard::assertValues([true]);
            self::fail('Expected original guard rejection.');
        } catch (UnexpectedValueException $error) {
            self::assertSame(UnexpectedValueException::class, $error::class);
            self::assertSame('Extension setting names must be strings.', $error->getMessage());
        }
        try {
            Validator::make(['settings' => [true]], ['settings' => [new ValidExtensionSettings]])->validate();
            self::fail('Expected original validation rejection.');
        } catch (ValidationException $error) {
            self::assertSame(422, $error->status);
            self::assertSame(['settings' => ['Extension setting names must be strings.']], $error->errors());
        }
    }
}
