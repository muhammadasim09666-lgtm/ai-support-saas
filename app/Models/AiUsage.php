<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiUsage extends Model
{
    use BelongsToOrganization, HasFactory;

    /** Table is singular `ai_usage`, not the default `ai_usages`. */
    protected $table = 'ai_usage';

    protected $fillable = [
        'organization_id',
        'user_id',
        'provider',
        'model',
        'request_type',
        'input_tokens',
        'output_tokens',
        'total_tokens',
        'estimated_cost',
        'is_estimated',
    ];

    protected function casts(): array
    {
        return [
            'estimated_cost' => 'decimal:6',
            'is_estimated' => 'boolean',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
