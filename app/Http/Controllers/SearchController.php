<?php

namespace App\Http\Controllers;

use App\Models\DocumentChunk;
use App\Services\EmbeddingService;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function search(
        Request $request,
        EmbeddingService $embeddingService
    ) {
        // Validate the user's question
        $validated = $request->validate([
            'query' => 'required|string|max:1000',
        ]);

        $query = $validated['query'];

        // Convert the question into an embedding
        $embeddings = $embeddingService->generate([$query]);

        $queryVector = $embeddings[0];

        // Retrieve chunks that have embeddings
        $chunks = DocumentChunk::with('document')
            ->whereNotNull('embedding')
            ->get();

        // Calculate similarity for each chunk
        $results = $chunks->map(function ($chunk) use ($queryVector) {

            //Compare it with stored document embeddings
            $similarity = $this->cosineSimilarity(
                $queryVector,
                $chunk->embedding
            );

            // Minimum similarity required
            $threshold = 0.30;

            // Skip irrelevant results
            if ($similarity < $threshold) {
                return null;
            }

            return [
                'document_name' => $chunk->document->original_name,
                'content' => $chunk->content,
                'similarity' => $similarity,
            ];
        })->filter();

        // Sort from most similar to least similar
        $results = $results
            ->sortByDesc('similarity')
            ->take(5)
            ->values();

        return response()->json([
            'query' => $query,
            'results' => $results,
        ]);
    }

    private function cosineSimilarity(
        array $a,
        array $b
    ): float {

        if (count($a) !== count($b) || empty($a)) {
            return 0.0;
        }

        $dotProduct = 0;
        $magnitudeA = 0;
        $magnitudeB = 0;

        foreach ($a as $i => $value) {

            $dotProduct += $value * $b[$i];

            $magnitudeA += $value ** 2;
            $magnitudeB += $b[$i] ** 2;
        }

        $denominator = sqrt($magnitudeA) * sqrt($magnitudeB);

        if ($denominator == 0) {
            return 0.0;
        }

        return $dotProduct / $denominator;
    }
}
