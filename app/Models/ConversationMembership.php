<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

class ConversationMembership extends Pivot
{
    protected $table = 'conversation_users';

    protected $casts = ['muted_until' => 'datetime', 'mute_sort_at' => 'datetime'];
}
