<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Document;
use App\Services\OllamaService;
use App\Services\RetrievalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ChatController extends Controller
{
    public function chat(
        Request $request,
        RetrievalService $retrievalService,
        OllamaService $ollamaService
    ) {
        $validated = $request->validate([
            'query' => 'required|string|max:1000',
            'conversation_id' => 'nullable|exists:conversations,id',
        ]);

        $query = trim($validated['query']);
        $conversation = isset($validated['conversation_id'])
            ? Conversation::findOrFail($validated['conversation_id'])
            : Conversation::create([
                'title' => Str::limit(
                    trim(preg_replace('/\s+/', ' ', $query)),
                    45
                ),
            ]);

        $this->pruneDemoConversations();

        // Load recent conversation history before saving the new user message
        $history = $conversation->messages()
            ->orderByDesc('id')
            ->take(6)
            ->get()
            ->reverse()
            ->values();

        $conversation->messages()->create([
            'role' => 'user',
            'content' => $query,
        ]);

        $ollamaOnline = $ollamaService->isAvailable();

        // Handle simple greetings / small talk immediately without querying chunks or Ollama
        if ($this->isGreetingOrSmallTalk($query)) {
            $docCount = Document::distinct('original_name')->count('original_name');
            $docText = $docCount === 1 ? '1 document' : "{$docCount} documents";

            $answer = "Hi! I'm MindVault, a personal knowledge assistant built with hybrid search and a Knowledge Graph. "
                . "You currently have {$docText} ready to query. "
                . 'Ask me about specific people, technologies, projects, or ask me to summarize the documents.';

            if (! $ollamaOnline) {
                $answer .= "\n\n> **Local Ollama is currently offline.** You can still explore hybrid search, Knowledge Graph connections, and source excerpts right here.";
            }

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
                'demo_fallback' => ! $ollamaOnline,
            ]);
        }

        // Expand short or pronoun-heavy follow-ups with the last user message for better retrieval
        $retrievalQuery = $query;
        if ($history->isNotEmpty() && $this->needsHistoryForRetrieval($query)) {
            $lastUserMessage = $history->where('role', 'user')->last();
            if ($lastUserMessage && trim($lastUserMessage->content) !== '') {
                $retrievalQuery = trim($lastUserMessage->content) . ' ' . $query;
            }
        }

        $retrieval = $retrievalService->search($retrievalQuery, 5);
        $chunks = $retrieval['chunks'];
        $graphSummary = $retrieval['graph_summary'];

        if (empty($chunks) && $graphSummary === '') {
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
                'demo_fallback' => ! $ollamaOnline,
            ]);
        }

        $demoFallback = false;

        if ($ollamaOnline) {
            $prompt = $this->buildGroundedPrompt($query, $history, $graphSummary, $chunks);

            try {
                $answer = $ollamaService->generate($prompt);
            } catch (\Throwable $e) {
                Log::warning('Ollama generation failed; falling back to retrieval-only demo answer.', [
                    'error' => $e->getMessage(),
                ]);

                $answer = $this->buildOfflineDemoAnswer($chunks, $graphSummary);
                $demoFallback = true;
            }
        } else {
            $answer = $this->buildOfflineDemoAnswer($chunks, $graphSummary);
            $demoFallback = true;
        }

        $conversation->messages()->create([
            'role' => 'assistant',
            'content' => $answer,
            'sources' => $chunks,
        ]);

        return response()->json([
            'query' => $query,
            'answer' => $answer,
            'sources' => $chunks,
            'conversation_id' => $conversation->id,
            'demo_fallback' => $demoFallback,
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

    public function deleteConversation($id)
    {
        if (config('services.demo_mode', false)) {
            return response()->json([
                'message' => 'Demo mode is read-only. Deleting conversations is disabled in demo mode.',
            ], 403);
        }

        $conversation = Conversation::findOrFail($id);
        $conversation->delete();

        return response()->json([
            'message' => 'Conversation deleted successfully',
        ]);
    }

    private function buildGroundedPrompt(
        string $query,
        $history,
        string $graphSummary,
        array $chunks
    ): string {
        $sections = [];

        if ($history->isNotEmpty()) {
            $historyLines = $history->map(function ($message) {
                $role = $message->role === 'assistant' ? 'Assistant' : 'User';

                return "{$role}: {$message->content}";
            })->all();

            $sections[] = "Conversation History:\n" . implode("\n", $historyLines);
        }

        if ($graphSummary !== '') {
            $sections[] = "Knowledge Graph Context:\n{$graphSummary}";
        }

        if (! empty($chunks)) {
            $contextBlocks = [];
            foreach ($chunks as $index => $result) {
                $contextBlocks[] = 'Source ' . ($index + 1) . ': '
                    . $result['document_name']
                    . "\nContent:\n"
                    . $result['content'];
            }

            $sections[] = "Document Context:\n" . implode("\n\n", $contextBlocks);
        }

        $contextPayload = implode("\n\n", $sections);

        return <<<PROMPT
You are MindVault, an AI assistant that answers questions using the user's uploaded documents and extracted knowledge graph.

Instructions:
- Answer the user's question using the provided Document Context and Knowledge Graph Context.
- Use Conversation History to understand follow-up questions and references.
- Do not invent facts that are not supported by the context.
- If the context does not contain enough information, clearly say so.
- Explain the answer clearly and naturally.
- Do not claim that general knowledge came from the documents.
- Cite source document names naturally when relevant.

{$contextPayload}

User Question:
{$query}

Answer:
PROMPT;
    }

    private function buildOfflineDemoAnswer(array $chunks, string $graphSummary): string
    {
        $parts = [
            "> **Portfolio Demo Mode (Local Ollama Offline):** Live LLM generation runs on my local machine when demoing live. Below is what MindVault's hybrid search and Knowledge Graph retrieved for your query:",
        ];

        if ($graphSummary !== '') {
            $graphLines = collect(explode("\n", $graphSummary))
                ->map(fn (string $line) => trim($line))
                ->filter(fn (string $line) => str_starts_with($line, '- '))
                ->take(5)
                ->values();

            if ($graphLines->isNotEmpty()) {
                $parts[] = "### Knowledge Graph Matches\n" . $graphLines->implode("\n");
            }
        }

        if (! empty($chunks)) {
            $excerptLines = [];
            foreach (array_slice($chunks, 0, 3) as $chunk) {
                $snippet = Str::limit(trim(preg_replace('/\s+/', ' ', $chunk['content'])), 260);
                $excerptLines[] = "- **{$chunk['document_name']}**: {$snippet}";
            }

            $parts[] = "### Top Document Excerpts\n" . implode("\n", $excerptLines);
        }

        return implode("\n\n", $parts);
    }

    private function pruneDemoConversations(): void
    {
        if (! config('services.demo_mode', false)) {
            return;
        }

        $total = Conversation::count();
        if ($total <= 25) {
            return;
        }

        $protectedIds = Conversation::orderBy('id')
            ->take(2)
            ->pluck('id');

        $idsToDelete = Conversation::whereNotIn('id', $protectedIds)
            ->orderBy('id')
            ->take($total - 25)
            ->pluck('id');

        if ($idsToDelete->isNotEmpty()) {
            Conversation::whereIn('id', $idsToDelete)->delete();
        }
    }

    private function isGreetingOrSmallTalk(string $query): bool
    {
        $normalized = mb_strtolower(trim($query));
        $normalized = rtrim($normalized, "!?., \t\n\r\0\x0B");

        $phrases = [
            'hi',
            'hello',
            'hey',
            'halo',
            'good morning',
            'good afternoon',
            'good evening',
            'thanks',
            'thank you',
            'ok',
            'okay',
            'who are you',
            'what can you do',
            'help',
        ];

        return in_array($normalized, $phrases, true);
    }

    private function needsHistoryForRetrieval(string $query): bool
    {
        return str_word_count($query) <= 6
            || (bool) preg_match(
                '/\b(he|she|it|they|him|her|them|his|their|this|that|those|these)\b/i',
                $query
            );
    }
}
