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
final class MenuFontBuilder implements ExecutableBuilderStrategyInterface {
    public function buildExecutableStrategies(AssetInterface $context, FarahUrlArguments $args, AssetArgumentsInterface $typedArgs): ExecutableStrategies {
        assert($typedArgs instanceof AssetArguments);
        $version = $typedArgs->get('version');
        // The font name contains the alias, so aliases of one ROM need separate cache entries.
        [$cacheName, $fileName] = $version === null
            ? ['final-fantasy-i.ttf', 'final-fantasy-i.ttf']
            : ['final-fantasy-i-' . hash('sha256', $version) . '.ttf', 'final-fantasy-i-' . rawurlencode($version) . '.ttf'];
        try {
            $file = RomOutputCache::forConfiguredRom('i', $version)->get($cacheName, static fn(string $path): string => GameData::fromFile($path)->getMenuFont($version));
        } catch (InvalidArgumentException|RuntimeException) {
            throw new HttpStatusException('The menu font is currently unavailable.', 503);
        }
        return new ExecutableStrategies(new FileWriterResultBuilder($file, $fileName));
    }
}
