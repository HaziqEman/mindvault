<?php

namespace App\Services;

use App\Models\DocumentChunk;
use App\Models\KnowledgeEntity;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class RetrievalService
{
    private const STOPWORDS = [
        'a', 'an', 'the', 'is', 'are', 'was', 'were', 'be', 'to', 'of', 'in',
        'on', 'at', 'for', 'with', 'by', 'about', 'find', 'show', 'tell', 'me',
        'my', 'who', 'what', 'where', 'when', 'which', 'how', 'can', 'you',
        'do', 'does', 'did', 'please', 'list', 'give', 'get', 'from', 'all',
        'document', 'documents', 'file', 'files', 'uploaded', 'info',
        'information', 'summarize', 'summarise', 'summary', 'overview',
    ];

    public function __construct(
        private readonly EmbeddingService $embeddingService
    ) {}

    /**
     * Perform hybrid (vector + keyword + knowledge graph) retrieval.
     *
     * @return array{
     *     chunks: array<int, array{
     *         document_id: int,
     *         document_name: string,
     *         content: string,
     *         similarity: float,
     *         match_type: string
     *     }>,
     *     entities: Collection,
     *     graph_summary: string
     * }
     */
    public function search(string $query, int $limit = 5): array
    {
        $trimmedQuery = trim($query);
        $meaningfulTokens = $this->extractMeaningfulTokens($trimmedQuery);
        $deduplicatedChunks = $this->loadDeduplicatedChunks();

        if ($meaningfulTokens === [] && $this->isOverviewQuery($trimmedQuery)) {
            $scoredChunks = $this->buildOverviewChunks($deduplicatedChunks, $limit);
            $chunkDocumentIds = $scoredChunks
                ->pluck('document_id')
                ->unique()
                ->values();

            $docLinkedEntities = $chunkDocumentIds->isNotEmpty()
                ? KnowledgeEntity::whereHas('documents', function ($builder) use ($chunkDocumentIds) {
                    $builder->whereIn('documents.id', $chunkDocumentIds);
                })->with([
                    'documents:id,original_name',
                    'outgoingRelationships.target',
                    'incomingRelationships.source',
                ])->get()
                : collect();

            return [
                'chunks' => $scoredChunks->all(),
                'entities' => $docLinkedEntities,
                'graph_summary' => $this->formatGraphSummary($docLinkedEntities),
            ];
        }

        $tokens = $meaningfulTokens !== [] ? $meaningfulTokens : $this->tokenize($trimmedQuery);

        $queryVector = $this->embedQuery($trimmedQuery);

        $directEntities = $this->findMatchingEntities($tokens);
        $entityMatchedDocIds = $directEntities
            ->flatMap(fn (KnowledgeEntity $entity) => $entity->documents->pluck('id'))
            ->unique()
            ->values();
        $entityMatchedNames = $directEntities
            ->pluck('name')
            ->map(fn (string $name) => mb_strtolower($name))
            ->values();

        $scoredChunks = $deduplicatedChunks
            ->map(function (DocumentChunk $chunk) use (
                $queryVector,
                $tokens,
                $trimmedQuery,
                $entityMatchedDocIds,
                $entityMatchedNames
            ) {
                $content = $chunk->content;
                $documentName = $chunk->document->original_name;

                $vectorSim = 0.0;
                if (
                    $queryVector !== null
                    && is_array($chunk->embedding)
                    && count($chunk->embedding) === count($queryVector)
                ) {
                    $vectorSim = $this->cosineSimilarity($queryVector, $chunk->embedding);
                }

                $keywordScore = $this->computeKeywordScore(
                    $content,
                    $documentName,
                    $tokens,
                    $trimmedQuery
                );

                $entityBoost = 0.0;
                if ($entityMatchedDocIds->contains($chunk->document_id)) {
                    $containsEntityOrToken = false;

                    foreach ($entityMatchedNames as $entityName) {
                        if ($entityName !== '' && mb_stripos($content, $entityName) !== false) {
                            $containsEntityOrToken = true;
                            break;
                        }
                    }

                    if (! $containsEntityOrToken) {
                        foreach ($tokens as $token) {
                            if (mb_stripos($content, $token) !== false) {
                                $containsEntityOrToken = true;
                                break;
                            }
                        }
                    }

                    $entityBoost = $containsEntityOrToken ? 0.25 : 0.12;
                }

                if ($keywordScore > 0) {
                    $combinedScore = min(
                        1.0,
                        max($vectorSim, 0.40 * max(0.0, $vectorSim) + 0.60 * $keywordScore) + $entityBoost
                    );
                } else {
                    $combinedScore = min(1.0, max(0.0, $vectorSim) + $entityBoost);
                }

                $keep = $keywordScore > 0
                    || $vectorSim >= 0.25
                    || $combinedScore >= 0.28;

                if (! $keep) {
                    return null;
                }

                $matchType = match (true) {
                    $keywordScore > 0 && $vectorSim >= 0.25 => 'hybrid',
                    $keywordScore > 0 => 'keyword',
                    default => 'semantic',
                };

                return [
                    'document_id' => $chunk->document_id,
                    'document_name' => $documentName,
                    'content' => $content,
                    'similarity' => round($combinedScore, 4),
                    'match_type' => $matchType,
                ];
            })
            ->filter()
            ->sortByDesc('similarity')
            ->take($limit)
            ->values();

        if ($scoredChunks->isEmpty() && $this->isOverviewQuery($trimmedQuery)) {
            $scoredChunks = $this->buildOverviewChunks($deduplicatedChunks, $limit);
        }

        $chunkDocumentIds = $scoredChunks
            ->pluck('document_id')
            ->unique()
            ->values();

        $docLinkedEntities = $chunkDocumentIds->isNotEmpty()
            ? KnowledgeEntity::whereHas('documents', function ($builder) use ($chunkDocumentIds) {
                $builder->whereIn('documents.id', $chunkDocumentIds);
            })->with([
                'documents:id,original_name',
                'outgoingRelationships.target',
                'incomingRelationships.source',
            ])->get()
            : collect();

        $allEntities = $directEntities
            ->concat($docLinkedEntities)
            ->unique('id')
            ->values();

        $graphSummary = $this->formatGraphSummary($allEntities);

        return [
            'chunks' => $scoredChunks->all(),
            'entities' => $allEntities,
            'graph_summary' => $graphSummary,
        ];
    }

    /**
     * @return array<int, string>
     */
    private function extractMeaningfulTokens(string $query): array
    {
        preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($query), $matches);

        $allTokens = array_values(array_unique(array_filter(
            $matches[0] ?? [],
            fn (string $token) => mb_strlen($token) >= 2
        )));

        return array_values(array_filter(
            $allTokens,
            fn (string $token) => ! in_array($token, self::STOPWORDS, true)
        ));
    }

    /**
     * @return array<int, string>
     */
    private function tokenize(string $query): array
    {
        preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($query), $matches);

        $allTokens = array_values(array_unique(array_filter(
            $matches[0] ?? [],
            fn (string $token) => mb_strlen($token) >= 2
        )));

        $meaningful = array_values(array_filter(
            $allTokens,
            fn (string $token) => ! in_array($token, self::STOPWORDS, true)
        ));

        return $meaningful !== [] ? $meaningful : $allTokens;
    }

    /**
     * @return array<int, float>|null
     */
    private function embedQuery(string $query): ?array
    {
        if ($query === '' || trim((string) config('services.ai.url', '')) === '') {
            return null;
        }

        try {
            $embeddings = $this->embeddingService->generate([$query]);

            if (isset($embeddings[0]) && is_array($embeddings[0]) && $embeddings[0] !== []) {
                return $embeddings[0];
            }
        } catch (\Throwable $e) {
            Log::warning('Embedding service failed during retrieval; falling back to keyword/graph search.', [
                'error' => $e->getMessage(),
            ]);
        }

        return null;
    }

    /**
     * @param  array<int, string>  $tokens
     */
    private function findMatchingEntities(array $tokens): Collection
    {
        if ($tokens === []) {
            return collect();
        }

        return KnowledgeEntity::with([
            'documents:id,original_name',
            'outgoingRelationships.target',
            'incomingRelationships.source',
        ])->where(function ($builder) use ($tokens) {
            foreach ($tokens as $token) {
                $pattern = '%' . $token . '%';
                $builder->orWhereRaw('LOWER(name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(description) LIKE ?', [$pattern]);
            }
        })->get();
    }

    private function loadDeduplicatedChunks(): Collection
    {
        $chunks = DocumentChunk::with('document')
            ->orderByDesc('id')
            ->get();

        $seenHashes = [];

        return $chunks->filter(function (DocumentChunk $chunk) use (&$seenHashes) {
            if (! $chunk->document) {
                return false;
            }

            $trimmed = trim($chunk->content);
            if (mb_strlen($trimmed) < 20) {
                return false;
            }

            $normalized = preg_replace('/\s+/', ' ', mb_strtolower($trimmed));
            $hash = md5($normalized);

            if (isset($seenHashes[$hash])) {
                return false;
            }

            $seenHashes[$hash] = true;

            return true;
        })->values();
    }

    /**
     * @param  array<int, string>  $tokens
     */
    private function computeKeywordScore(
        string $content,
        string $documentName,
        array $tokens,
        string $trimmedQuery
    ): float {
        if ($tokens === []) {
            return 0.0;
        }

        $haystack = $content . ' ' . $documentName;
        $matched = 0;

        foreach ($tokens as $token) {
            if (mb_stripos($haystack, $token) !== false) {
                $matched++;
            }
        }

        if ($matched === 0) {
            return 0.0;
        }

        $score = $matched / count($tokens);

        if (mb_strlen($trimmedQuery) >= 3 && mb_stripos($content, $trimmedQuery) !== false) {
            $score = min(1.0, $score + 0.15);
        }

        return $score;
    }

    private function isOverviewQuery(string $query): bool
    {
        return (bool) preg_match(
            '/\b(summar(y|ize|ise)|overview|what (info|information|documents|files)|list (my )?(documents|files)|available in my|uploaded documents)\b/i',
            $query
        );
    }

    private function buildOverviewChunks(Collection $deduplicatedChunks, int $limit): Collection
    {
        return $deduplicatedChunks
            ->groupBy(fn (DocumentChunk $chunk) => $chunk->document->original_name)
            ->map(function (Collection $group) {
                $newestDocId = $group->max('document_id');

                return $group
                    ->where('document_id', $newestDocId)
                    ->sortBy('chunk_index')
                    ->first();
            })
            ->filter()
            ->take($limit)
            ->map(fn (DocumentChunk $chunk) => [
                'document_id' => $chunk->document_id,
                'document_name' => $chunk->document->original_name,
                'content' => $chunk->content,
                'similarity' => 0.50,
                'match_type' => 'overview',
            ])
            ->values();
    }

    private function formatGraphSummary(Collection $entities): string
    {
        if ($entities->isEmpty()) {
            return '';
        }

        $selectedEntities = $entities->take(15);
        $entityLines = [];

        foreach ($selectedEntities as $entity) {
            $description = trim((string) ($entity->description ?? ''));
            $line = "- {$entity->name} ({$entity->type})";
            if ($description !== '') {
                $line .= ": {$description}";
            }
            $entityLines[] = $line;
        }

        $relationships = collect();

        foreach ($selectedEntities as $entity) {
            foreach ($entity->outgoingRelationships as $rel) {
                if ($rel->target) {
                    $relationships->put($rel->id, [
                        'source' => $entity->name,
                        'type' => $rel->relationship_type,
                        'target' => $rel->target->name,
                        'description' => trim((string) ($rel->description ?? '')),
                    ]);
                }
            }

            foreach ($entity->incomingRelationships as $rel) {
                if ($rel->source) {
                    $relationships->put($rel->id, [
                        'source' => $rel->source->name,
                        'type' => $rel->relationship_type,
                        'target' => $entity->name,
                        'description' => trim((string) ($rel->description ?? '')),
                    ]);
                }
            }
        }

        $sections = [];
        $sections[] = "Entities:\n" . implode("\n", $entityLines);

        if ($relationships->isNotEmpty()) {
            $relLines = $relationships->take(20)->map(function (array $rel) {
                $line = "- {$rel['source']} --[{$rel['type']}]--> {$rel['target']}";
                if ($rel['description'] !== '') {
                    $line .= " ({$rel['description']})";
                }

                return $line;
            })->all();

            $sections[] = "Relationships:\n" . implode("\n", $relLines);
        }

        return implode("\n\n", $sections);
    }

    private function cosineSimilarity(array $a, array $b): float
    {
        if (count($a) !== count($b) || empty($a)) {
            return 0.0;
        }

        $dotProduct = 0.0;
        $magnitudeA = 0.0;
        $magnitudeB = 0.0;

        foreach ($a as $i => $value) {
            $dotProduct += $value * $b[$i];
            $magnitudeA += $value ** 2;
            $magnitudeB += $b[$i] ** 2;
        }

        $denominator = sqrt($magnitudeA) * sqrt($magnitudeB);

        if ($denominator == 0.0) {
            return 0.0;
        }

        return $dotProduct / $denominator;
    }
}
