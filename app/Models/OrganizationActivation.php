<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class OrganizationActivation extends Model
{
    use BelongsToOrganization;

    public const NOT_REACHED = 'not_reached';

    public const RECORDED = 'recorded';

    /** Completed before the milestone existed; its date is unknown and must stay null. */
    public const PREEXISTING_UNKNOWN = 'preexisting_unknown';

    protected $table = 'organization_activation';

    protected $guarded = [];

    protected $casts = ['first_completed_at' => 'immutable_datetime', 'public_link_accessed_at' => 'immutable_datetime'];
}
