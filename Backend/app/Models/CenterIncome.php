<?php

namespace App\Models;

use App\Enums\CenterIncomeStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CenterIncome extends Model
{
    protected $fillable = [
        'center_id',
        'amount',
        'income_date',
        'category',
        'payment_mode',
        'reference',
        'description',
        'status',
        'documents',
        'created_by_user_id',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'income_date' => 'date',
            'status' => CenterIncomeStatus::class,
            'documents' => 'array',
        ];
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(Center::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * @return list<array{id: string, original_name: string, mime: string|null, size: int|null}>
     */
    public function publicDocuments(): array
    {
        $documents = [];
        foreach ($this->documents ?? [] as $document) {
            if (! is_array($document) || ! isset($document['id'])) {
                continue;
            }
            $documents[] = [
                'id' => (string) $document['id'],
                'original_name' => (string) ($document['original_name'] ?? 'document'),
                'mime' => isset($document['mime']) ? (string) $document['mime'] : null,
                'size' => isset($document['size']) ? (int) $document['size'] : null,
            ];
        }

        return $documents;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findDocument(string $documentId): ?array
    {
        foreach ($this->documents ?? [] as $document) {
            if (is_array($document) && (string) ($document['id'] ?? '') === $documentId) {
                return $document;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'center_id' => $this->center_id,
            'amount' => $this->amount,
            'income_date' => $this->income_date?->toDateString(),
            'category' => $this->category,
            'payment_mode' => $this->payment_mode,
            'reference' => $this->reference,
            'description' => $this->description,
            'status' => $this->status instanceof CenterIncomeStatus ? $this->status->value : $this->status,
            'documents' => $this->publicDocuments(),
            'created_by_user_id' => $this->created_by_user_id,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
