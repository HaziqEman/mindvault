<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KnowledgeRelationship extends Model
{
    protected $fillable = [
        'source_entity_id',
        'target_entity_id',
        'relationship_type',
        'description',
    ];

    public function source(): BelongsTo
    {
        return $this->belongsTo(
            KnowledgeEntity::class,
            'source_entity_id'
        );
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(
            KnowledgeEntity::class,
            'target_entity_id'
        );
    }

    public function documents()
    {
        return $this->belongsToMany(
            Document::class,
            'knowledge_relationship_document',
            'knowledge_relationship_id',
            'document_id'
        )->withTimestamps();
    }
}