<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use Exception;
use Slothsoft\Farah\Exception\HttpStatusException;
use Slothsoft\Farah\FarahUrl\FarahUrlArguments;
use Slothsoft\Farah\Module\Asset\AssetInterface;
use Slothsoft\Farah\Module\Asset\ExecutableBuilderStrategy\ExecutableBuilderStrategyInterface;
use Slothsoft\Farah\Module\Executable\ExecutableStrategies;
use Slothsoft\Farah\Module\Executable\ResultBuilderStrategy\FileWriterResultBuilder;

/** Converts the configured ROM's class graphics to a transparent PNG on demand. */
final class ClassSpriteBuilder implements ExecutableBuilderStrategyInterface {
    public function buildExecutableStrategies(AssetInterface $context, FarahUrlArguments $args): ExecutableStrategies {
        $id = (int) $context->getUrlPath()->getName();
        $fileName = 'class-' . $id . '.png';
        try {
            $file = RomOutputCache::forConfiguredRom()->get($fileName, static fn(string $path): string => GameData::fromFile($path)->getClassSprite($id));
        } catch (Exception) {
            throw new HttpStatusException('Class graphics are currently unavailable.', 503);
        }
        return new ExecutableStrategies(new FileWriterResultBuilder($file, $fileName));
    }
}
