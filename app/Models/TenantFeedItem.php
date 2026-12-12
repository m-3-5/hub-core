<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** Novità, eventi, blog e lavori da Facebook per i clienti con sito esterno (vedi FacebookSections). */
class TenantFeedItem extends Model
{
    public const NEWS_KINDS = ['news', 'event', 'blog'];

    protected $fillable = [
        'tenant_id', 'kind', 'source', 'source_id', 'title', 'text', 'image_path', 'url', 'posted_at', 'event_at',
    ];

    protected function casts(): array
    {
        return [
            'posted_at' => 'datetime',
            'event_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function imageUrl(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }
}
