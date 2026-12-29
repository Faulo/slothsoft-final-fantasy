<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy;

use Slothsoft\Core\IO\Sanitizer\StringSanitizer;
use Slothsoft\Farah\Exception\HttpStatusException;
use Slothsoft\Farah\FarahUrl\FarahUrlArguments;
use Slothsoft\Farah\Module\Asset\ParameterFilterStrategy\AbstractMapParameterFilter;

/** @internal */
class VersionParameters extends AbstractMapParameterFilter {
    protected const GAME = 'i';
    
    /** @return array<string, StringSanitizer> */
    protected function createValueSanitizers(): array {
        return ['version' => new StringSanitizer()];
    }
    
    public static function resolve(FarahUrlArguments $args): ?string {
        $version = $args->get('version');
        if ($version === null || $version === '') {
            return Configuration::getDefaultRomVersion(static::GAME);
        }
        if (! is_string($version) || ! Configuration::isValidRomVersion($version)) {
            throw new HttpStatusException('Invalid Final Fantasy ROM alias.', 400);
        }
        return $version;
    }
}
