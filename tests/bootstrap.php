<?php
declare(strict_types = 1);

use Slothsoft\FinalFantasy\Configuration;

require dirname(__DIR__) . '/vendor/autoload.php';

$path = getenv('FINAL_FANTASY_I_ROM') ?: dirname(__DIR__) . '/test-files/ff1-us.zip';
if (! is_file($path) || ! is_readable($path)) {
    throw new RuntimeException('The FF I test ROM is missing or unreadable. Restore test-files/ff1-us.zip or set FINAL_FANTASY_I_ROM.');
}
Configuration::setRomPath('i', $path);

foreach (['NeoDemiforce' => 'ff2-demiforce.zip', 'ChaosRush' => 'ff2-chaosrush.zip'] as $version => $fixture) {
    Configuration::setRomPath('ii', dirname(__DIR__) . '/test-files/' . $fixture, $version);
}
Configuration::setDefaultRomVersion('NeoDemiforce');
