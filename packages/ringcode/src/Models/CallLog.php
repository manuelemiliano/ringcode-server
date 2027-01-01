<?php

declare(strict_types=1);

namespace RingCode\Models;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $uuid
 * @property int $doorbell_id
 * @property string|null $visitor_device_id
 * @property string|null $visitor_fingerprint
 * @property string|null $caller_label
 * @property string|null $visitor_ip_hash
 * @property string|null $visitor_ip_subnet_hash
 * @property string $status
 * @property int|null $answered_by_user_id
 * @property string|null $snapshot_path
 * @property \Carbon\Carbon|null $started_at
 * @property \Carbon\Carbon|null $answered_at
 * @property \Carbon\Carbon|null $ended_at
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 * @property-read \RingCode\Models\Doorbell $doorbell
 * @property-read \App\Models\Usuario|null $answeredBy
 */
class CallLog extends Model
{
    public const STATUS_RINGING = 'ringing';
    public const STATUS_ANSWERED = 'answered';
    public const STATUS_ENDED = 'ended';
    public const STATUS_MISSED = 'missed';
    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'call_logs';

    protected $fillable = [
        'uuid',
        'doorbell_id',
        'visitor_device_id',
        'visitor_fingerprint',
        'caller_label',
        'visitor_ip_hash',
        'visitor_ip_subnet_hash',
        'status',
        'answered_by_user_id',
        'snapshot_path',
        'started_at',
        'answered_at',
        'ended_at',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'answered_at' => 'datetime',
        'ended_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(static function (self $call): void {
            if (empty($call->uuid)) {
                $call->uuid = (string) Str::uuid();
            }

            if ($call->started_at === null) {
                $call->started_at = now();
            }
        });
    }

    /** @return BelongsTo<Doorbell, $this> */
    public function doorbell(): BelongsTo
    {
        return $this->belongsTo(Doorbell::class, 'doorbell_id');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function answeredBy(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'answered_by_user_id');
    }

    public function isRinging(): bool
    {
        return $this->status === self::STATUS_RINGING;
    }

    public function isAnswered(): bool
    {
        return $this->status === self::STATUS_ANSWERED;
    }

    public function isActive(): bool
    {
        return in_array($this->status, [self::STATUS_RINGING, self::STATUS_ANSWERED], true);
    }

    public function snapshotUrl(): ?string
    {
        if ($this->snapshot_path === null || $this->snapshot_path === '') {
            return null;
        }

        $appUrl = config('app.url');
        if (is_string($appUrl) && $appUrl !== '') {
            return rtrim($appUrl, '/')."/api/v1/calls/{$this->uuid}/snapshot";
        }

        return url("/api/v1/calls/{$this->uuid}/snapshot");
    }
}
