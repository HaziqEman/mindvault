<?php

namespace App\Services;

use App\Models\KnowledgeEntity;
use App\Models\KnowledgeRelationship;
use Illuminate\Support\Facades\DB;

class KnowledgeGraphService
{
    public function save(array $knowledge, int $documentId): void
    {
        DB::transaction(function () use ($knowledge, $documentId) {

            $entities = [];

            foreach ($knowledge['entities'] ?? [] as $item) {
                $entity = KnowledgeEntity::firstOrCreate(
                    [
                        'name' => $item['name'],
                        'type' => $item['type'],
                    ],
                    [
                        'description' => $item['description'] ?? null,
                    ]
                );

                $entities[$item['name']] = $entity;
                \DB::table('knowledge_entity_document')->insertOrIgnore([
                    'knowledge_entity_id' => $entity->id,
                    'document_id' => $documentId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            foreach ($knowledge['relationships'] ?? [] as $item) {
                $source = $entities[$item['source']]
                    ?? KnowledgeEntity::where('name', $item['source'])->first();

                $target = $entities[$item['target']]
                    ?? KnowledgeEntity::where('name', $item['target'])->first();

                if (!$source || !$target) {
                    continue;
                }

                // Ensure both relationship entities are linked to this document.
                foreach ([$source, $target] as $entity) {
                    DB::table('knowledge_entity_document')->insertOrIgnore([
                        'knowledge_entity_id' => $entity->id,
                        'document_id' => $documentId,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                $relationship = KnowledgeRelationship::firstOrCreate(
                    [
                        'source_entity_id' => $source->id,
                        'target_entity_id' => $target->id,
                        'relationship_type' => $item['type'],
                    ],
                    [
                        'description' => $item['description'] ?? null,
                    ]
                );

                // Link relationship to its source document
                DB::table('knowledge_relationship_document')->insertOrIgnore([
                    'knowledge_relationship_id' => $relationship->id,
                    'document_id' => $documentId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }


        });
    }
}