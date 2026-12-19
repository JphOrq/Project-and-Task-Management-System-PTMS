<?php

use App\Libraries\SupportingDocuments;
use CodeIgniter\HTTP\Files\UploadedFile;
use PHPUnit\Framework\TestCase;

final class SupportingDocumentsTest extends TestCase
{
    private const PDF = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF\n";
    private array $paths = [];

    protected function tearDown(): void
    {
        foreach ($this->paths as $path) {
            unlink($path);
        }
    }

    public function testDocumentsAreOptionalButIncompleteUploadsFail(): void
    {
        self::assertNull(SupportingDocuments::validate([]));
        self::assertNull(SupportingDocuments::validate([new UploadedFile('', '', '', 0, UPLOAD_ERR_NO_FILE)]));
        self::assertNotNull(SupportingDocuments::validate([new UploadedFile('', 'a.pdf', '', 0, UPLOAD_ERR_PARTIAL)]));
        self::assertNotNull(SupportingDocuments::validate([$this->upload('empty.pdf', '')]));
    }

    public function testFileCountAndSizeBoundaries(): void
    {
        $pdf = $this->upload('notes.PDF', self::PDF);
        self::assertNull(SupportingDocuments::validate(array_fill(0, 5, $pdf)));
        self::assertNotNull(SupportingDocuments::validate(array_fill(0, 6, $pdf)));

        $mib = 1024 * 1024;
        $large = $this->pdfOfSize(10 * $mib);
        $medium = $this->pdfOfSize(5 * $mib);
        self::assertNull(SupportingDocuments::validate([$large, $large, $large, $medium]));
        self::assertNotNull(SupportingDocuments::validate([$large, $large, $large, $medium, $pdf]));
        self::assertNotNull(SupportingDocuments::validate([$this->pdfOfSize(10 * $mib + 1)]));
    }

    public function testInvalidFileRejectsEntireSelection(): void
    {
        $pdf = $this->upload('report.pdf', self::PDF);
        self::assertNotNull(SupportingDocuments::validate([$pdf, $this->upload('fake.pdf', 'plain text')]));
        self::assertNotNull(SupportingDocuments::validate([$this->upload('wrong.png', self::PDF)]));
        self::assertNotNull(SupportingDocuments::validate([$this->upload('unknown.txt', self::PDF)]));
        self::assertNotNull(SupportingDocuments::validate([$this->upload('broken.zip', "PK\x03\x04")]));
    }

    public function testImageFormats(): void
    {
        if (!extension_loaded('gd')) {
            self::markTestSkipped('GD is required to generate the image fixtures.');
        }

        $image = imagecreatetruecolor(1, 1);
        ob_start();
        imagejpeg($image);
        $jpeg = ob_get_clean();
        ob_start();
        imagepng($image);
        $png = ob_get_clean();
        self::assertNull(SupportingDocuments::validate([
            $this->upload('photo.jpeg', $jpeg),
            $this->upload('photo.jpg', $jpeg),
            $this->upload('image.png', $png),
        ]));
        self::assertNotNull(SupportingDocuments::validate([$this->upload('photo.png', $jpeg)]));
    }

    public function testOfficeFilesMustContainTheCorrespondingDocumentPart(): void
    {
        $zip = $this->archive(['notes.txt']);
        $docx = $this->archive(['[Content_Types].xml', 'word/document.xml']);
        $xlsx = $this->archive(['[Content_Types].xml', 'xl/workbook.xml']);
        self::assertNull(SupportingDocuments::validate([
            $this->upload('archive.zip', $zip),
            $this->upload('notes.docx', $docx),
            $this->upload('budget.xlsx', $xlsx),
        ]));
        self::assertNotNull(SupportingDocuments::validate([$this->upload('notes.docx', $zip)]));
        self::assertNotNull(SupportingDocuments::validate([$this->upload('budget.xlsx', $docx)]));
        $macro = $this->archive(['[Content_Types].xml', 'word/document.xml', 'word/vbaProject.bin']);
        self::assertNotNull(SupportingDocuments::validate([$this->upload('macro.docx', $macro)]));
    }

    private function pdfOfSize(int $bytes): UploadedFile
    {
        return $this->upload('sample.pdf', str_pad('%PDF-1.4', $bytes - 6) . "\n%%EOF");
    }

    private function upload(string $name, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'ptms');
        $this->paths[] = $path;
        file_put_contents($path, $content);

        // CLI fixtures have no HTTP upload provenance. Keep all content checks intact.
        return new class ($path, $name, 'application/pdf', strlen($content), UPLOAD_ERR_OK) extends UploadedFile {
            public function isValid(): bool
            {
                return true;
            }
        };
    }

    private function archive(array $entries): string
    {
        $path = sys_get_temp_dir() . '/ptms-' . bin2hex(random_bytes(8)) . '.zip';
        $archive = new PharData($path);
        try {
            foreach ($entries as $name) {
                $archive[$name] = '<test/>';
            }

            return file_get_contents($path);
        } finally {
            unset($archive);
            Phar::unlinkArchive($path);
        }
    }
}
