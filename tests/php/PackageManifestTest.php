<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class PackageManifestTest extends TestCase
{
    public function test_every_patch_has_a_checksum_and_is_supported_by_the_installer(): void
    {
        $root = dirname(__DIR__, 2);
        $sums = $this->checksums($root.'/patches/SHA256SUMS');
        $patches = array_map('basename', glob($root.'/patches/v*.patch') ?: []);
        sort($patches);
        self::assertNotEmpty($patches);
        self::assertSame($patches, array_keys($sums), 'Every patch needs exactly one checksum line.');

        $installer = file_get_contents($root.'/install.sh');
        self::assertSame(1, preg_match('/^SUPPORTED_VERSIONS=\(([^)]*)\)$/m', $installer, $matches));
        preg_match_all('/"([^"]+)"/', $matches[1], $versions);
        $supported = array_map(fn (string $version): string => 'v'.$version.'.patch', $versions[1]);
        sort($supported);
        self::assertSame($patches, $supported, 'Installer versions and shipped patches must match.');

        foreach ($sums as $file => $hash) {
            self::assertSame($hash, hash_file('sha256', $root.'/patches/'.$file), $file);
        }
    }

    public function test_patches_only_touch_panel_source_and_never_rename_files(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (glob($root.'/patches/v*.patch') ?: [] as $patch) {
            $contents = file_get_contents($patch);
            self::assertStringStartsWith('diff --git ', $contents);
            preg_match_all('/^diff --git a\/(.+) b\/(.+)$/m', $contents, $matches);
            self::assertNotEmpty($matches[1]);
            self::assertSame($matches[1], $matches[2], 'The translation package must not silently rename files.');
            self::assertSame($matches[1], array_values(array_unique($matches[1])), 'Duplicate paths in '.basename($patch));
            self::assertDoesNotMatchRegularExpression('/^(deleted file mode|rename from|rename to)/m', $contents);
            foreach ($matches[1] as $path) {
                self::assertMatchesRegularExpression('/^(app|resources|bootstrap)\/[a-zA-Z0-9_.\/-]+$/', $path);
                self::assertNotContains('..', explode('/', $path));
            }
        }
    }

    /** @return array<string, string> */
    private function checksums(string $file): array
    {
        $lines = file($file, FILE_IGNORE_NEW_LINES);
        self::assertNotEmpty($lines);
        $hashes = [];
        foreach ($lines as $line) {
            self::assertSame(1, preg_match('/^([a-f0-9]{64})  (v[0-9A-Za-z.\-]+\.patch)$/', $line, $matches), 'Malformed checksum line: '.$line);
            self::assertArrayNotHasKey($matches[2], $hashes);
            $hashes[$matches[2]] = $matches[1];
        }
        ksort($hashes);

        return $hashes;
    }
}
