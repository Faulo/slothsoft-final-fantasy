<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use Slothsoft\Core\IO\Sanitizer\StringSanitizer;
use Slothsoft\FinalFantasy\VersionParameters;

/** @internal */
final class MapParameters extends VersionParameters {
    /** @return array<string, StringSanitizer> */
    protected function createValueSanitizers(): array {
        return parent::createValueSanitizers() + ['map' => new StringSanitizer('world')];
    }
}

