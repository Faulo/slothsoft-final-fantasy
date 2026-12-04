<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use InvalidArgumentException;
use RuntimeException;
use Slothsoft\Farah\Exception\HttpStatusException;
use Slothsoft\Farah\FarahUrl\FarahUrlArguments;
use Slothsoft\Farah\Module\Asset\AssetInterface;
use Slothsoft\Farah\Module\Asset\ExecutableBuilderStrategy\ExecutableBuilderStrategyInterface;
use Slothsoft\Farah\Module\Executable\ExecutableStrategies;
use Slothsoft\Farah\Module\Executable\ResultBuilderStrategy\FileWriterResultBuilder;

final class MenuFontBuilder implements ExecutableBuilderStrategyInterface {
    public function buildExecutableStrategies(AssetInterface $context, FarahUrlArguments $args): ExecutableStrategies {
        $fileName = 'final-fantasy-i.ttf';
        try {
            $file = RomOutputCache::forConfiguredRom()->get($fileName, static fn(string $path): string => GameData::fromFile($path)->getMenuFont());
        } catch (InvalidArgumentException|RuntimeException) {
            throw new HttpStatusException('The menu font is currently unavailable.', 503);
        }
        return new ExecutableStrategies(new FileWriterResultBuilder($file, $fileName));
    }
}
