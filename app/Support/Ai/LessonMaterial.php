<?php

namespace App\Support\Ai;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Lesson file a teacher hands to the assistant: plain text taken from the file, or the PDF itself.
 */
final readonly class LessonMaterial
{
    public const EXTENSIONS = ['pdf', 'txt', 'md', 'docx', 'pptx'];

    public const MAX_KILOBYTES = 10240;

    private const MAX_CHARACTERS = 60000;

    private const MAX_UNPACKED_BYTES = 30 * 1024 * 1024;

    /** Each part of the archive is read up to this size, so one request never holds more than a few copies of it. */
    private const MAX_ENTRY_BYTES = 2 * 1024 * 1024;

    private function __construct(public string $name, public ?string $text = null, public ?string $pdf = null) {}

    /**
     * @throws AssistantException
     */
    public static function fromUpload(UploadedFile $file): self
    {
        $name = Str::limit(basename($file->getClientOriginalName()), 120, '');
        $extension = Str::lower(pathinfo($name, PATHINFO_EXTENSION));
        $path = $file->getRealPath();

        if ($path === false || ! in_array($extension, self::EXTENSIONS, true)) {
            throw new AssistantException('Envie um PDF, Word, PowerPoint ou arquivo de texto.');
        }

        if ($extension === 'pdf') {
            $bytes = (string) file_get_contents($path);
            if (! str_starts_with($bytes, '%PDF-')) {
                throw new AssistantException('Esse arquivo não parece ser um PDF válido.');
            }

            return new self($name, pdf: base64_encode($bytes));
        }

        $text = in_array($extension, ['docx', 'pptx'], true)
            ? self::officeText($path, $extension)
            : self::utf8((string) file_get_contents($path));

        $text = trim(preg_replace('/[^\S\n]+/u', ' ', $text) ?? '');

        if (mb_strlen($text) < 40) {
            throw new AssistantException('Não encontrei texto suficiente nesse arquivo. Tente um PDF ou descreva o conteúdo no pedido.');
        }

        return new self($name, text: mb_substr($text, 0, self::MAX_CHARACTERS));
    }

    /**
     * Word and PowerPoint files are zip archives of XML. Only the document body and the slides are read,
     * nothing is written to disk, and the unpacked size is capped so a crafted archive cannot exhaust memory.
     *
     * @throws AssistantException
     */
    private static function officeText(string $path, string $extension): string
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new AssistantException('Não consegui abrir esse arquivo. Salve de novo como .docx, .pptx ou PDF.');
        }

        $pattern = $extension === 'docx' ? '#^word/document\.xml$#' : '#^ppt/slides/slide\d+\.xml$#';
        $entries = [];
        $unpacked = 0;

        for ($index = 0; $index < min($zip->numFiles, 5000); $index++) {
            $entry = $zip->statIndex($index);
            if ($entry === false || ! preg_match($pattern, $entry['name'])) {
                continue;
            }

            $unpacked += $entry['size'];
            if ($unpacked > self::MAX_UNPACKED_BYTES) {
                $zip->close();

                throw new AssistantException('Esse arquivo é grande demais para a IA ler. Envie uma versão menor.');
            }

            $entries[$entry['name']] = $index;
        }

        uksort($entries, 'strnatcmp');

        $text = '';
        foreach ($entries as $index) {
            $xml = (string) $zip->getFromIndex($index, self::MAX_ENTRY_BYTES);
            $xml = preg_replace('#</(w|a):p>#', "\n", $xml) ?? '';
            $text .= html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8')."\n\n";

            if (mb_strlen($text) > self::MAX_CHARACTERS) {
                break;
            }
        }

        $zip->close();

        return $text;
    }

    private static function utf8(string $bytes): string
    {
        $text = mb_check_encoding($bytes, 'UTF-8') ? $bytes : mb_convert_encoding($bytes, 'UTF-8', 'ISO-8859-1');

        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text) ?? '';
    }
}
