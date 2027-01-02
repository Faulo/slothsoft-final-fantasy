<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use Slothsoft\Core\IO\Sanitizer\SanitizerInterface;
use Slothsoft\Core\IO\Sanitizer\StringSanitizer;

/** @internal */
final class EditorParameters extends VersionParameters {
    /** @return array<string, SanitizerInterface> */
    protected function createValueSanitizers(): array {
        return parent::createValueSanitizers() + ['user' => new StringSanitizer(''), 'slot' => new StringSanitizer('')];
    }
}
