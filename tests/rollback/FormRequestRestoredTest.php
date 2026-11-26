<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Validator;
use Pterodactyl\Http\Requests\Api\Admin\Nodes\StoreNodeRequest;
use Pterodactyl\Http\Requests\Api\Admin\Users\StoreUserRequest;
use Pterodactyl\Http\Requests\Api\Client\Servers\Databases\StoreDatabaseRequest;

final class FormRequestRestoredTest extends PanelTestCase
{
    public function test_original_form_labels_messages_and_catalog_absence(): void
    {
        $this->app->setLocale('de');
        self::assertSame('First Name', (new StoreUserRequest)->attributes()['name_first']);
        self::assertSame('Daemon Base Path', (new StoreNodeRequest)->attributes()['daemon_base']);
        self::assertSame('The database name you have selected is already in use by this server.', (new StoreDatabaseRequest)->messages()['database.unique']);
        $request = StoreNodeRequest::create('https://panel.example.test/node', 'POST', ['scheme' => 'http']);
        $validator = Validator::make([], []);
        foreach ($request->after() as $after) {
            $after($validator);
        }
        self::assertSame(['HTTP node connections cannot be used when the Panel is loaded over HTTPS.'], $validator->errors()->get('scheme'));
        self::assertFileDoesNotExist(resource_path('lang/en/request_fields.php'));
        self::assertFileDoesNotExist(resource_path('lang/de/request_fields.php'));
    }
}
