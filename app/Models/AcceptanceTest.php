<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AcceptanceTest extends Model
{
    protected $fillable = [
        'project_id',
        'test_type',
        'access_token',
        'testing_from',
        'testing_to',
        'is_passed_all',
        'signed_pdf_path',
        'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'testing_from' => 'date',
            'testing_to' => 'date',
            'is_passed_all' => 'boolean',
            'submitted_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(AcceptanceTestItem::class);
    }

    public function syncDateRange(): void
    {
        $dates = $this->items()->whereNotNull('tested_at')->pluck('tested_at');
        $this->update([
            'testing_from' => $dates->isNotEmpty() ? $dates->min() : null,
            'testing_to' => $dates->isNotEmpty() ? $dates->max() : null,
        ]);
    }
}
