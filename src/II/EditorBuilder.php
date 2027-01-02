<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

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
use Slothsoft\FinalFantasy\SaveRepository;
use Slothsoft\FinalFantasy\XmlElements;
use SplFileInfo;

/** @internal */
final class EditorBuilder implements ExecutableBuilderStrategyInterface {
    /** @throws DOMException */
    public function buildExecutableStrategies(AssetInterface $context, FarahUrlArguments $args, AssetArgumentsInterface $typedArgs): ExecutableStrategies {
        assert($typedArgs instanceof AssetArguments);
        $requested = $typedArgs->get('version');
        $version = $requested ?? '';
        try {
            $catalog = new Catalog(new SplFileInfo(Configuration::requireRomPath('ii', $requested)), $version);
            $document = $catalog->toDocument();
        } catch (InvalidArgumentException|RuntimeException) {
            $document = Catalog::createDocument($version);
            $document->documentElement?->appendChild($document->createElementNS(Catalog::XML_NAMESPACE, 'sf2:unavailable', 'Game data is currently unavailable.'));
            return self::xml($document);
        }
        $root = $document->documentElement;
        assert($root instanceof DOMElement);
        $editor = XmlElements::append($root, 'editor');
        try {
            $user = $_GET['user'] ?? $typedArgs->get('user');
            if (! is_string($user)) {
                throw new InvalidArgumentException('Invalid save user ID.');
            }
            $user = SaveRepository::userId($user);
            $editor->setAttribute('user', $user);
            $repository = new SaveRepository(
                ServerEnvironment::getDataDirectory() . '/slothsoft/final-fantasy/ii/versions/' . hash('sha256', $version) . '/users',
                Save::validate(...),
            );
            $this->process($catalog, $document, $editor, $repository, $user, $typedArgs->get('slot'));
        } catch (InvalidArgumentException $exception) {
            XmlElements::append($editor, 'error')->textContent = $exception->getMessage();
        } catch (RuntimeException $exception) {
            if ($exception instanceof HttpDownloadAssetException) {
                throw $exception;
            }
            XmlElements::append($editor, 'error')->textContent = 'The saved game is currently unavailable.';
        }
        return self::xml($document);
    }
    
    /**
     * @throws DOMException
     * @throws HttpDownloadAssetException
     */
    private function process(Catalog $catalog, DOMDocument $document, DOMElement $editor, SaveRepository $repository, string $user, string $requestedSlot): void {
        $contents = $repository->load($user);
        $save = $contents === null
            ? null
            : new Save($contents);
        $selected = $_GET['slot'] ?? $requestedSlot;
        try {
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
                $action = $_POST['ff-action'] ?? '';
                if ($action === 'upload') {
                    $contents = self::upload();
                    $save = new Save($contents);
                    $repository->store($user, $contents);
                } elseif ($save !== null && in_array($action, ['preview', 'save', 'download'], true)) {
                    $selected = $_POST['ff-slot'] ?? '';
                    $slot = self::slotChoice($selected, $save);
                    $edits = $_POST['edit'] ?? [];
                    if (! is_array($edits)) {
                        throw new InvalidArgumentException('Invalid save fields.');
                    }
                    $contents = $save->withChanges($slot, $edits, self::itemKinds($document));
                    if ($action !== 'preview') {
                        $repository->store($user, $contents);
                    }
                    if ($action === 'download') {
                        throw new HttpDownloadAssetException(new ExecutableStrategies(
                            new FileWriterResultBuilder(FileInfoFactory::createFromString($contents), 'Final Fantasy II-edited.sav')
                        ));
                    }
                    $save = new Save($contents);
                } else {
                    throw new InvalidArgumentException('Upload a battery save before editing a slot.');
                }
            }
        } catch (InvalidArgumentException $exception) {
            XmlElements::append($editor, 'error')->textContent = $exception->getMessage();
        }
        if ($save === null) {
            return;
        }
        try {
            $slot = self::slotChoice($selected, $save);
        } catch (InvalidArgumentException $exception) {
            XmlElements::append($editor, 'error')->textContent = $exception->getMessage();
            $slot = $save->validSlots()[0];
        }
        self::appendSave($editor, $catalog, $save, $slot, $repository->getModifiedTime($user));
    }
    
    private static function upload(): string {
        $upload = $_FILES['ff-save'] ?? null;
        if (! is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || ($upload['size'] ?? 0) !== Save::SIZE || ! is_string($upload['tmp_name'] ?? null)) {
            throw new InvalidArgumentException('Choose an 8 KiB NES battery save (.sav).');
        }
        $file = FileInfoFactory::createFromUpload($upload['tmp_name']);
        $contents = file_get_contents((string) $file);
        if ($contents === false) {
            throw new InvalidArgumentException('The save could not be read.');
        }
        return $contents;
    }
    
    private static function slotChoice(mixed $selected, Save $save): int {
        $slots = $save->validSlots();
        if ($selected === '') {
            return $slots[0];
        }
        if (! is_string($selected) || ! preg_match('/^[1-4]$/D', $selected) || ! in_array((int) $selected, $slots, true)) {
            throw new InvalidArgumentException('Choose a valid Final Fantasy II save slot.');
        }
        return (int) $selected;
    }
    
    /** @return array<int, string> */
    private static function itemKinds(DOMDocument $document): array {
        $items = [];
        foreach (['item', 'weapon', 'shield', 'piece', 'spell'] as $element) {
            foreach ($document->getElementsByTagNameNS(Catalog::XML_NAMESPACE, $element) as $node) {
                if ($node->getAttribute('kind') === 'unarmed') {
                    continue;
                }
                $id = (int) $node->getAttribute($element === 'spell'
                    ? 'tome-id'
                    : 'id');
                $items[$id] = match ($element) {
                    'weapon', 'shield' => $element,
                    'spell' => 'tome',
                    default => $node->getAttribute('kind'),
                };
            }
        }
        return $items;
    }
    
    /** @throws DOMException */
    private static function appendSave(DOMElement $editor, Catalog $catalog, Save $save, int $slot, ?int $modified): void {
        $editor->setAttribute('slot', (string) $slot);
        $editor->setAttribute('size', (string) Save::SIZE);
        if ($modified !== null) {
            $editor->setAttribute('modified', gmdate('Y-m-d\TH:i:s\Z', $modified));
        }
        foreach ($save->validSlots() as $valid) {
            $leader = $save->read($valid)['characters'][0];
            XmlElements::append($editor, 'slot', ['id' => $valid, 'leader' => $catalog->decodeSaveName($leader['name'])]);
        }
        $data = $save->read($slot);
        $editor->setAttribute('gil', (string) $data['gil']);
        foreach ($data['characters'] as $character) {
            $node = XmlElements::append($editor, 'character', [
                'index' => $character['index'], 'id' => $character['id'], 'active' => (int) $character['active'],
                'name' => $catalog->decodeSaveName($character['name']),
            ]);
            XmlElements::append($node, 'stats', $character['stats']);
            foreach ($character['equipment'] as $name => $id) {
                XmlElements::append($node, 'equipment', ['slot' => $name, 'id' => $id]);
            }
            foreach ($character['skills'] as $name => $values) {
                XmlElements::append($node, 'skill', ['name' => $name] + $values);
            }
            foreach ($character['spells'] as $index => $values) {
                XmlElements::append($node, 'spell-slot', ['index' => $index] + $values);
            }
        }
        $inventory = XmlElements::append($editor, 'inventory');
        foreach ($data['inventory'] as $index => $id) {
            XmlElements::append($inventory, 'slot', ['index' => $index, 'id' => $id]);
        }
    }
    
    private static function xml(DOMDocument $document): ExecutableStrategies {
        return new ExecutableStrategies(new FileWriterResultBuilder(FileInfoFactory::createFromDocument($document), 'final-fantasy-ii-editor.xml'));
    }
}
