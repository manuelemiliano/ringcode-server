<?php

declare(strict_types=1);

namespace RingCode\Models;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $uuid
 * @property int $owner_id
 * @property int|null $parent_doorbell_id
 * @property string|null $unit_label
 * @property string $name
 * @property string $type
 * @property string $asset_category
 * @property string $qr_hash
 * @property array<string, mixed>|null $qr_style_config
 * @property bool $geofence_enabled
 * @property float|null $lat
 * @property float|null $lng
 * @property int $radius_meters
 * @property \Carbon\Carbon|null $paused_until
 * @property string|null $pause_message
 * @property bool $is_indefinitely_paused
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 * @property-read \App\Models\Usuario $owner
 * @property-read \RingCode\Models\Doorbell|null $parentDoorbell
 * @property-read Collection<int, \RingCode\Models\Doorbell> $units
 * @property-read Collection<int, \RingCode\Models\DoorbellMember> $memberRecords
 * @property-read Collection<int, \App\Models\Usuario> $members
 * @property-read Collection<int, \RingCode\Models\Invitation> $invitations
 * @property-read Collection<int, \RingCode\Models\CallLog> $callLogs
 * @property-read Collection<int, \RingCode\Models\BlockedCaller> $blockedCallers
 */
class Doorbell extends Model
{
    public const TYPE_INDIVIDUAL = 'individual';
    public const TYPE_CONDOMINIUM = 'condominium';

    protected $table = 'doorbells';

    protected $fillable = [
        'uuid',
        'owner_id',
        'parent_doorbell_id',
        'unit_label',
        'name',
        'type',
        'asset_category',
        'qr_hash',
        'qr_style_config',
        'geofence_enabled',
        'lat',
        'lng',
        'radius_meters',
        'paused_until',
        'pause_message',
        'is_indefinitely_paused',
    ];

    protected $casts = [
        'qr_style_config' => 'array',
        'geofence_enabled' => 'boolean',
        'lat' => 'float',
        'lng' => 'float',
        'radius_meters' => 'integer',
        'paused_until' => 'datetime',
        'is_indefinitely_paused' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(static function (self $doorbell): void {
            if (empty($doorbell->uuid)) {
                $doorbell->uuid = (string) Str::uuid();
            }

            if (empty($doorbell->qr_hash)) {
                $doorbell->qr_hash = self::generateUniqueQrHash();
            }
        });
    }

    public static function generateUniqueQrHash(): string
    {
        do {
            $hash = bin2hex(random_bytes(16));
        } while (self::query()->where('qr_hash', $hash)->exists());

        return $hash;
    }

    /** @return BelongsTo<Usuario, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'owner_id');
    }

    /** @return BelongsTo<Doorbell, $this> */
    public function parentDoorbell(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_doorbell_id');
    }

    /** @return HasMany<Doorbell, $this> */
    public function units(): HasMany
    {
        return $this->hasMany(self::class, 'parent_doorbell_id')->orderBy('unit_label');
    }

    /** @return HasMany<DoorbellMember, $this> */
    public function memberRecords(): HasMany
    {
        return $this->hasMany(DoorbellMember::class, 'doorbell_id');
    }

    /** @return BelongsToMany<Usuario, $this> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(Usuario::class, 'doorbell_members', 'doorbell_id', 'user_id')
            ->withPivot(['role', 'created_at']);
    }

    /** @return HasMany<Invitation, $this> */
    public function invitations(): HasMany
    {
        return $this->hasMany(Invitation::class, 'doorbell_id');
    }

    /** @return HasMany<CallLog, $this> */
    public function callLogs(): HasMany
    {
        return $this->hasMany(CallLog::class, 'doorbell_id')->orderByDesc('started_at');
    }

    /** @return HasMany<BlockedCaller, $this> */
    public function blockedCallers(): HasMany
    {
        return $this->hasMany(BlockedCaller::class, 'doorbell_id')->orderByDesc('created_at');
    }

    public function isCondominium(): bool
    {
        return $this->type === self::TYPE_CONDOMINIUM;
    }

    public function isUnit(): bool
    {
        return $this->parent_doorbell_id !== null;
    }

    public function isOwner(Usuario $user): bool
    {
        return (int) $this->owner_id === (int) $user->id;
    }

    public function hasAccess(Usuario $user): bool
    {
        if ($this->isOwner($user)) {
            return true;
        }

        return $this->memberRecords()
            ->where('user_id', $user->id)
            ->exists();
    }

    public function isPaused(): bool
    {
        if ($this->is_indefinitely_paused) {
            return true;
        }

        if ($this->paused_until !== null && $this->paused_until->isFuture()) {
            return true;
        }

        return false;
    }

    public function activePauseMessage(): ?string
    {
        if (! $this->isPaused()) {
            return null;
        }

        return $this->pause_message ?: 'Este timbre se encuentra pausado temporalmente.';
    }

    public function qrUrl(): string
    {
        $rawPrefix = config('ringcode.public_qr_prefix', 'q');
        $prefix = trim(is_string($rawPrefix) && $rawPrefix !== '' ? $rawPrefix : 'q', '/');

        return url("/{$prefix}/{$this->qr_hash}");
    }

    /**
     * Devuelve todos los IDs de usuarios que deben recibir timbrado para este timbre.
     *
     * @return list<int>
     */
    public function notifiableUserIds(): array
    {
        /** @var list<int> $memberIds */
        $memberIds = $this->memberRecords()
            ->pluck('user_id')
            ->map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0)
            ->filter(static fn (int $id): bool => $id > 0)
            ->values()
            ->all();

        $all = array_merge([(int) $this->owner_id], $memberIds);

        return array_values(array_unique($all));
    }
}
