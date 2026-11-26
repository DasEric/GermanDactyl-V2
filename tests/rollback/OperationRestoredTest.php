<?php

declare(strict_types=1);

use Pterodactyl\Exceptions\Service\Allocation\AutoAllocationNotEnabledException;
use Pterodactyl\Exceptions\Service\Backup\BackupLockedException;
use Pterodactyl\Exceptions\Service\Backup\TooManyBackupsException;
use Pterodactyl\Exceptions\Service\Database\NoSuitableDatabaseHostException;

final class OperationRestoredTest extends PanelTestCase
{
    public function test_original_operation_exceptions_and_absent_catalogs_are_restored(): void
    {
        $this->app->setLocale('de');
        self::assertSame('Cannot delete a backup that is marked as locked.', (new BackupLockedException)->getMessage());
        self::assertSame('Cannot create a new backup, this server has reached its limit of 7 backups.', (new TooManyBackupsException(7))->getMessage());
        self::assertSame('Server auto-allocation is not enabled for this instance.', (new AutoAllocationNotEnabledException)->getMessage());
        self::assertSame('No database host was found that meets the requirements for this server.', (new NoSuitableDatabaseHostException)->getMessage());
        self::assertFileDoesNotExist(resource_path('lang/en/server/operations.php'));
        self::assertFileDoesNotExist(resource_path('lang/de/server/operations.php'));
    }
}
