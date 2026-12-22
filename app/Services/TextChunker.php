<?php

namespace App\Services;

class TextChunker
{
    public function split(
        string $text,
        int $chunkSize = 1000,
        int $overlap = 150
    ): array {

        // Clean unnecessary whitespace
        $text = trim(preg_replace('/\s+/', ' ', $text));

        if ($text === '') {
            return [];
        }

        $chunks = [];

        $start = 0;
        $textLength = mb_strlen($text);

        while ($start < $textLength) {

            // Extract a portion of the text
            $chunk = mb_substr($text, $start, $chunkSize);

            $chunks[] = $chunk;

            // Move forward, keeping some text from the previous chunk
            $start += ($chunkSize - $overlap);
        }

        return $chunks;
    }
}