<?php

declare(strict_types=1);

namespace RingCode\Models;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $doorbell_id
 * @property int $inviter_id
 * @property string $invitee_email
 * @property string $status
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 * @property-read \RingCode\Models\Doorbell $doorbell
 * @property-read \App\Models\Usuario $inviter
 */
class Invitation extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'invitations';

    protected $fillable = [
        'doorbell_id',
        'inviter_id',
        'invitee_email',
        'status',
    ];

    /** @return BelongsTo<Doorbell, $this> */
    public function doorbell(): BelongsTo
    {
        return $this->belongsTo(Doorbell::class, 'doorbell_id');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'inviter_id');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }
}
