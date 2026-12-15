<?php

namespace App\Models;

use App\Observers\SupportTicketObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[ObservedBy([SupportTicketObserver::class])]
class SupportTicket extends Model
{
    use HasFactory;

    protected $hidden = ['submission_id', 'submission_hash'];

    protected $fillable = [
        'submission_id',
        'submission_hash',
        'user_id',
        'club_id',
        'club_department_id',
        'team_id',
        'assigned_to',
        'name',
        'email',
        'subject',
        'message',
        'category',
        'priority',
        'status',
        'is_confidential',
        'is_anonymous',
        'allow_follow_up',
        'safety_report_type',
        'confidential_case_group',
        'responsible_user_id',
        'conflict_user_ids',
        'protective_action_summary',
        'affected_person_reference',
        'report_source',
        'confidential_at',
        'last_reply_at',
        'response_sla_target_minutes',
        'response_due_at',
        'first_response_at',
        'sla_target_minutes',
        'sla_policy_version',
        'due_at',
        'escalated_at',
        'resolved_at',
        'admin_note',
        'withdrawn_at',
        'requester_hidden_at',
    ];

    protected function casts(): array
    {
        return [
            'last_reply_at' => 'datetime',
            'withdrawn_at' => 'datetime',
            'requester_hidden_at' => 'datetime',
            'response_due_at' => 'datetime',
            'first_response_at' => 'datetime',
            'due_at' => 'datetime',
            'escalated_at' => 'datetime',
            'resolved_at' => 'datetime',
            'is_confidential' => 'boolean',
            'is_anonymous' => 'boolean',
            'allow_follow_up' => 'boolean',
            'confidential_at' => 'datetime',
            'conflict_user_ids' => 'array',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function club()
    {
        return $this->belongsTo(Club::class);
    }

    public function department()
    {
        return $this->belongsTo(ClubDepartment::class, 'club_department_id');
    }

    public function team()
    {
        return $this->belongsTo(Team::class);
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function responsibleUser()
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }

    public function confidentialAudits()
    {
        return $this->hasMany(SupportTicketConfidentialAudit::class);
    }

    public function messages()
    {
        return $this->hasMany(SupportTicketMessage::class)->orderBy('id');
    }
}
