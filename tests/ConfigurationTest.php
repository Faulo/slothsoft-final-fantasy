<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use ZipArchive;

#[CoversClass(Configuration::class)]
#[RunTestsInSeparateProcesses]
final class ConfigurationTest extends TestCase {
    public function testRomLocationCanBeConfiguredAndCleared(): void {
        Configuration::setRomPath('i', null);
        self::assertNull(Configuration::getRomPath('i'));
        Configuration::setRomPath('i', '/private/Final Fantasy (USA).nes');
        self::assertSame('/private/Final Fantasy (USA).nes', Configuration::getRomPath('i'));
        Configuration::setRomPath('i', null);
        self::assertNull(Configuration::getRomPath('i'));
    }
    
    #[DataProvider('environmentRomPaths')]
    public function testBootstrapConfiguresRomFromEnvironment(string $expectedPath): void {
        Configuration::setRomPath('i', null);
        self::assertTrue(putenv('FF1_ROM_PATH=' . $expectedPath));
        
        require dirname(__DIR__) . '/src/bootstrap.php';
        
        self::assertSame($expectedPath, Configuration::getRomPath('i'));
    }
    
    /** @return list<array{string}> */
    public static function environmentRomPaths(): array {
        return [
            ['/private/Final Fantasy (USA).nes'],
            ['0']
        ];
    }
    
    public function testBootstrapKeepsConfiguredPathWhenEnvironmentVariableIsUnset(): void {
        $expectedPath = '/private/Final Fantasy (USA).nes';
        Configuration::setRomPath('i', $expectedPath);
        self::assertTrue(putenv('FF1_ROM_PATH'));
        
        require dirname(__DIR__) . '/src/bootstrap.php';
        
        self::assertSame($expectedPath, Configuration::getRomPath('i'));
    }
    
    public function testRejectsEmptyPath(): void {
        $this->expectException(InvalidArgumentException::class);
        Configuration::setRomPath('i', '');
    }
    
    public function testZipReusesTheUnpackedRomWithoutExtractingEntryPaths(): void {
        $contents = "NES\x1A" . str_repeat("\0", 32);
        $archive = $this->zip(['../nested/game.NES' => $contents, 'readme.txt' => 'Fixture']);
        Configuration::setRomPath('i', $archive);
        $path = Configuration::getRomPath('i');
        self::assertNotNull($path);
        self::assertNotSame($archive, $path);
        self::assertSame($contents, file_get_contents($path));
        self::assertSame($path, Configuration::getRomPath('i'));
        self::assertFileDoesNotExist(dirname($archive) . '/../nested/game.NES');
        $sameZip = dirname($archive) . '/copy-' . basename($archive);
        self::assertTrue(copy($archive, $sameZip));
        Configuration::setRomPath('i', $sameZip);
        self::assertSame($path, Configuration::getRomPath('i'));
        Configuration::setRomPath('i', '/plain/replacement.nes');
        self::assertSame('/plain/replacement.nes', Configuration::getRomPath('i'));
        Configuration::setRomPath('i', null);
        self::assertNull(Configuration::getRomPath('i'));
    }
    
    /**
     * @param array<string, string> $entries
     */
    #[DataProvider('invalidZipEntries')]
    public function testRejectsUnsupportedZipContents(array $entries): void {
        $archive = $this->zip($entries);
        $this->expectException(InvalidArgumentException::class);
        Configuration::setRomPath('i', $archive);
    }
    
    /** @return list<array{array<string, string>}> */
    public static function invalidZipEntries(): array {
        return [
            [['readme.txt' => 'No ROM']],
            [['one.nes' => 'First', 'two.nes' => 'Second']],
            [['large.nes' => str_repeat("\0", 16 + 512 + 0x40001)]]
        ];
    }
    
    public function testInvalidZipDoesNotReplaceExistingConfiguration(): void {
        Configuration::setRomPath('i', '/plain/previous.nes');
        $path = temp_file(__CLASS__) . '.zip';
        file_put_contents($path, 'Not a ZIP');
        try {
            Configuration::setRomPath('i', $path);
            self::fail('Invalid ZIP should be rejected.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('/plain/previous.nes', Configuration::getRomPath('i'));
        }
    }
    
    /** @param array<string, string> $entries */
    private function zip(array $entries): string {
        $path = temp_file(__CLASS__) . '.ZIP';
        $zip = new ZipArchive();
        self::assertTrue($zip->open($path, ZipArchive::CREATE));
        foreach ($entries as $name => $contents) {
            self::assertTrue($zip->addFromString($name, $contents));
        }
        self::assertTrue($zip->close());
        return $path;
    }
    
    public function testRejectsUnsupportedTitleForRead(): void {
        $this->expectException(InvalidArgumentException::class);
        Configuration::getRomPath('ii');
    }
    
    public function testRejectsUnsupportedTitleForWrite(): void {
        $this->expectException(InvalidArgumentException::class);
        Configuration::setRomPath('ii', '/private/game.nes');
    }
    
    public function testRequireRomPathReturnsOnlyReadableConfiguredRoms(): void {
        $rom = Configuration::getRomPath('ii', 'ChaosRush');
        self::assertNotNull($rom);
        self::assertSame($rom, Configuration::requireRomPath('ii', 'ChaosRush'));
        foreach ([['ii', null], ['ii', 'Unknown']] as [$title, $version]) {
            try {
                Configuration::requireRomPath($title, $version);
                self::fail('Expected an unconfigured ROM to be rejected.');
            } catch (RuntimeException $exception) {
                self::assertSame('The Final Fantasy II ROM is not configured or readable.', $exception->getMessage());
            }
        }
        Configuration::setRomPath('i', temp_dir(__CLASS__) . '/missing.nes', 'Missing');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The Final Fantasy I ROM is not configured or readable.');
        Configuration::requireRomPath('i', 'Missing');
    }
    
    public function testFontFamilyNamesTheTitleAndAlias(): void {
        self::assertSame('Final Fantasy I', Configuration::getFontFamily('i', null));
        self::assertSame('Final Fantasy II Chaos Rush', Configuration::getFontFamily('ii', 'Chaos Rush'));
    }
}
