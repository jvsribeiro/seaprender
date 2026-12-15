<?php

namespace App\Support;

use App\Models\Form;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * File a student sends as the answer of a form question: an image, a PDF, a Word or a PowerPoint.
 *
 * The answer keeps the path, the name and the size. The file stays out of the public folder and only
 * leaves through FormFileController, which checks who is asking for it.
 */
final class FormFile
{
    public const MAX_KILOBYTES = 10240;

    /**
     * What the content may be for each extension. Word and PowerPoint files are containers, and the server does not
     * always tell which kind. The first type of the list is the one the browser receives with the file.
     *
     * @var array<string, list<string>>
     */
    private const TYPES = [
        'png' => ['image/png'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'gif' => ['image/gif'],
        'webp' => ['image/webp'],
        'pdf' => ['application/pdf'],
        'doc' => ['application/msword', 'application/vnd.ms-office', 'application/CDFV2', 'application/x-ole-storage'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
        'ppt' => ['application/vnd.ms-powerpoint', 'application/vnd.ms-office', 'application/CDFV2', 'application/x-ole-storage'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip', 'application/octet-stream'],
    ];

    /**
     * Why the file cannot be the answer, or null when it can.
     *
     * The file has to be what its name says, so a page or a program renamed to ".pdf" is refused.
     */
    public static function problem(UploadedFile $file): ?string
    {
        return match (true) {
            ! is_file($file->getPathname()) => 'O arquivo não está mais disponível. Escolha de novo.',
            ! in_array($file->getMimeType(), self::TYPES[self::extension($file->getClientOriginalName())] ?? [], true) => 'Envie uma imagem (PNG, JPG, GIF ou WEBP), um PDF, um Word ou um PowerPoint.',
            $file->getSize() > self::maxKilobytes() * 1024 => 'O arquivo pode ter até '.self::limit().'.',
            default => null,
        };
    }

    public static function maxKilobytes(): int
    {
        return UploadLimit::kilobytes(self::MAX_KILOBYTES);
    }

    /**
     * What the student may send, in one sentence.
     */
    public static function help(): string
    {
        return 'Imagem (PNG, JPG, GIF ou WEBP), PDF, Word ou PowerPoint, até '.self::limit().'.';
    }

    public static function limit(): string
    {
        return UploadLimit::label(self::MAX_KILOBYTES);
    }

    /**
     * Value of the "accept" attribute. Phones offer the camera because of the image types and convert their photos to JPG.
     */
    public static function accept(): string
    {
        return 'image/png,image/jpeg,image/gif,image/webp,.pdf,.doc,.docx,.ppt,.pptx';
    }

    /**
     * Keep the file in the folder of the form and return the answer that points to it.
     *
     * @return array{path: string, name: string, size: int}
     *
     * @throws ValidationException
     */
    public static function store(UploadedFile $file, Form $form): array
    {
        $path = Storage::disk('local')->putFile(self::directory($form), $file);

        if ($path === false) {
            throw ValidationException::withMessages(['answers' => 'Não deu para guardar o arquivo. Tente enviar de novo.']);
        }

        return ['path' => $path, 'name' => self::name($file), 'size' => (int) $file->getSize()];
    }

    /**
     * @param  list<string>  $paths
     */
    public static function delete(array $paths): void
    {
        Storage::disk('local')->delete($paths);
    }

    public static function deleteAll(Form $form): void
    {
        Storage::disk('local')->deleteDirectory(self::directory($form));
    }

    public static function contentType(string $name): string
    {
        return self::TYPES[self::extension($name)][0] ?? 'application/octet-stream';
    }

    public static function isImage(string $name): bool
    {
        return str_starts_with(self::contentType($name), 'image/');
    }

    /**
     * Images and PDFs open in the browser. Word and PowerPoint need their own program, so they are downloaded.
     */
    public static function opensInBrowser(string $name): bool
    {
        return self::isImage($name) || self::extension($name) === 'pdf';
    }

    /**
     * Name given by the student, without what could break the path, the answer or the download header.
     */
    private static function name(UploadedFile $file): string
    {
        $name = trim(preg_replace('#[\x00-\x1F\x7F/\\\\]+#u', ' ', mb_scrub($file->getClientOriginalName())) ?? '');
        $extension = self::extension($name);

        return Str::limit(Str::beforeLast($name, '.'), 120, '').'.'.$extension;
    }

    private static function extension(string $name): string
    {
        return Str::lower(pathinfo($name, PATHINFO_EXTENSION));
    }

    private static function directory(Form $form): string
    {
        return "classrooms/{$form->classroom_id}/forms/{$form->id}";
    }
}
