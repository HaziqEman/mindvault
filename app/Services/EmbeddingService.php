<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class EmbeddingService
{
    public function generate(array $texts): array
    {
        $response = Http::timeout(120)
            ->post(
                config('services.ai.url') . '/embed',
                [
                    'texts' => $texts
                ]
            );

        $response->throw();

        return $response->json('embeddings');
    }
}
