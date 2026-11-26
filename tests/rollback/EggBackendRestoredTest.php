<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use Pterodactyl\Data\EggCatalogEntry;
use Pterodactyl\Data\EggImportData;
use Pterodactyl\Exceptions\Service\InvalidFileUploadException;
use Pterodactyl\Services\Eggs\EggCatalogService;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class EggBackendRestoredTest extends PanelTestCase
{
    public function test_original_catalog_and_import_errors_are_restored(): void
    {
        $this->app->setLocale('de');
        Http::preventStrayRequests();
        Http::fake([EggCatalogService::INDEX_URL => Http::response('', 503)]);
        (new EggCatalogService)->refresh();
        foreach ([
            [fn () => EggCatalogEntry::listFromJson('{'), HttpException::class, 502, 'Pterodactyl returned an invalid egg catalog. Please try again later.'],
            [fn () => (new EggCatalogEntry('id', 'name', '', '', 'https://example.test/egg.json'))->downloadUrl(), HttpException::class, 502, 'The catalog egg does not have an official Pterodactyl download URL.'],
            [fn () => (new EggCatalogService)->all(), HttpException::class, 502, 'Could not download from the Pterodactyl egg catalog. Please try again.'],
            [fn () => EggImportData::fromJson('{"meta":{"version":"unknown"}}'), InvalidFileUploadException::class, 400, 'The egg field "meta.version" is missing or invalid.'],
        ] as [$call, $type, $status, $message]) {
            try {
                $call();
                self::fail('Expected the original rejection.');
            } catch (Throwable $error) {
                self::assertInstanceOf($type, $error);
                self::assertSame($status, $error->getStatusCode());
                self::assertSame($message, $error->getMessage());
            }
        }
        self::assertFileDoesNotExist(resource_path('lang/de/eggs.php'));
        self::assertFileDoesNotExist(resource_path('lang/en/eggs.php'));
    }
}
