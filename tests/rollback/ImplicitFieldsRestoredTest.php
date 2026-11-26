<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Validator;

final class ImplicitFieldsRestoredTest extends PanelTestCase
{
    public function test_original_implicit_labels_and_field_keys_are_restored(): void
    {
        $this->app->setLocale('de');
        foreach ([
            'smtp.port' => 'The smtp.port field is required.',
            'first_name' => 'The first name field is required.',
            'preferences.language' => 'The preferences.language field is required.',
            'daemon_sftp' => 'The daemon sftp field is required.',
            'current_password' => 'The current password field is required.',
        ] as $field => $message) {
            $validator = Validator::make([], [$field => 'required']);
            self::assertFalse($validator->passes());
            self::assertSame([$field => [$message]], $validator->errors()->toArray());
        }
        self::assertFileDoesNotExist(resource_path('lang/de/validation.php'));
    }
}
