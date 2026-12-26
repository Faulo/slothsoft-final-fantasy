<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use DOMXPath;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Slothsoft\Core\ServerEnvironment;
use Slothsoft\Farah\FarahUrl\FarahUrl;
use Slothsoft\Farah\Module\Module;
use Slothsoft\FinalFantasy\I\SaveRepository;

/** @runTestsInSeparateProcesses */
final class SaveTest extends TestCase {
    public function testChangingOneSlotPreservesTheOtherBatteryBytes(): void {
        $contents = self::fixture();
        $save = new Save($contents);
        self::assertSame([1, 3], $save->validSlots());
        self::assertSame($contents, $save->withChanges(3, [], []));
        $changed = $save->withChanges(3, [
            'gil' => '450',
            'inventory' => [0 => '1', 18 => '16'],
            'characters' => [0 => [
                'stats' => ['hp' => '50', 'max-hp' => '60', 'strength' => '22'],
                'equipment' => ['right-hand' => '83', 'head' => '112'],
                'skills' => ['sword' => ['level' => '6', 'experience' => '72']],
                'spells' => [0 => ['id' => '1', 'level' => '4', 'experience' => '55']],
            ]],
        ], [1 => 'key', 16 => 'consumable', 83 => 'weapon', 112 => 'head']);
        self::assertSame(substr($contents, 0, 0x900), substr($changed, 0, 0x900));
        self::assertSame(substr($contents, 0xC00), substr($changed, 0xC00));
        self::assertSame("\x02", $changed[0x91A]);
        $updated = new Save($changed);
        self::assertSame([1, 3], $updated->validSlots());
        $slot = $updated->read(3);
        self::assertSame(450, $slot['gil']);
        self::assertSame(16, $slot['inventory'][18]);
        $character = $slot['characters'][0];
        self::assertSame(50, $character['stats']['hp']);
        self::assertSame(60, $character['stats']['max-hp']);
        self::assertSame(22, $character['stats']['strength']);
        self::assertSame(83, $character['equipment']['right-hand']);
        self::assertSame(112, $character['equipment']['head']);
        self::assertSame(['level' => 6, 'experience' => 72], $character['skills']['sword']);
        self::assertSame(['id' => 1, 'level' => 4, 'experience' => 55], $character['spells'][0]);
    }
    
    public function testInvalidEquipmentCannotChangeTheOriginal(): void {
        $contents = self::fixture();
        $save = new Save($contents);
        try {
            $save->withChanges(1, ['characters' => [0 => ['equipment' => ['head' => 83]]]], [83 => 'weapon']);
            self::fail('A weapon cannot be equipped on the head.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('fit', $exception->getMessage());
        }
        self::assertSame($contents, $save->withChanges(1, [], []));
    }
    
    public function testEmptyBatteryDoesNotMasqueradeAsAValidSlot(): void {
        $this->expectException(InvalidArgumentException::class);
        new Save(str_repeat("\0", Save::SIZE));
    }
    
    public function testEditorRendersTheSelectedSlotInTheSelectedAlias(): void {
        $user = SaveRepository::userId('');
        $original = self::fixture();
        foreach (['ChaosRush', 'NeoDemiforce'] as $edition) {
            $directory = ServerEnvironment::getDataDirectory() . '/slothsoft/final-fantasy/ii/versions/' . hash('sha256', $edition) . '/users';
            $repository = new SaveRepository($directory, static function (string $contents): void {
                new Save($contents);
            });
            $repository->store($user, $original);
            try {
                $_GET = ['slot' => '3', 'user' => $user];
                $_SERVER['REQUEST_METHOD'] = 'POST';
                $_POST = ['ff-action' => 'preview', 'ff-slot' => '3', 'edit' => ['gil' => '7000']];
                $reference = FarahUrl::createFromReference("farah://slothsoft@final-fantasy/ii/api/editor?version=$edition&user=$user&slot=3");
                $document = Module::resolveToDOMWriter($reference)->toDocument();
                self::assertTrue($document->schemaValidate(dirname(__DIR__, 2) . '/assets/schema/ii/1.0.xsd'));
                $xpath = new DOMXPath($document);
                $xpath->registerNamespace('sf2', Catalog::XML_NAMESPACE);
                self::assertSame($edition, $xpath->evaluate('string(/*/@rom-version)'));
                self::assertSame('3', $xpath->evaluate('string(//sf2:editor/@slot)'));
                self::assertSame('7000', $xpath->evaluate('string(//sf2:editor/@gil)'));
                self::assertSame('ABC', $xpath->evaluate('string(//sf2:editor/sf2:character[@index="0"]/@name)'));
                self::assertSame($original, $repository->load($user));
            } finally {
                unlink("$directory/$user.sav");
            }
        }
    }
    
    private static function fixture(): string {
        $data = str_repeat("\0", 0x300);
        $data = substr_replace($data, "\x8A\x8B\x8C\xFF\xFF\xFF", 0x102, 6);
        $data[0x108] = "\x1E";
        $data[0x10A] = "\x28";
        $data[0x2FE] = "\x5A";
        $data[0x2FF] = chr(255 - (array_sum(array_map(ord(...), str_split($data))) & 255));
        return str_repeat("\0", 0x300) . $data . str_repeat("\0", 0x300) . $data . str_repeat("\0", Save::SIZE - 0xC00);
    }
}
