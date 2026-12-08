<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Journal en ajout seul. Les lectures sont filtrées explicitement par organisation. */
class JournalAudit extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'journaux_audit';

    protected $guarded = ['id'];

    protected $casts = ['avant' => 'array', 'apres' => 'array', 'created_at' => 'datetime', 'par_administrateur_general' => 'boolean'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Le journal d\'audit est en ajout seul.'));
        static::deleting(fn () => throw new \LogicException('Le journal d\'audit est en ajout seul.'));
    }

    public function utilisateur()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function organisation()
    {
        return $this->belongsTo(Organisation::class);
    }
}
