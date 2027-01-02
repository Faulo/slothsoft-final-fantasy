<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy;

use Slothsoft\Core\IO\Sanitizer\SanitizerInterface;
use Slothsoft\Farah\Module\Asset\ParameterFilterStrategy\AbstractMapParameterFilter;

/** @internal */
class VersionParameters extends AbstractMapParameterFilter {
    protected const GAME = 'i';
    
    /** @return array<string, SanitizerInterface> */
    protected function createValueSanitizers(): array {
        return ['version' => new RomVersionSanitizer(static::GAME)];
    }
}
