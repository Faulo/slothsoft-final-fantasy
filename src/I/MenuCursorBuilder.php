<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use InvalidArgumentException;
use RuntimeException;
use Slothsoft\Farah\Exception\HttpStatusException;
use Slothsoft\Farah\FarahUrl\FarahUrlArguments;
use Slothsoft\Farah\Module\Asset\AssetArguments;
use Slothsoft\Farah\Module\Asset\AssetArgumentsInterface;
use Slothsoft\Farah\Module\Asset\AssetInterface;
use Slothsoft\Farah\Module\Asset\ExecutableBuilderStrategy\ExecutableBuilderStrategyInterface;
use Slothsoft\Farah\Module\Executable\ExecutableStrategies;
use Slothsoft\Farah\Module\Executable\ResultBuilderStrategy\FileWriterResultBuilder;
use Slothsoft\FinalFantasy\RomOutputCache;

/** @internal */
final class MenuCursorBuilder implements ExecutableBuilderStrategyInterface {
    public function buildExecutableStrategies(AssetInterface $context, FarahUrlArguments $args, AssetArgumentsInterface $typedArgs): ExecutableStrategies {
        assert($typedArgs instanceof AssetArguments);
        $version = $typedArgs->get('version');
        $fileName = 'menu-cursor.png';
        try {
            $file = RomOutputCache::forConfiguredRom('i', $version)->get($fileName, static fn(string $path): string => GameData::fromFile($path)->getMenuCursor());
        } catch (InvalidArgumentException|RuntimeException $exception) {
            throw new HttpStatusException('Menu cursor are currently unavailable.', 503);
        }
        return new ExecutableStrategies(new FileWriterResultBuilder($file, $fileName));
    }
}
