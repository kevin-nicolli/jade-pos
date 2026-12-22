<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    protected $fillable = [
        'user_id',
        'auditable_type',
        'auditable_id',
        'action',
        'reason',
        'before_json',
        'after_json',
    ];

    protected $casts = [
        'before_json' => 'array',
        'after_json' => 'array',
    ];

    public function auditable()
    {
        return $this->morphTo();
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function detailsSummary(int $limit = 160): string
    {
        $before = is_array($this->before_json) ? $this->before_json : [];
        $after = is_array($this->after_json) ? $this->after_json : [];

        if ($this->action === 'created') {
            $data = $after;
        } elseif ($this->action === 'deleted') {
            $data = $before;
        } else {
            $data = [];
            foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $key) {
                $old = $before[$key] ?? null;
                $new = $after[$key] ?? null;
                if ($old !== $new) {
                    $data[$key] = $new;
                }
            }
        }

        if ($data === []) {
            return '—';
        }

        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return \Illuminate\Support\Str::limit($json ?: '—', $limit);
    }
}
