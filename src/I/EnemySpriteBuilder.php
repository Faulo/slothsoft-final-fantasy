<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use Exception;
use Slothsoft\Core\IO\FileInfoFactory;
use Slothsoft\Farah\Exception\HttpStatusException;
use Slothsoft\Farah\FarahUrl\FarahUrlArguments;
use Slothsoft\Farah\Module\Asset\AssetInterface;
use Slothsoft\Farah\Module\Asset\ExecutableBuilderStrategy\ExecutableBuilderStrategyInterface;
use Slothsoft\Farah\Module\Executable\ExecutableStrategies;
use Slothsoft\Farah\Module\Executable\ResultBuilderStrategy\FileWriterResultBuilder;
use Slothsoft\FinalFantasy\Configuration;

final class EnemySpriteBuilder implements ExecutableBuilderStrategyInterface {
    public function buildExecutableStrategies(AssetInterface $context, FarahUrlArguments $args): ExecutableStrategies {
        $name = $context->getUrlPath()->getName();
        $id = $name === 'enemy' ? (string) $args->get('enemy', '0') : $name;
        if (! EnemySpriteParameters::isValidId($id)) {
            throw new HttpStatusException('Choose an enemy ID from 0 to 127.', 400);
        }
        $path = Configuration::getRomPath('i');
        if ($path === null || ! is_file($path) || ! is_readable($path)) {
            throw new HttpStatusException('Enemy graphics are currently unavailable.', 503);
        }
        try {
            $png = EnemyGraphics::fromFile($path)->getSprite((int) $id);
        } catch (Exception) {
            throw new HttpStatusException('Enemy graphics are currently unavailable.', 503);
        }
        return new ExecutableStrategies(new FileWriterResultBuilder(FileInfoFactory::createFromString($png), 'enemy-' . $id . '.png'));
    }
}
