<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use DOMDocument;
use DOMElement;
use DOMException;
use InvalidArgumentException;
use RuntimeException;
use Slothsoft\Core\IO\FileInfoFactory;
use Slothsoft\Core\ServerEnvironment;
use Slothsoft\Farah\Exception\HttpDownloadAssetException;
use Slothsoft\Farah\FarahUrl\FarahUrlArguments;
use Slothsoft\Farah\Module\Asset\AssetArguments;
use Slothsoft\Farah\Module\Asset\AssetArgumentsInterface;
use Slothsoft\Farah\Module\Asset\AssetInterface;
use Slothsoft\Farah\Module\Asset\ExecutableBuilderStrategy\ExecutableBuilderStrategyInterface;
use Slothsoft\Farah\Module\Executable\ExecutableStrategies;
use Slothsoft\Farah\Module\Executable\ResultBuilderStrategy\FileWriterResultBuilder;
use Slothsoft\FinalFantasy\Configuration;
use Slothsoft\FinalFantasy\RomOutputCache;
use Slothsoft\FinalFantasy\SaveRepository;

/**
 * ROM-backed reference data and persistent private equipment editing.
 *
 * @internal
 */
final class PageDataBuilder implements ExecutableBuilderStrategyInterface {
    private const NS = GameData::XML_NAMESPACE;
    
    private const FILE_NAME = 'final-fantasy.xml';
    
    /** @throws DOMException */
    public function buildExecutableStrategies(AssetInterface $context, FarahUrlArguments $args, AssetArgumentsInterface $typedArgs): ExecutableStrategies {
        assert($typedArgs instanceof AssetArguments);
        $version = $typedArgs->get('version');
        $isEditor = (string) $context->getUrlPath() === '/i/api/editor';
        $document = new DOMDocument('1.0', 'UTF-8');
        $root = $document->createElementNS(self::NS, 'sf1:final-fantasy');
        $document->appendChild($root);
        if ($version !== null) {
            $root->setAttribute('rom-version', $version);
        }
        try {
            $path = Configuration::requireRomPath('i', $version);
        } catch (RuntimeException) {
            $path = null;
        }
        if ($path === null) {
            $this->appendText($root, 'unavailable', 'Game data is currently unavailable.');
        } else {
            try {
                $file = (new RomOutputCache('i', $path))->get(self::FILE_NAME, static function (string $romPath): string {
                    $xml = GameData::fromFile($romPath)->toDocument()->saveXML();
                    if ($xml === false) {
                        throw new RuntimeException('Could not serialize the game catalog.');
                    }
                    return $xml;
                });
                if (! $isEditor && $version === null) {
                    return new ExecutableStrategies(new FileWriterResultBuilder($file, self::FILE_NAME));
                }
                
                $catalog = new DOMDocument();
                if (! @$catalog->load($file->getPathname())) {
                    throw new RuntimeException('Could not load the game catalog.');
                }
                $document = $catalog;
                $root = $document->documentElement;
                assert($root instanceof DOMElement);
                if ($version !== null) {
                    $root->setAttribute('rom-version', $version);
                }
                if ($isEditor) {
                    $user = $_GET['user'] ?? $typedArgs->get('user');
                    if (! is_string($user)) {
                        throw new InvalidArgumentException('Invalid save user ID.');
                    }
                    $this->processEditor($root, new Catalog($document), $path, $user, $version);
                }
            } catch (HttpDownloadAssetException $exception) {
                throw $exception;
            } catch (InvalidArgumentException|RuntimeException $exception) {
                // Configuration failures must not expose the private source path.
                $this->appendText($root, 'unavailable', 'Game data is currently unavailable.');
                error_log('Final Fantasy: ' . $exception->getMessage());
            }
        }
        return new ExecutableStrategies(new FileWriterResultBuilder(FileInfoFactory::createFromDocument($document), self::FILE_NAME));
    }
    
    /** @throws DOMException */
    private function processEditor(DOMElement $root, EquipmentCatalog $catalog, string $romPath, string $user, ?string $version): void {
        $user = SaveRepository::userId($user);
        $root->setAttribute('user', $user);
        $directory = ServerEnvironment::getDataDirectory() . '/slothsoft/final-fantasy/i';
        if ($version !== null && $version !== Configuration::getDefaultRomVersion('i')) {
            $directory .= '/versions/' . hash('sha256', $version);
        }
        $repository = new SaveRepository($directory . '/users', Save::validate(...));
        $stored = $repository->load($user);
        $contents = $stored ?? Save::newGame(GameData::fromFile($romPath));
        $save = new Save($contents);
        $preview = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['ff-action'] ?? '') === 'preview';
        try {
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
                $action = $_POST['ff-action'] ?? '';
                // Retain support for the original stateless form on first submission.
                if ($action === 'upload' || (! $preview && $stored === null && isset($_POST['ff-source']))) {
                    $candidate = $this->readPostedSave();
                    $save = new Save($candidate);
                    $contents = $candidate;
                }
                if ($action === 'download' || $action === 'save' || $preview) {
                    $contents = $save->withEquipment($this->readEquipment($_POST['equipment'] ?? null), $catalog);
                    if (! $preview) {
                        $repository->store($user, $contents);
                    }
                    if ($action === 'download') {
                        throw new HttpDownloadAssetException(new ExecutableStrategies(new FileWriterResultBuilder(FileInfoFactory::createFromString($contents), 'Final Fantasy (USA)-edited.sav')));
                    }
                    $save = new Save($contents);
                } elseif ($action !== 'upload') {
                    throw new InvalidArgumentException('Unknown editor action.');
                }
            }
            if (! $preview && ($stored === null || (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['ff-action'] ?? '') === 'upload'))) {
                $repository->store($user, $contents);
            }
        } catch (InvalidArgumentException $exception) {
            $this->appendText($root, 'error', $exception->getMessage());
        }
        $this->appendSave($root, $save, $contents, $repository->getModifiedTime($user));
    }
    
    private function readPostedSave(): string {
        $action = $_POST['ff-action'] ?? '';
        if ($action === 'upload') {
            $upload = $_FILES['ff-save'] ?? [];
            if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || ($upload['size'] ?? 0) !== 8192) {
                throw new InvalidArgumentException('Choose an 8 KiB NES battery save (.sav), not an emulator save state.');
            }
            $file = FileInfoFactory::createFromUpload($upload['tmp_name']);
            $contents = file_get_contents((string) $file);
            if ($contents === false) {
                throw new InvalidArgumentException('The save could not be read.');
            }
            return $contents;
        }
        if ($action === 'download') {
            $encoded = $_POST['ff-source'] ?? '';
            if (! is_string($encoded) || strlen($encoded) > 10924) {
                throw new InvalidArgumentException('The save data is invalid. Please load your save again.');
            }
            $contents = base64_decode($encoded, true);
            if ($contents === false) {
                throw new InvalidArgumentException('The save data is invalid. Please load your save again.');
            }
            return $contents;
        }
        throw new InvalidArgumentException('Choose a save to begin.');
    }
    
    /** @param mixed $input
     * @return array<int, array<string, array<int, array{id: int, equipped: bool}>>>
     */
    private function readEquipment(mixed $input): array {
        if (! is_array($input) || count($input) !== 4) {
            throw new InvalidArgumentException('The equipment form is incomplete.');
        }
        $result = [];
        for ($character = 0; $character < 4; $character++) {
            foreach (['weapons', 'armor'] as $kind) {
                for ($slot = 0; $slot < 4; $slot++) {
                    $value = $input[$character][$kind][$slot] ?? null;
                    if (! is_array($value) || ! isset($value['id']) || ! is_string($value['id']) || ! preg_match('/^(?:[0-9]|[1-3][0-9]|40)$/D', $value['id'])) {
                        throw new InvalidArgumentException('Select an item for every equipment slot.');
                    }
                    if (isset($value['equipped']) && $value['equipped'] !== '1') {
                        throw new InvalidArgumentException('Invalid equipped flag.');
                    }
                    $result[$character][$kind][$slot] = ['id' => (int) $value['id'], 'equipped' => isset($value['equipped'])];
                }
            }
        }
        return $result;
    }
    
    /** @throws DOMException */
    private function appendSave(DOMElement $root, Save $save, string $contents, ?int $modified): void {
        $editor = $this->appendText($root, 'editor', '');
        $editor->setAttribute('source', base64_encode($contents));
        $editor->setAttribute('size', (string) strlen($contents));
        if ($modified !== null) {
            $editor->setAttribute('modified', gmdate('Y-m-d\TH:i:s\Z', $modified));
        }
        foreach ($save->getCharacters() as $character) {
            $node = $this->appendText($editor, 'character', '');
            foreach (['index', 'name', 'class'] as $key) {
                $node->setAttribute($key, (string) $character[$key]);
            }
            $stats = $this->appendText($node, 'stats', '');
            foreach ($character['stats'] as $key => $value) {
                $stats->setAttribute($key, (string) $value);
            }
            foreach (['weapons', 'armor'] as $kind) {
                $group = $this->appendText($node, $kind, '');
                foreach ($character[$kind] as $index => $item) {
                    $slot = $this->appendText($group, 'slot', '');
                    $slot->setAttribute('index', (string) $index);
                    $slot->setAttribute('id', (string) $item['id']);
                    $slot->setAttribute('equipped', $item['equipped']
                        ? '1'
                        : '0');
                }
            }
        }
    }
    
    /** @throws DOMException */
    private function appendText(DOMElement $parent, string $name, string $text): DOMElement {
        $document = $parent->ownerDocument;
        assert($document instanceof DOMDocument);
        $element = $document->createElementNS(self::NS, 'sf1:' . $name);
        $element->appendChild($document->createTextNode($text));
        $parent->appendChild($element);
        return $element;
    }
}
