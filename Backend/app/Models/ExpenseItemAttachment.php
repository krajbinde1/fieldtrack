<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class ExpenseItemAttachment extends Model
{
    protected $fillable = [
        'expense_item_id',
        'disk',
        'path',
        'original_name',
        'mime',
        'size',
        'sort_order',
        'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ExpenseItem::class, 'expense_item_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function isImage(): bool
    {
        return str_starts_with(strtolower((string) $this->mime), 'image/');
    }

    public function isPdf(): bool
    {
        return strtolower((string) $this->mime) === 'application/pdf'
            || str_ends_with(strtolower($this->original_name), '.pdf');
    }

    public function forgetFile(): void
    {
        $shared = static::query()
            ->where('disk', $this->disk)
            ->where('path', $this->path)
            ->whereKeyNot($this->id)
            ->exists();
        if (! $shared && filled($this->path) && filled($this->disk)) {
            Storage::disk($this->disk)->delete($this->path);
        }
    }
}
