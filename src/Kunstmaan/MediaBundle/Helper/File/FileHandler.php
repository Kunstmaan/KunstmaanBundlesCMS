<?php

namespace Kunstmaan\MediaBundle\Helper\File;

use Gaufrette\Filesystem;
use Kunstmaan\MediaBundle\Entity\Media;
use Kunstmaan\MediaBundle\Form\File\FileType;
use Kunstmaan\MediaBundle\Helper\Media\AbstractMediaHandler;
use Kunstmaan\UtilitiesBundle\Helper\SlugifierInterface;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Mime\MimeTypesInterface;

/**
 * FileHandler
 */
class FileHandler extends AbstractMediaHandler
{
    /**
     * @var string
     */
    public const TYPE = 'file';

    /**
     * @var string
     */
    public $mediaPath;

    /**
     * @var Filesystem
     */
    public $fileSystem;

    /** @var MimeTypesInterface */
    private $mimeTypes;

    /**
     * Files with a blacklisted extension will be converted to txt
     *
     * @var array
     */
    private $blacklistedExtensions = [];

    /**
     * When not empty this acts as a strict allow list, files with an extension that is not in this
     * list will be converted to txt.
     *
     * @var array
     */
    private $allowedExtensions = [];

    /**
     * @var SlugifierInterface
     */
    private $slugifier;

    /**
     * @param int $priority
     */
    public function __construct($priority, MimeTypesInterface $mimeTypes)
    {
        parent::__construct($priority);

        $this->mimeTypes = $mimeTypes;
    }

    public function setSlugifier(SlugifierInterface $slugifier)
    {
        $this->slugifier = $slugifier;
    }

    /**
     * Inject the blacklisted
     */
    public function setBlacklistedExtensions(array $blacklistedExtensions)
    {
        $this->blacklistedExtensions = $blacklistedExtensions;
    }

    /**
     * Inject the allowed extensions, when empty only the blacklist is applied.
     */
    public function setAllowedExtensions(array $allowedExtensions)
    {
        $this->allowedExtensions = $allowedExtensions;
    }

    /**
     * Inject the path used in media urls.
     *
     * @param string $mediaPath
     */
    public function setMediaPath($mediaPath)
    {
        $this->mediaPath = $mediaPath;
    }

    public function setFileSystem(Filesystem $fileSystem)
    {
        $this->fileSystem = $fileSystem;
    }

    /**
     * @return string
     */
    public function getName()
    {
        return 'File Handler';
    }

    /**
     * @return string
     */
    public function getType()
    {
        return FileHandler::TYPE;
    }

    /**
     * @return string
     */
    public function getFormType()
    {
        return FileType::class;
    }

    /**
     * @return bool
     */
    public function canHandle($object)
    {
        if ($object instanceof File) {
            return true;
        }

        if (!$object instanceof Media) {
            return false;
        }

        if ($object->getLocation() === 'local') {
            return true;
        }

        if ($object->getContent() !== null && is_file($object->getContent())) {
            return true;
        }

        return false;
    }

    /**
     * @return FileHelper
     */
    public function getFormHelper(Media $media)
    {
        return new FileHelper($media, $this->mediaPath);
    }

    /**
     * @throws \RuntimeException when the file does not exist
     */
    public function prepareMedia(Media $media)
    {
        if (null === $media->getUuid()) {
            $uuid = uniqid();
            $media->setUuid($uuid);
        }

        $content = $media->getContent();
        if (empty($content)) {
            return;
        }

        if (!$content instanceof File) {
            if (!is_file($content)) {
                throw new \RuntimeException('Invalid file');
            }

            $file = new File($content);
            $media->setContent($file);
        }

        $contentType = $this->mimeTypes->guessMimeType($content->getPathname());
        if ($content instanceof UploadedFile) {
            $pathInfo = pathinfo($content->getClientOriginalName());

            if (!\array_key_exists('extension', $pathInfo)) {
                $pathInfo['extension'] = $this->mimeTypes->getExtensions($contentType)[0] ?? '';
            }

            $media->setOriginalFilename($this->slugifier->slugify($pathInfo['filename']) . '.' . $pathInfo['extension']);
            $name = $media->getName();

            if (empty($name)) {
                $media->setName($media->getOriginalFilename());
            }
        }

        $media->setContentType($contentType);
        $media->setFileSize(filesize($media->getContent()));
        $media->setUrl($this->mediaPath . $this->getFilePath($media));
        $media->setLocation('local');
    }

    public function removeMedia(Media $media)
    {
        $adapter = $this->fileSystem->getAdapter();

        // Remove the file from filesystem
        $fileKey = $this->getFilePath($media);
        if ($adapter->exists($fileKey)) {
            $adapter->delete($fileKey);
        }

        // Remove the files containing folder if there's nothing left.
        $folderPath = $this->getFileFolderPath($media);
        if ('' !== $folderPath && $adapter->isDirectory($folderPath)) {
            $remainingKeys = array_filter($adapter->keys(), static function ($key) use ($folderPath) {
                return str_starts_with($key, $folderPath);
            });

            if ([] === $remainingKeys) {
                $adapter->delete($folderPath);
            }
        }

        $media->setRemovedFromFileSystem(true);
    }

    public function updateMedia(Media $media)
    {
        $this->saveMedia($media);
    }

    public function saveMedia(Media $media)
    {
        if (!$media->getContent() instanceof File) {
            return;
        }

        $originalFile = $this->getOriginalFile($media);
        $originalFile->setContent(file_get_contents($media->getContent()->getRealPath()), [
            'contentType' => $media->getContentType(),
        ]);
    }

    /**
     * @return \Gaufrette\File
     */
    public function getOriginalFile(Media $media)
    {
        return $this->fileSystem->get($this->getFilePath($media), true);
    }

    /**
     * @return Media
     */
    public function createNew($data)
    {
        if ($data instanceof File) {
            /** @var File $data */
            $media = new Media();
            if (method_exists($data, 'getClientOriginalName')) {
                $media->setOriginalFilename($data->getClientOriginalName());
            } else {
                $media->setOriginalFilename($data->getFilename());
            }
            $media->setContent($data);

            $contentType = $this->mimeTypes->guessMimeType($media->getContent()->getPathname());
            $media->setContentType($contentType);

            return $media;
        }

        return null;
    }

    public function getShowTemplate(Media $media)
    {
        return '@KunstmaanMedia/Media/File/show.html.twig';
    }

    /**
     * @return array
     */
    public function getAddFolderActions()
    {
        return [
            FileHandler::TYPE => [
                'type' => FileHandler::TYPE,
                'name' => 'media.file.add',
            ],
        ];
    }

    /**
     * Returns the sanitised file name a media file is stored under, derived from its original filename.
     */
    public function getFileName(Media $media): string
    {
        return basename($this->getFilePath($media));
    }

    private function getFilePath(Media $media): string
    {
        $filename = $media->getOriginalFilename();
        $filename = str_replace(['/', '\\', '%'], '', $filename);

        $parts = pathinfo($filename);
        $basename = $this->slugifier->slugify($parts['filename']);

        if (!\array_key_exists('extension', $parts)) {
            return sprintf('%s/%s', $media->getUuid(), $basename);
        }

        // Normalise the extension before checking it. The file is always stored with a lowercased
        // extension, so checking the extension as-is would let "shell.pHp" through the blacklist
        // and still write it to disk as "shell.php".
        $extension = strtolower($parts['extension']);

        if (!$this->isAllowedExtension($extension)) {
            $extension = 'txt';
        }

        return sprintf(
            '%s/%s.%s',
            $media->getUuid(),
            $basename,
            $extension
        );
    }

    /**
     * @param string $extension A lowercased file extension
     */
    private function isAllowedExtension(string $extension): bool
    {
        // The blacklist is applied even when an allow list is configured, so a project can never
        // accidentally re-enable an executable extension through the allow list.
        if (\in_array($extension, array_map('strtolower', $this->blacklistedExtensions), true)) {
            return false;
        }

        if ([] === $this->allowedExtensions) {
            return true;
        }

        return \in_array($extension, array_map('strtolower', $this->allowedExtensions), true);
    }

    private function getFileFolderPath(Media $media): string
    {
        $uuid = (string) $media->getUuid();

        return '' === $uuid ? '' : $uuid . '/';
    }
}
