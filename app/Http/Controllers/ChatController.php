<?php

namespace App\Http\Controllers;
use App\Models\KnowledgeEntity;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\DocumentChunk;
use App\Services\EmbeddingService;
use App\Services\OllamaService;
use Illuminate\Http\Request;

class ChatController extends Controller
{
    public function chat(
        Request $request,
        EmbeddingService $embeddingService,
        OllamaService $ollamaService
    ) {
        // Validate the user's question
        $validated = $request->validate([
            'query' => 'required|string|max:1000',
            'conversation_id' => 'nullable|exists:conversations,id',
        ]);

        $query = $validated['query'];
        $conversation = isset($validated['conversation_id'])
            ? Conversation::findOrFail($validated['conversation_id'])
            : Conversation::create([
                'title' => \Illuminate\Support\Str::limit(
                    trim(preg_replace('/\s+/', ' ', $query)),
                    45
                ),
            ]);

        $conversation->messages()->create([
            'role' => 'user',
            'content' => $query,
        ]);

        // Convert the question into an embedding
        $embeddings = $embeddingService->generate([$query]);

        $queryVector = $embeddings[0];

        // Retrieve document chunks that have embeddings
        $chunks = DocumentChunk::with('document')
            ->whereNotNull('embedding')
            ->get();

        // Calculate similarity and filter irrelevant chunks
        $results = $chunks->map(function ($chunk) use ($queryVector) {

            $similarity = $this->cosineSimilarity(
                $queryVector,
                $chunk->embedding
            );

            $threshold = 0.30;

            if ($similarity < $threshold) {
                return null;
            }

            return [
                'document_id' => $chunk->document_id,
                'document_name' => $chunk->document->original_name,
                'content' => $chunk->content,
                'similarity' => $similarity,
            ];
        })->filter();

        // Get the five most relevant chunks
        $results = $results
            ->sortByDesc('similarity')
            ->take(5)
            ->values();

        // Get document IDs from the relevant search results
        $documentIds = $results
            ->pluck('document_id')
            ->unique()
            ->values();

        // Retrieve knowledge graph entities linked to those documents
        // Retrieve entities and their graph connections
        $relatedEntities = KnowledgeEntity::whereHas(
            'documents',
            function ($query) use ($documentIds) {
                $query->whereIn('documents.id', $documentIds);
            }
        )->with([
                    'outgoingRelationships.targetEntity',
                    'incomingRelationships.sourceEntity',
                ])->get();

        // Collect connected entities (1-hop expansion)
        $connectedEntities = collect();

        foreach ($relatedEntities as $entity) {

            foreach ($entity->outgoingRelationships as $relationship) {
                $connectedEntities->push($relationship->targetEntity);
            }

            foreach ($entity->incomingRelationships as $relationship) {
                $connectedEntities->push($relationship->sourceEntity);
            }
        }

        // Remove duplicates and empty entities
        $connectedEntities = $connectedEntities
            ->filter()
            ->unique('id')
            ->values();

        // If no relevant documents are found, don't ask the LLM to guess
        if ($results->isEmpty()) {
            $answer = "I couldn't find relevant information in your uploaded documents to answer this question.";

            $conversation->messages()->create([
                'role' => 'assistant',
                'content' => $answer,
                'sources' => [],
            ]);

            return response()->json([
                'query' => $query,
                'answer' => $answer,
                'sources' => [],
                'conversation_id' => $conversation->id,
            ]);
        }

        // Build context from retrieved document chunks
        $context = '';

        foreach ($results as $index => $result) {
            $context .= "\n\nSource " . ($index + 1) . ": "
                . $result['document_name']
                . "\nContent:\n"
                . $result['content'];
        }

        // Build a grounded RAG prompt
        $prompt = <<<PROMPT
You are MindVault, an AI assistant that answers questions using the user's uploaded documents.

Instructions:
- Answer the user's question using the provided document context.
- Do not invent facts that are not supported by the context.
- If the context does not contain enough information, clearly say so.
- Explain the answer clearly and naturally.
- Do not claim that general knowledge came from the documents.
- Refer to source document names when appropriate.

Document Context:
$context

User Question:
$query

Answer:
PROMPT;

        // Generate an answer using the local Ollama model
        $answer = $ollamaService->generate($prompt);
        $conversation->messages()->create([
            'role' => 'assistant',
            'content' => $answer,
            'sources' => $results->all(),
        ]);

        return response()->json([
            'query' => $query,
            'answer' => $answer,
            'sources' => $results,
            'conversation_id' => $conversation->id,
        ]);
    }

    public function getConversations()
    {
        return response()->json(
            Conversation::with('messages')
                ->latest()
                ->get()
        );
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
    public function deleteConversation($id)
    {
        $conversation = Conversation::findOrFail($id);

        $conversation->delete();

        return response()->json([
            'message' => 'Conversation deleted successfully',
        ]);
    }
}
