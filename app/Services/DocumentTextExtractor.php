<?php

namespace App\Services;

use PhpOffice\PhpWord\IOFactory;
use Smalot\PdfParser\Parser;
use Illuminate\Support\Facades\Storage;

class DocumentTextExtractor
{
    public function extract(string $path): string
    {
        $fullPath = Storage::path($path);

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return match ($extension) {
            'pdf' => $this->extractPdf($fullPath),
            'docx' => $this->extractDocx($fullPath),
            'txt' => Storage::get($path),
            default => throw new \InvalidArgumentException(
                'Unsupported document format.'
            ),
        };
    }

    private function extractPdf(string $path): string
    {
        $parser = new Parser();

        $pdf = $parser->parseFile($path);

        return $pdf->getText();
    }

    private function extractDocx(string $path): string
    {
        $word = IOFactory::load($path);

        $text = [];

        foreach ($word->getSections() as $section) {
            foreach ($section->getElements() as $element) {
                $text[] = $this->readWordElement($element);
            }
        }

        return implode("\n", array_filter($text));
    }

    private function readWordElement($element): string
    {
        if (method_exists($element, 'getText')) {
            return (string) $element->getText();
        }

        if (method_exists($element, 'getElements')) {
            $text = [];

            foreach ($element->getElements() as $child) {
                $text[] = $this->readWordElement($child);
            }

            return implode(' ', $text);
        }

        return '';
    }
}
