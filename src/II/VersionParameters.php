<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use Slothsoft\Core\IO\Sanitizer\StringSanitizer;
use Slothsoft\Farah\Exception\HttpStatusException;
use Slothsoft\Farah\FarahUrl\FarahUrlArguments;
use Slothsoft\Farah\Module\Asset\ParameterFilterStrategy\AbstractMapParameterFilter;
use Slothsoft\FinalFantasy\Configuration;

class VersionParameters extends AbstractMapParameterFilter {
    /** @return array<string, StringSanitizer> */
    protected function createValueSanitizers(): array {
        return ['version' => new StringSanitizer()];
    }
    
    public static function resolve(FarahUrlArguments $args): ?string {
        $version = $args->get('version');
        if ($version === null || $version === '') {
            return Configuration::getDefaultRomVersion();
        }
        if (! is_string($version) || ! Configuration::isValidRomVersion($version)) {
            throw new HttpStatusException('Invalid Final Fantasy II ROM alias.', 400);
        }
        return $version;
    }
}
