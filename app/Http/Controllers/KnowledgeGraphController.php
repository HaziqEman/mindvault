<?php

namespace App\Http\Controllers;

use App\Models\KnowledgeEntity;
use App\Models\KnowledgeRelationship;
use Illuminate\Http\JsonResponse;

class KnowledgeGraphController extends Controller
{
    public function index(): JsonResponse
    {
        // Retrieve entities with their source documents
        $entities = KnowledgeEntity::with([
            'documents:id,original_name'
        ])->get();

        // Retrieve relationships with their source documents
        $relationships = KnowledgeRelationship::with([
            'documents:id,original_name'
        ])->get();

        // Format entities as graph nodes
        $nodes = $entities->map(function ($entity) {
            return [
                'id' => $entity->id,
                'name' => $entity->name,
                'type' => $entity->type,
                'description' => $entity->description,

                'documents' => $entity->documents->map(function ($document) {
                    return [
                        'id' => $document->id,
                        'name' => $document->original_name,
                    ];
                }),
            ];
        });

        // Format relationships as graph edges
        $edges = $relationships->map(function ($relationship) {
            return [
                'id' => $relationship->id,
                'source' => $relationship->source_entity_id,
                'target' => $relationship->target_entity_id,
                'label' => $relationship->relationship_type,
                'description' => $relationship->description,

                'documents' => $relationship->documents->map(function ($document) {
                    return [
                        'id' => $document->id,
                        'name' => $document->original_name,
                    ];
                }),
            ];
        });

        return response()->json([
            'nodes' => $nodes,
            'edges' => $edges,
        ]);
    }
}
