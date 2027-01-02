<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy;

use Slothsoft\Core\IO\Sanitizer\SanitizerInterface;
use Slothsoft\Farah\Exception\HttpStatusException;

/** @internal */
final readonly class RomVersionSanitizer implements SanitizerInterface {
    public function __construct(private string $game) {
    }
    
    public function apply(mixed $value): ?string {
        if (! is_string($value) || $value === '') {
            return $this->getDefault();
        }
        if (! Configuration::isValidRomVersion($value)) {
            throw new HttpStatusException('Invalid Final Fantasy ROM alias.', 400);
        }
        return $value;
    }
    
    public function getDefault(): ?string {
        return Configuration::getDefaultRomVersion($this->game);
    }
}
