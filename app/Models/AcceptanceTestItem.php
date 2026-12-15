<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AcceptanceTestItem extends Model
{
    protected $fillable = [
        'acceptance_test_id',
        'objective_title',
        'expected_result',
        'status',
        'tested_at',
        'bug_notes',
    ];

    protected function casts(): array
    {
        return ['tested_at' => 'date'];
    }

    protected static function booted(): void
    {
        static::saved(fn (AcceptanceTestItem $item) => $item->acceptanceTest->syncDateRange());
        static::deleted(fn (AcceptanceTestItem $item) => $item->acceptanceTest->syncDateRange());
    }

    public function acceptanceTest(): BelongsTo
    {
        return $this->belongsTo(AcceptanceTest::class);
    }
}
