<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy;

use Slothsoft\Farah\Module\Module;

if ($path = getenv('FF1_ROM_PATH')) {
    Configuration::setRomPath('i', $path);
}

Module::registerWithXmlManifestAndDefaultAssets('slothsoft@final-fantasy', dirname(__DIR__) . '/assets');
