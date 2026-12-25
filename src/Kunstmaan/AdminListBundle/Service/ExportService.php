<?php

namespace Kunstmaan\AdminListBundle\Service;

use Kunstmaan\AdminListBundle\AdminList\ExportableInterface;
use Kunstmaan\AdminListBundle\AdminList\Field;
use Kunstmaan\AdminListBundle\Exception\ExportException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Exception\UnsupportedTypeException;
use OpenSpout\Writer\CSV\Writer as CSVWriter;
use OpenSpout\Writer\ODS\Writer as ODSWriter;
use OpenSpout\Writer\WriterInterface;
use OpenSpout\Writer\XLSX\Writer as XLSXWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

class ExportService
{
    public const CSV = 'csv';
    public const XLSX = 'xlsx';
    public const ODS = 'ods';
    public const SUPPORTED_EXTENSIONS = [
        'Csv' => self::CSV,
        'Ods' => self::ODS,
        'Excel' => self::XLSX,
    ];

    /**
     * @return array
     */
    public static function getSupportedExtensions()
    {
        return self::SUPPORTED_EXTENSIONS;
    }

    /** @var Environment */
    private $twig;

    /** @var TranslatorInterface */
    private $translator;

    public function __construct(Environment $twig, TranslatorInterface $translator)
    {
        $this->twig = $twig;
        $this->translator = $translator;
    }

    /**
     * @param string $format
     *
     * @return StreamedResponse
     *
     * @throws ExportException
     */
    public function getDownloadableResponse(ExportableInterface $adminList, $format)
    {
        return $this->streamOutput($adminList, $format);
    }

    /**
     * @param string $format
     *
     * @return StreamedResponse
     *
     * @throws ExportException
     */
    protected function streamOutput(ExportableInterface $adminList, $format)
    {
        $response = new StreamedResponse();
        $response->setCallback(function () use ($adminList, $format) {
            $name = 'export.' . $format;
            $writer = $this->createWriter($format);
            $writer->openToBrowser($name);

            $row = [];
            /** @var Field $column */
            foreach ($adminList->getExportColumns() as $column) {
                $row[] = $this->translator->trans($column->getHeader(), [], null, 'en');
            }
            $writer->addRow(Row::fromValues($row));

            $iterator = $adminList->getIterator();
            foreach ($iterator as $item) {
                if (\is_array($item) && \array_key_exists(0, $item)) {
                    $itemObject = $item[0];
                } else {
                    $itemObject = $item;
                }

                $row = [];
                /** @var Field $column */
                foreach ($adminList->getExportColumns() as $column) {
                    $columnName = $column->getName();
                    $itemHelper = $itemObject;
                    if ($column->hasAlias()) {
                        $itemHelper = $column->getAliasObj($itemObject);
                        $columnName = $column->getColumnName($columnName);
                    }
                    $data = $adminList->getStringValue($itemHelper, $columnName);
                    if (null !== $column->getTemplate()) {
                        if (!$this->twig->getLoader()->exists($column->getTemplate())) {
                            throw new ExportException('No export template defined for ' . \get_class($data), $data);
                        }

                        $data = $this->twig->render($column->getTemplate(), ['object' => $data]);
                    }

                    $row[] = $data;
                }
                $writer->addRow(Row::fromValues($row));
            }

            $writer->close();
        });

        return $response;
    }

    private function createWriter(string $format): WriterInterface
    {
        return match (strtolower($format)) {
            self::CSV => new CSVWriter(),
            self::XLSX => new XLSXWriter(),
            self::ODS => new ODSWriter(),
            default => throw new UnsupportedTypeException(sprintf('No writers supporting the given type: "%s"', $format)),
        };
    }
}
