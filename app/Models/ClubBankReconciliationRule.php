<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClubBankReconciliationRule extends Model
{
    protected $fillable = [
        'club_id',
        'match_field',
        'match_value',
        'direction',
        'action',
        'category',
        'tax_sphere',
        'title_template',
        'hits_count',
        'created_by',
    ];

    public function club()
    {
        return $this->belongsTo(Club::class);
    }
}
