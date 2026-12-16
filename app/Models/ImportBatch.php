<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class ImportBatch extends Model
{
    use BelongsToOrganization;

    protected $table = 'imports';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['private_path', 'file_hash', 'revision_hash', 'entitlements'];

    protected $casts = ['counts' => 'array', 'entitlements' => 'array', 'summary' => 'array', 'uploaded_at' => 'immutable_datetime', 'expires_at' => 'immutable_datetime', 'purge_at' => 'immutable_datetime', 'confirmed_at' => 'immutable_datetime', 'purged_at' => 'immutable_datetime'];

    public function rows()
    {
        return $this->hasMany(ImportRow::class, 'import_id');
    }

    public function preview(): array
    {
        return ['id' => $this->id, 'state' => $this->state, 'revision' => $this->revision, 'expires_at' => $this->expires_at->toIso8601String(), 'entity_type' => $this->entity_type, 'sheet_name' => $this->sheet_name, 'counts' => $this->counts, 'can_confirm' => $this->state === 'ready' && $this->counts['error'] === 0 && $this->counts['create'] > 0];
    }
}
