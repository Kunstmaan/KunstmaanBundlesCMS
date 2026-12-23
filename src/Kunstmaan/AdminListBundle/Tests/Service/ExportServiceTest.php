<?php

namespace Kunstmaan\AdminListBundle\Tests\Service;

use Kunstmaan\AdminListBundle\AdminList\ExportableInterface;
use Kunstmaan\AdminListBundle\AdminList\Field;
use Kunstmaan\AdminListBundle\Service\ExportService;
use OpenSpout\Common\Exception\UnsupportedTypeException;
use OpenSpout\Reader\CSV\Reader as CSVReader;
use OpenSpout\Reader\ODS\Reader as ODSReader;
use OpenSpout\Reader\XLSX\Reader as XLSXReader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Translator;
use Twig\Environment;

class ExportServiceTest extends TestCase
{
    /**
     * @var ExportService
     */
    protected $object;

    protected function setUp(): void
    {
        $this->object = new ExportService($this->createMock(Environment::class), new Translator('nl'));
    }

    public function testGetSupportedExtensions()
    {
        $extensions = ExportService::getSupportedExtensions();
        $this->assertEquals(['Csv' => 'csv', 'Ods' => 'ods', 'Excel' => 'xlsx'], $extensions);
    }

    public function testGetDownloadableResponseReturnsStreamedResponseWithExcel()
    {
        /** @var ExportableInterface $adminList */
        $adminList = $this->createMock('Kunstmaan\AdminListBundle\AdminList\ExportableInterface');

        $response = $this->object->getDownloadableResponse($adminList, ExportService::XLSX);

        $this->assertInstanceOf('Symfony\Component\HttpFoundation\StreamedResponse', $response);
    }

    public function testGetDownloadableResponseReturnsStreamedResponseWithOds()
    {
        /** @var ExportableInterface $adminList */
        $adminList = $this->createMock('Kunstmaan\AdminListBundle\AdminList\ExportableInterface');

        $response = $this->object->getDownloadableResponse($adminList, ExportService::ODS);

        $this->assertInstanceOf('Symfony\Component\HttpFoundation\StreamedResponse', $response);
    }

    public function testGetDownloadableResponseReturnsStreamedResponseWithCsv()
    {
        /** @var ExportableInterface $adminList */
        $adminList = $this->createMock('Kunstmaan\AdminListBundle\AdminList\ExportableInterface');

        $response = $this->object->getDownloadableResponse($adminList, ExportService::CSV);

        $this->assertInstanceOf('Symfony\Component\HttpFoundation\StreamedResponse', $response);
    }

    public function getExportFormats(): array
    {
        return [
            'csv' => [ExportService::CSV, CSVReader::class],
            'xlsx' => [ExportService::XLSX, XLSXReader::class],
            'ods' => [ExportService::ODS, ODSReader::class],
        ];
    }

    /**
     * @runInSeparateProcess
     *
     * @dataProvider getExportFormats
     */
    public function testExportedContent(string $format, string $readerClass)
    {
        $adminList = $this->createMock(ExportableInterface::class);
        $adminList->method('getExportColumns')->willReturn([new Field('title', 'Title'), new Field('author', 'Author')]);
        $adminList->method('getIterator')->willReturn(new \ArrayIterator([
            [['title' => 'First page', 'author' => 'John']],
            [['title' => 'Second page', 'author' => 'Jane']],
        ]));
        $adminList->method('getStringValue')->willReturnCallback(static function (array $item, string $columnName): string {
            return $item[$columnName];
        });

        ob_start();
        $this->object->getDownloadableResponse($adminList, $format)->sendContent();
        $content = ob_get_clean();

        $file = tempnam(sys_get_temp_dir(), 'kuma-export');

        try {
            file_put_contents($file, $content);

            $reader = new $readerClass();
            $reader->open($file);
            $rows = [];
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $rows[] = $row->toArray();
                }
            }
            $reader->close();
        } finally {
            unlink($file);
        }

        $this->assertSame([['Title', 'Author'], ['First page', 'John'], ['Second page', 'Jane']], $rows);
    }

    public function testExportWithUnsupportedFormat()
    {
        $response = $this->object->getDownloadableResponse($this->createMock(ExportableInterface::class), 'pdf');

        $this->expectException(UnsupportedTypeException::class);

        $response->sendContent();
    }
}
