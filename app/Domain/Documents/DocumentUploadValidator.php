<?php

namespace App\Domain\Documents;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use ZipArchive;

final class DocumentUploadValidator
{
    public function validate(UploadedFile $file): SafeDocument
    {
        $bytes = file_get_contents($file->getRealPath());
        if ($bytes === false || $bytes === '') {
            $this->reject('The source document is empty.');
        }
        if (strlen($bytes) > (int) config('services.document_worker.max_bytes')) {
            $this->reject('The source document exceeds the configured size limit.');
        }

        $extension = strtolower($file->getClientOriginalExtension());
        $detected = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if ($extension === 'pdf' && str_starts_with($bytes, '%PDF-') && $detected === 'application/pdf') {
            return new SafeDocument($bytes, 'application/pdf', 'pdf');
        }
        if ($extension === 'docx' && str_starts_with($bytes, "PK\x03\x04")) {
            $this->validateDocx($file->getRealPath());

            return new SafeDocument($bytes, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'docx');
        }

        $this->reject('Only a valid PDF or DOCX source document is accepted.');
    }

    private function validateDocx(string $path): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            $this->reject('The DOCX archive could not be opened.');
        }
        try {
            if ($zip->numFiles > 2000 || $zip->locateName('[Content_Types].xml') === false || $zip->locateName('word/document.xml') === false) {
                $this->reject('The DOCX package structure is invalid.');
            }
            $expanded = 0;
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $stat = $zip->statIndex($index);
                $name = (string) ($stat['name'] ?? '');
                if ($name === '' || str_starts_with($name, '/') || preg_match('~(^|/)\.\.(/|$)~', str_replace('\\', '/', $name))) {
                    $this->reject('The DOCX contains an unsafe archive path.');
                }
                $expanded += (int) ($stat['size'] ?? 0);
                if ($expanded > 100_000_000) {
                    $this->reject('The DOCX expanded size exceeds the safety limit.');
                }
            }
        } finally {
            $zip->close();
        }
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['document' => [$message]]);
    }
}
