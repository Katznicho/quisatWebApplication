<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BlockedSignup extends Model
{
    public const TYPE_EMAIL = 'email';

    public const TYPE_DOMAIN = 'domain';

    public const TYPE_CONTAINS = 'contains';

    protected $fillable = [
        'type',
        'value',
        'reason',
        'created_by',
    ];

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
