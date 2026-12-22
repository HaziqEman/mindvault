<?php

namespace App\Http\Controllers;

use App\Models\Document;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use App\Services\DocumentTextExtractor;
use App\Models\DocumentChunk;
use App\Services\TextChunker;
use App\Services\EmbeddingService;


class DocumentController extends Controller
{

    public function index()
    {
        return response()->json(
            Document::latest()
                ->get([
                    'id',
                    'original_name',
                    'file_path',
                    'mime_type',
                    'file_size',
                    'created_at',
                ])
        );
    }
    public function store(
        Request $request,
        DocumentTextExtractor $extractor,
        TextChunker $chunker,
        EmbeddingService $embeddingService,
        \App\Services\KnowledgeExtractionService $knowledgeExtractionService,
        \App\Services\KnowledgeGraphService $knowledgeGraphService
    ) {
        if (config('services.demo_mode', false)) {
            return response()->json([
                'message' => 'Demo mode is read-only. Run MindVault locally to upload or delete documents.',
            ], 403);
        }

        $request->validate([
            'file' => 'required|file|mimes:pdf,docx,txt|max:20480',
        ]);

        $file = $request->file('file');

        $path = $file->store('documents');

        try {
            $extractedText = $extractor->extract($path);
        } catch (\Throwable $error) {
            Storage::delete($path);

            return response()->json([
                'message' => 'Could not extract document text: '
                    . $error->getMessage(),
            ], 422);
        }

        $document = Document::create([
            'original_name' => $file->getClientOriginalName(),
            'file_path' => $path,
            'mime_type' => $file->getMimeType(),
            'file_size' => $file->getSize(),
            'extracted_text' => $extractedText,
        ]);

        $chunks = $chunker->split($extractedText);

        // Generate embeddings for all chunks
        $embeddings = $embeddingService->generate($chunks);

        // Save chunks and their embeddings
        foreach ($chunks as $index => $content) {

            DocumentChunk::create([
                'document_id' => $document->id,
                'chunk_index' => $index,
                'content' => $content,
                'character_count' => mb_strlen($content),
                'embedding' => $embeddings[$index],
            ]);

        }

        // Extract and save knowledge graph data
        try {
            $knowledge = $knowledgeExtractionService->extract(
                $extractedText
            );

            $knowledgeGraphService->save($knowledge, $document->id);

        } catch (\Throwable $error) {

            \Illuminate\Support\Facades\Log::warning(
                'Knowledge graph extraction failed: '
                . $error->getMessage()
            );

        }

        return response()->json([
            'message' => 'Document uploaded and processed successfully!',
            'document' => [
                'id' => $document->id,
                'original_name' => $document->original_name,
                'mime_type' => $document->mime_type,
                'created_at' => $document->created_at,
            ],
        ], 201);
    }

    public function destroy(Document $document)
    {
        if (config('services.demo_mode', false)) {
            return response()->json([
                'message' => 'Demo mode is read-only. Run MindVault locally to upload or delete documents.',
            ], 403);
        }

        // Delete the actual file
        Storage::delete($document->file_path);

        // Delete the database record
        $document->delete();

        return response()->json([
            'message' => 'Document deleted successfully!'
        ]);
    }
}