<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ServiceCategory extends Model
{
    use HasFactory, SoftDeletes, BelongsToOrganization;

    protected $fillable = ['name'];

    protected $casts = [];

    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'service_category_service')
            ->withTimestamps();
    }
}
