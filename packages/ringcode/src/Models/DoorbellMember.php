<?php

declare(strict_types=1);

namespace RingCode\Models;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $doorbell_id
 * @property int $user_id
 * @property string $role
 * @property \Carbon\Carbon|null $created_at
 * @property-read \RingCode\Models\Doorbell $doorbell
 * @property-read \App\Models\Usuario $user
 */
class DoorbellMember extends Model
{
    public const ROLE_OWNER = 'owner';
    public const ROLE_MEMBER = 'member';

    public $timestamps = false;

    protected $table = 'doorbell_members';

    protected $fillable = [
        'doorbell_id',
        'user_id',
        'role',
        'created_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    /** @return BelongsTo<Doorbell, $this> */
    public function doorbell(): BelongsTo
    {
        return $this->belongsTo(Doorbell::class, 'doorbell_id');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'user_id');
    }
}
