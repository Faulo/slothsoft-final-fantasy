<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use Slothsoft\Core\IO\Sanitizer\SanitizerInterface;
use Slothsoft\Core\IO\Sanitizer\StringSanitizer;
use Slothsoft\FinalFantasy\VersionParameters;

/** @internal */
final class MapParameters extends VersionParameters {
    /** @return array<string, SanitizerInterface> */
    protected function createValueSanitizers(): array {
        return parent::createValueSanitizers() + ['map' => new StringSanitizer('world')];
    }
}

