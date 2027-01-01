<?php

declare(strict_types=1);

namespace RingCode\Models;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int|null $doorbell_id
 * @property int $blocked_by_user_id
 * @property string|null $caller_id
 * @property string|null $fingerprint_hash
 * @property string|null $ip_subnet_hash
 * @property string|null $caller_label
 * @property string|null $reason
 * @property string|null $source_call_uuid
 * @property \Carbon\Carbon|null $expires_at
 * @property \Carbon\Carbon|null $fingerprint_expires_at
 * @property int $blocked_attempts_count
 * @property \Carbon\Carbon|null $last_blocked_at
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 * @property-read \RingCode\Models\Doorbell|null $doorbell
 * @property-read \App\Models\Usuario $blockedBy
 */
class BlockedCaller extends Model
{
    protected $table = 'blocked_callers';

    protected $fillable = [
        'doorbell_id',
        'blocked_by_user_id',
        'caller_id',
        'fingerprint_hash',
        'ip_subnet_hash',
        'caller_label',
        'reason',
        'source_call_uuid',
        'expires_at',
        'fingerprint_expires_at',
        'blocked_attempts_count',
        'last_blocked_at',
    ];

    protected $casts = [
        'doorbell_id' => 'integer',
        'blocked_by_user_id' => 'integer',
        'expires_at' => 'datetime',
        'fingerprint_expires_at' => 'datetime',
        'blocked_attempts_count' => 'integer',
        'last_blocked_at' => 'datetime',
    ];

    /** @return BelongsTo<Doorbell, $this> */
    public function doorbell(): BelongsTo
    {
        return $this->belongsTo(Doorbell::class, 'doorbell_id');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function blockedBy(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'blocked_by_user_id');
    }

    /**
     * Filtra registros de bloqueo actualmente vigentes.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where(static function (Builder $sub): void {
            $sub->whereNull('expires_at')
                ->orWhere('expires_at', '>', now());
        });
    }

    public function isActive(): bool
    {
        return $this->expires_at === null || $this->expires_at->isFuture();
    }

    public function isFingerprintActive(): bool
    {
        if (! $this->isActive() || $this->fingerprint_hash === null || $this->fingerprint_hash === '') {
            return false;
        }

        return $this->fingerprint_expires_at === null || $this->fingerprint_expires_at->isFuture();
    }

    public function canManage(Usuario $user): bool
    {
        if ($this->doorbell_id !== null) {
            $doorbell = $this->doorbell;

            return $doorbell instanceof Doorbell && $doorbell->hasAccess($user);
        }

        return (int) $this->blocked_by_user_id === (int) $user->id;
    }
}
