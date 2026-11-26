<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class TranslationCatalogTest extends TestCase
{
    public function test_every_core_permission_has_a_reviewed_german_description(): void
    {
        $root = getenv('PANEL_ROOT') ?: dirname(__DIR__, 2).'/.work/panel';
        $source = file_get_contents($root.'/resources/scripts/themes/classic/views/server/users/permissionText.ts');
        self::assertIsString($source);
        preg_match_all("/^\\s*'([\\w-]+\\.[\\w-]+)'\\s*:/m", $source, $matches);
        $expected = [];
        foreach (Pterodactyl\Models\Permission::permissions() as $group => $permissions) {
            foreach (array_keys($permissions['keys']) as $key) {
                $expected[] = $group.'.'.$key;
            }
        }
        $actual = $matches[1];
        sort($expected);
        sort($actual);
        self::assertSame($expected, $actual, 'Permission IDs must match upstream exactly; labels never replace IDs.');
    }

    public function test_every_panel_language_key_and_placeholder_has_a_german_counterpart(): void
    {
        $root = (getenv('PANEL_ROOT') ?: dirname(__DIR__, 2).'/.work/panel').'/resources/lang';
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/en', FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $relative = mb_substr($file->getPathname(), mb_strlen($root.'/en/'));
            self::assertFileExists($root.'/de/'.$relative);
            $english = $this->leaves(require $file->getPathname());
            $german = $this->leaves(require $root.'/de/'.$relative);
            foreach ($english as $key => $value) {
                self::assertArrayHasKey($key, $german, $relative.':'.$key);
                preg_match_all('/:([a-zA-Z_](?:[\w.-]*[a-zA-Z0-9_])?)/', $value, $en);
                preg_match_all('/:([a-zA-Z_](?:[\w.-]*[a-zA-Z0-9_])?)/', $german[$key], $de);
                sort($en[1]);
                sort($de[1]);
                self::assertSame($en[1], $de[1], $relative.':'.$key);
            }
        }
    }

    private function leaves(array $values, string $prefix = ''): array
    {
        $result = [];
        foreach ($values as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;
            if (is_array($value)) {
                $result += $this->leaves($value, $path);
            } else {
                self::assertIsString($value, $path);
                self::assertNotSame('', mb_trim($value), $path);
                $result[$path] = $value;
            }
        }

        return $result;
    }
}
