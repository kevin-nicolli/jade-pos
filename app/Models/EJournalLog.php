<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Setting\Entities\Setting;

class EJournalLog extends Model
{
    const UPDATED_AT = null;

    protected $fillable = [
        'terminal_id',
        'event_type',
        'reference_type',
        'reference_id',
        'payload_json',
        'user_id',
        'created_at',
    ];

    protected $casts = [
        'reference_id' => 'integer',
        'payload_json' => 'array',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => false);
        static::deleting(fn () => false);
    }

    public function terminal()
    {
        return $this->belongsTo(Setting::class, 'terminal_id', 'id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
