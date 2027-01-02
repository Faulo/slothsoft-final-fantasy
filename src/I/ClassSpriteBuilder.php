<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use Exception;
use Slothsoft\Farah\Exception\HttpStatusException;
use Slothsoft\Farah\FarahUrl\FarahUrlArguments;
use Slothsoft\Farah\Module\Asset\AssetArguments;
use Slothsoft\Farah\Module\Asset\AssetArgumentsInterface;
use Slothsoft\Farah\Module\Asset\AssetInterface;
use Slothsoft\Farah\Module\Asset\ExecutableBuilderStrategy\ExecutableBuilderStrategyInterface;
use Slothsoft\Farah\Module\Executable\ExecutableStrategies;
use Slothsoft\Farah\Module\Executable\ResultBuilderStrategy\FileWriterResultBuilder;
use Slothsoft\FinalFantasy\RomOutputCache;

/**
 * Converts the configured ROM's class graphics to a transparent PNG on demand.
 *
 * @internal
 */
final class ClassSpriteBuilder implements ExecutableBuilderStrategyInterface {
    public function buildExecutableStrategies(AssetInterface $context, FarahUrlArguments $args, AssetArgumentsInterface $typedArgs): ExecutableStrategies {
        assert($typedArgs instanceof AssetArguments);
        $version = $typedArgs->get('version');
        $id = (int) $context->getUrlPath()->getName();
        $fileName = 'class-' . $id . '.png';
        try {
            $file = RomOutputCache::forConfiguredRom('i', $version)->get($fileName, static fn(string $path): string => GameData::fromFile($path)->getClassSprite($id));
        } catch (Exception) {
            throw new HttpStatusException('Class graphics are currently unavailable.', 503);
        }
        return new ExecutableStrategies(new FileWriterResultBuilder($file, $fileName));
    }
}
