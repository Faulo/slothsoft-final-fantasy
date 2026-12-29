<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use Closure;
use Slothsoft\FinalFantasy\SaveRepository as SharedSaveRepository;

/**
 * @deprecated 2.3.0 Use \Slothsoft\FinalFantasy\SaveRepository with Save::validate(...).
 */
final class SaveRepository {
    private SharedSaveRepository $repository;
    
    /** @param (Closure(string): void)|null $validator Defaults to Final Fantasy I saves. */
    public function __construct(string $directory, ?Closure $validator = null) {
        $this->repository = new SharedSaveRepository($directory, $validator ?? Save::validate(...));
    }
    
    public static function userId(string $user): string {
        return SharedSaveRepository::userId($user);
    }
    
    public function load(string $user): ?string {
        return $this->repository->load($user);
    }
    
    public function getModifiedTime(string $user): ?int {
        return $this->repository->getModifiedTime($user);
    }
    
    public function store(string $user, string $contents): void {
        $this->repository->store($user, $contents);
    }
}
