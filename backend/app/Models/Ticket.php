<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Ticket extends Model
{
    protected $guarded = [];
    protected $casts = [
        'additional_details' => 'array', 'environment' => 'array', 'resolved_at' => 'datetime',
        'closed_at' => 'datetime', 'target_date' => 'date:Y-m-d',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function tags()
    {
        return $this->belongsToMany(Tag::class, 'ticket_tags');
    }
}
