<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Exceptions\Http\Server\ServerStateConflictException;
use Pterodactyl\Http\Requests\Api\ApiRequest;
use Pterodactyl\Models\Server;

final class ServerErrorRestoredTest extends PanelTestCase
{
    public function test_original_form_request_and_server_error_messages_are_restored(): void
    {
        $this->app->setLocale('de');
        $request = new class extends ApiRequest
        {
            public function authorize(): bool
            {
                return false;
            }
        };
        $request->setContainer($this->app);
        try {
            $request->validateResolved();
            self::fail('Denied request accepted.');
        } catch (AuthorizationException $exception) {
            self::assertSame('This action is unauthorized.', $exception->getMessage());
        }
        $exception = new ServerStateConflictException(new Server(['status' => Server::STATUS_SUSPENDED]));
        self::assertSame(409, $exception->getStatusCode());
        self::assertSame('This server is currently suspended and the functionality requested is unavailable.', $exception->getMessage());
        $connection = new DaemonConnectionException(new RuntimeException('Original'));
        self::assertSame(504, $connection->getStatusCode());
        self::assertSame('Could not establish a connection to the machine running this server. Please try again.', $connection->getMessage());
        self::assertFileDoesNotExist(resource_path('lang/en/server/errors.php'));
        self::assertFileDoesNotExist(resource_path('lang/de/server/errors.php'));
    }
}
