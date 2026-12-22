<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class KnowledgeExtractionService
{
    public function extract(string $text): array
    {
        $text = mb_substr($text, 0, 12000);

        $prompt = <<<PROMPT
You are a knowledge graph extraction system.

Extract important entities and relationships from the document.

Entity types:
Person, Organization, Skill, Technology, Project, Concept.

Extraction limits:
- Return at most 12 entities.
- Return at most 15 relationships.
- Keep each description under 15 words.
- Do not include student ID numbers or other personal identification numbers.
- Only extract clearly supported facts from the document.
- Do not invent relationships.
- Return the complete JSON object. Never leave it unfinished.

Required JSON structure:

{
    "entities": [
        {
            "name": "Laravel",
            "type": "Technology",
            "description": "A web development framework"
        }
    ],
    "relationships": [
        {
            "source": "Maya Tan",
            "target": "Laravel",
            "type": "LEARNED",
            "description": "Maya Tan learned Laravel"
        }
    ]
}

Document:
{$text}
PROMPT;

        $ollamaUrl = rtrim(trim((string) config('services.ollama.url', '')), '/');
        if ($ollamaUrl === '') {
            throw new \RuntimeException('Ollama URL is not configured.');
        }

        $model = (string) config('services.ollama.model', 'qwen3.5:4b');

        $response = Http::timeout(180)
            ->post($ollamaUrl . '/api/generate', [
                'model' => $model,
                'prompt' => $prompt,
                'stream' => false,
                'format' => 'json',
                'think' => false,
                'options' => [
                    'num_predict' => 4096,
                    'temperature' => 0.1,
                ],
            ]);

        $response->throw();

        $rawResponse = $response->json('response');

        \Illuminate\Support\Facades\Log::info(
            'Knowledge Graph Ollama response',
            [
                'response_body' => $response->body(),
                'extracted_response' => $rawResponse,
            ]
        );

        $result = json_decode($rawResponse ?? '', true);

        if (!is_array($result)) {
            throw new \RuntimeException(
                'Ollama returned invalid knowledge extraction JSON. '
                . 'JSON error: ' . json_last_error_msg()
            );
        }

        return [
            'entities' => $result['entities'] ?? [],
            'relationships' => $result['relationships'] ?? [],
        ];
    }
}
