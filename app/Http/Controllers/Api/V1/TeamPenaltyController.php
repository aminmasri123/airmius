<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ClubFinanceEntry;
use App\Models\ClubMoneyAccount;
use App\Models\Event;
use App\Models\GuardianChildRelationship;
use App\Models\Team;
use App\Models\TeamFee;
use App\Models\TeamPenaltyRule;
use App\Models\User;
use App\Support\AppNotification;
use App\Support\ClubAuditLog;
use App\Support\ClubFinanceWorkspaceReadiness;
use App\Support\ClubPermissions;
use App\Support\TeamRoles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TeamPenaltyController extends Controller
{
    public function index(Request $request, Team $team)
    {
        $this->ensureCanViewTeamPenalties($request, $team);

        $data = $request->validate([
            'event_id' => ['nullable', 'integer', 'exists:events,id'],
            'status' => ['nullable', Rule::in(['open', 'paid', 'cancelled'])],
            'category' => ['nullable', Rule::in(['penalty', 'deposit', 'expense', 'payment'])],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'search' => ['nullable', 'string', 'max:120'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $event = null;
        if (! empty($data['event_id'])) {
            $event = Event::query()
                ->where('team_id', $team->id)
                ->findOrFail($data['event_id']);
        }

        $canManage = $this->canManageTeamCashbox($request->user(), $team);
        $visibleUserIds = $canManage ? null : $this->visibleUserIdsForViewer($request->user(), $team);

        $baseQuery = $team->fees()
            ->when($event, fn ($query) => $query->where('event_id', $event->id))
            ->when(! $canManage, fn ($query) => $query->whereIn('user_id', $visibleUserIds));

        $incomeTotals = (clone $baseQuery)
            ->where('category', '!=', 'expense')
            ->selectRaw('status, COUNT(*) as count, SUM(amount) as amount')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        $expensePaidAmount = (float) ((clone $baseQuery)
            ->where('category', 'expense')
            ->where('status', 'paid')
            ->sum('amount') ?? 0);

        $paidIncomeAmount = (float) ($incomeTotals->get('paid')?->amount ?? 0);
        $openIncomeAmount = (float) ($incomeTotals->get('open')?->amount ?? 0);

        $search = trim((string) ($data['search'] ?? ''));
        $perPage = (int) ($data['per_page'] ?? 50);

        $filteredQuery = (clone $baseQuery)
            ->with(['member:id,name,email,profile_photo_path', 'collector:id,name,email', 'penaltyRule'])
            ->when(! empty($data['status']), fn ($query) => $query->where('status', $data['status']))
            ->when(! empty($data['category']), fn ($query) => $query->where('category', $data['category']))
            ->when($canManage && ! empty($data['user_id']), fn ($query) => $query->where('user_id', $data['user_id']))
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.$search.'%';
                $query->where(function ($sub) use ($like): void {
                    $sub->where('note', 'like', $like)
                        ->orWhere('cancel_reason', 'like', $like)
                        ->orWhereHas('member', fn ($m) => $m->where('name', 'like', $like))
                        ->orWhereHas('penaltyRule', fn ($r) => $r->where('title', 'like', $like));
                });
            })
            ->latest('id');

        $paginator = $filteredQuery->paginate($perPage);

        return response()->json([
            'data' => [
                'can_manage' => $canManage,
                'money_accounts' => $canManage && ClubFinanceWorkspaceReadiness::ready()
                    ? ClubMoneyAccount::where('club_id', $team->club_id)->where('team_id', $team->id)->get(['id', 'name', 'type']) : [],
                'event' => $event ? [
                    'id' => $event->id,
                    'title' => $event->title,
                    'uses_penalty_catalog' => $event->uses_penalty_catalog,
                ] : null,
                'rules' => $team->penaltyRules()
                    ->orderBy('sort_order')
                    ->orderBy('title')
                    ->get()
                    ->map(fn (TeamPenaltyRule $rule) => $this->rulePayload($rule))
                    ->values(),
                'fees' => collect($paginator->items())
                    ->map(fn (TeamFee $fee) => $this->feePayload($fee))
                    ->values(),
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                ],
                'summary' => [
                    'open_amount' => round($openIncomeAmount, 2),
                    'paid_amount' => round($paidIncomeAmount, 2),
                    'expense_amount' => round($expensePaidAmount, 2),
                    'cashbox_balance' => round($paidIncomeAmount - $expensePaidAmount, 2),
                    'open_count' => (int) ($incomeTotals->get('open')?->count ?? 0),
                ],
            ],
        ]);
    }

    public function storeRule(Request $request, Team $team)
    {
        $this->ensureCanManageTeamCashbox($request, $team);

        $rule = $team->penaltyRules()->create($this->validatedRuleData($request));

        if ($team->club_id) {
            ClubAuditLog::record($team->club, $request->user(), 'club.team_penalty_rule.created', $rule, [
                'team_id' => $team->id,
                'title' => $rule->title,
            ]);
        }

        return response()->json(['data' => $this->rulePayload($rule)], 201);
    }

    public function updateRule(Request $request, Team $team, TeamPenaltyRule $penaltyRule)
    {
        $this->ensureRuleBelongsToTeam($team, $penaltyRule);
        $this->ensureCanManageTeamCashbox($request, $team);

        $penaltyRule->update($this->validatedRuleData($request, updating: true));

        if ($team->club_id) {
            ClubAuditLog::record($team->club, $request->user(), 'club.team_penalty_rule.updated', $penaltyRule, [
                'team_id' => $team->id,
                'title' => $penaltyRule->title,
                'is_active' => $penaltyRule->is_active,
            ]);
        }

        return response()->json(['data' => $this->rulePayload($penaltyRule->refresh())]);
    }

    public function destroyRule(Request $request, Team $team, TeamPenaltyRule $penaltyRule)
    {
        $this->ensureRuleBelongsToTeam($team, $penaltyRule);
        $this->ensureCanManageTeamCashbox($request, $team);

        $penaltyRule->update(['is_active' => false]);

        if ($team->club_id) {
            ClubAuditLog::record($team->club, $request->user(), 'club.team_penalty_rule.deactivated', $penaltyRule, [
                'team_id' => $team->id,
                'title' => $penaltyRule->title,
            ]);
        }

        return response()->json(['data' => $this->rulePayload($penaltyRule->refresh())]);
    }

    public function storeFee(Request $request, Team $team)
    {
        $this->ensureCanManageTeamCashbox($request, $team);

        $data = $request->validate([
            'category' => ['nullable', Rule::in(['penalty', 'deposit', 'expense'])],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'user_ids' => ['nullable', 'array', 'min:1', 'max:100'],
            'user_ids.*' => ['integer', 'distinct', 'exists:users,id'],
            'event_id' => ['nullable', 'integer', 'exists:events,id'],
            'penalty_rule_id' => ['nullable', 'integer', 'exists:team_penalty_rules,id'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'minutes' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'note' => ['nullable', 'string', 'max:2000'],
            'due_date' => ['nullable', 'date'],
            'account' => ['nullable', Rule::in(['cash', 'bank'])],
            'club_money_account_id' => ['nullable', 'integer'],
        ]);

        $category = $data['category'] ?? 'penalty';

        $targetUserIds = [];
        if (! empty($data['user_ids']) && is_array($data['user_ids'])) {
            $targetUserIds = array_values(array_unique(array_map('intval', $data['user_ids'])));
        } elseif (! empty($data['user_id'])) {
            $targetUserIds = [(int) $data['user_id']];
        } elseif ($category === 'expense') {
            $targetUserIds = [(int) $request->user()->id];
        }

        abort_if($targetUserIds === [], 422, 'Bitte mindestens ein Mitglied auswählen.');

        if ($category !== 'expense') {
            $memberCount = $team->users()->whereIn('users.id', $targetUserIds)->count();
            abort_unless($memberCount === count($targetUserIds), 422, 'Mindestens ein ausgewähltes Mitglied gehört nicht zu diesem Team.');
        }

        $event = null;
        if (! empty($data['event_id'])) {
            $event = Event::query()
                ->where('team_id', $team->id)
                ->findOrFail($data['event_id']);

            abort_unless($event->uses_penalty_catalog, 422, 'Dieses Event arbeitet nicht mit Strafkatalog.');
            $eligibleCount = $event->participantRecords()
                ->whereIn('user_id', $targetUserIds)
                ->whereIn('status', ['yes', 'late'])
                ->distinct('user_id')
                ->count('user_id');
            abort_unless(
                $eligibleCount === count($targetUserIds),
                422,
                'Strafen aus einem Event können nur an anwesende oder verspätete Teilnehmer vergeben werden.'
            );
        }

        $rule = null;
        if ($category === 'penalty' && ! empty($data['penalty_rule_id'])) {
            $rule = TeamPenaltyRule::query()->where('team_id', $team->id)->findOrFail($data['penalty_rule_id']);
            abort_unless($rule->is_active, 422, 'Diese Strafregel ist nicht aktiv.');
        }

        $amount = $rule
            ? $rule->calculateAmount($data['minutes'] ?? null, isset($data['amount']) ? (float) $data['amount'] : null)
            : round((float) ($data['amount'] ?? 0), 2);

        abort_if($amount <= 0 && (! $rule || $rule->calculation_type !== 'item'), 422, 'Betrag muss größer als 0 sein.');

        $note = trim((string) ($data['note'] ?? ''));
        if ($rule && $rule->calculation_type === 'item' && $rule->unit_label) {
            $note = trim($note === '' ? $rule->unit_label : $note.' - '.$rule->unit_label);
        }

        $isImmediateExpense = $category === 'expense';
        $today = now()->toDateString();

        $createdFees = DB::transaction(function () use ($team, $request, $data, $targetUserIds, $event, $rule, $category, $amount, $note, $isImmediateExpense, $today) {
            $created = [];
            foreach ($targetUserIds as $memberId) {
                $fee = $team->fees()->create([
                    'event_id' => $event?->id,
                    'user_id' => $memberId,
                    'collector_id' => $request->user()->id,
                    'penalty_rule_id' => $rule?->id,
                    'category' => $category,
                    'amount' => $amount,
                    'currency' => 'EUR',
                    'status' => $isImmediateExpense ? 'paid' : 'open',
                    'note' => $note !== '' ? $note : ($rule?->title ?? ($category === 'expense' ? 'Teamkassen-Ausgabe' : ($category === 'deposit' ? 'Einzahlung' : null))),
                    'due_date' => $isImmediateExpense ? null : ($data['due_date'] ?? null),
                    'paid_at' => $isImmediateExpense ? $today : null,
                ]);

                if ($isImmediateExpense && $team->club_id && $amount > 0 && ClubFinanceWorkspaceReadiness::ready()) {
                    Team::whereKey($team->id)->lockForUpdate()->firstOrFail();
                    $account = ! empty($data['club_money_account_id'])
                        ? ClubMoneyAccount::where('club_id', $team->club_id)->where('team_id', $team->id)->findOrFail($data['club_money_account_id'])
                        : ClubMoneyAccount::firstOrCreate([
                            'club_id' => $team->club_id,
                            'team_id' => $team->id,
                            'type' => $data['account'] ?? 'cash',
                        ], ['name' => $team->name.' '.(($data['account'] ?? 'cash') === 'cash' ? 'Kasse' : 'Bank')]);

                    $entry = ClubFinanceEntry::create([
                        'club_id' => $team->club_id,
                        'team_id' => $team->id,
                        'club_department_id' => $team->club_department_id,
                        'user_id' => $request->user()->id,
                        'type' => 'expense',
                        'account' => $account->type,
                        'club_money_account_id' => $account->id,
                        'category' => 'team_cashbox_expense',
                        'title' => $team->name.' | '.$fee->note,
                        'amount' => $fee->amount,
                        'booked_on' => $today,
                        'reference' => 'TEAM-EXPENSE-'.$fee->id,
                    ]);
                    $fee->forceFill(['club_finance_entry_id' => $entry->id])->save();
                }

                if ($team->club_id) {
                    ClubAuditLog::record($team->club, $request->user(), 'club.team_fee.created', $fee, [
                        'team_id' => $team->id,
                        'category' => $category,
                        'amount' => $fee->amount,
                        'member_id' => $memberId,
                    ]);
                }

                $created[] = $fee;
            }

            return $created;
        });

        if ($category === 'penalty') {
            foreach ($createdFees as $fee) {
                $this->notifyPenaltyAssigned($team, $fee, $request->user());
            }
        }

        $payloads = collect($createdFees)
            ->map(fn (TeamFee $fee) => $this->feePayload($fee->load(['member', 'collector', 'penaltyRule'])))
            ->values();

        if ($payloads->count() === 1) {
            return response()->json(['data' => $payloads->first()], 201);
        }

        return response()->json([
            'data' => $payloads->first(),
            'items' => $payloads,
            'created_count' => $payloads->count(),
        ], 201);
    }

    public function markFeePaid(Request $request, Team $team, TeamFee $fee)
    {
        $this->ensureFeeBelongsToTeam($team, $fee);
        $this->ensureCanManageTeamCashbox($request, $team);

        $data = $request->validate([
            'account' => ['nullable', Rule::in(['cash', 'bank'])],
            'paid_on' => ['nullable', 'date'],
            'club_money_account_id' => ['nullable', 'integer'],
        ]);
        if (! ClubFinanceWorkspaceReadiness::ready()) {
            $fee->update(['status' => 'paid', 'collector_id' => $request->user()->id, 'paid_at' => now()->toDateString()]);

            return response()->json(['data' => $this->feePayload($fee->load(['member', 'collector', 'penaltyRule']))]);
        }
        $fee = DB::transaction(function () use ($fee, $team, $request, $data) {
            $fee = TeamFee::whereKey($fee->id)->lockForUpdate()->firstOrFail();
            if ($fee->status === 'paid') {
                return $fee;
            }
            abort_unless($fee->status === 'open', 422);
            $date = $data['paid_on'] ?? now()->toDateString();
            if ($team->club_id && $fee->amount > 0) {
                abort_unless($fee->currency === 'EUR', 422, 'Vereinskassen unterstützen derzeit EUR.');
                Team::whereKey($team->id)->lockForUpdate()->firstOrFail();
                $account = ! empty($data['club_money_account_id'])
                    ? ClubMoneyAccount::where('club_id', $team->club_id)->where('team_id', $team->id)->findOrFail($data['club_money_account_id'])
                    : ClubMoneyAccount::firstOrCreate([
                        'club_id' => $team->club_id, 'team_id' => $team->id,
                        'type' => $data['account'] ?? 'cash',
                    ], ['name' => $team->name.' '.(($data['account'] ?? 'cash') === 'cash' ? 'Kasse' : 'Bank')]);
                $entry = ClubFinanceEntry::create([
                    'club_id' => $team->club_id, 'team_id' => $team->id,
                    'club_department_id' => $team->club_department_id,
                    'user_id' => $request->user()->id, 'type' => $fee->category === 'expense' ? 'expense' : 'income',
                    'account' => $account->type, 'club_money_account_id' => $account->id, 'category' => $fee->category === 'expense' ? 'team_cashbox_expense' : 'team_penalty',
                    'title' => $team->name.' | '.$fee->note,
                    'amount' => $fee->amount, 'booked_on' => $date,
                    'reference' => 'TEAM-FEE-'.$fee->id,
                ]);
                $fee->club_finance_entry_id = $entry->id;
            }
            $fee->fill(['status' => 'paid', 'collector_id' => $request->user()->id, 'paid_at' => $date])->save();
            if ($team->club_id) {
                ClubAuditLog::record($team->club, $request->user(), 'club.team_fee.paid', $fee, [
                    'team_id' => $team->id, 'finance_entry_id' => $fee->club_finance_entry_id,
                ]);
            }

            return $fee;
        });

        return response()->json(['data' => $this->feePayload($fee->load(['member', 'collector', 'penaltyRule']))]);
    }

    public function cancelFee(Request $request, Team $team, TeamFee $fee)
    {
        $this->ensureFeeBelongsToTeam($team, $fee);
        $this->ensureCanManageTeamCashbox($request, $team);

        $data = $request->validate([
            'cancel_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $fee = DB::transaction(function () use ($fee, $team, $request, $data) {
            $fee = TeamFee::whereKey($fee->id)->lockForUpdate()->firstOrFail();
            if ($fee->status === 'paid' && $fee->club_finance_entry_id) {
                abort(422, 'Eine bezahlte Strafe muss vor der Stornierung erstattet werden.');
            }
            $reason = trim((string) ($data['cancel_reason'] ?? ''));
            $fee->update([
                'status' => 'cancelled',
                'collector_id' => $request->user()->id,
                'cancel_reason' => $reason !== '' ? $reason : null,
            ]);

            if ($team->club_id) {
                ClubAuditLog::record($team->club, $request->user(), 'club.team_fee.cancelled', $fee, [
                    'team_id' => $team->id,
                    'cancel_reason' => $fee->cancel_reason,
                ]);
            }

            return $fee;
        });

        return response()->json(['data' => $this->feePayload($fee->load(['member', 'collector', 'penaltyRule']))]);
    }

    public function refundFee(Request $request, Team $team, TeamFee $fee)
    {
        abort_unless(ClubFinanceWorkspaceReadiness::ready(), 503);
        $this->ensureFeeBelongsToTeam($team, $fee);
        $this->ensureCanManageTeamCashbox($request, $team);
        $data = $request->validate(['refunded_on' => ['required', 'date']]);
        $fee = DB::transaction(function () use ($fee, $team, $request, $data) {
            $fee = TeamFee::whereKey($fee->id)->lockForUpdate()->firstOrFail();
            if ($fee->status === 'cancelled' && $fee->club_finance_entry_id && ClubFinanceEntry::where('reversal_of_id', $fee->club_finance_entry_id)->exists()) {
                return $fee;
            }
            abort_unless($fee->status === 'paid' && $fee->club_finance_entry_id, 422);
            $original = ClubFinanceEntry::findOrFail($fee->club_finance_entry_id);
            ClubFinanceEntry::create([
                'club_id' => $original->club_id, 'user_id' => $request->user()->id,
                'team_id' => $original->team_id, 'club_department_id' => $original->club_department_id,
                'club_money_account_id' => $original->club_money_account_id,
                'type' => $original->type === 'expense' ? 'income' : 'expense', 'account' => $original->account, 'category' => 'team_penalty_refund',
                'title' => $original->title, 'amount' => $original->amount,
                'booked_on' => $data['refunded_on'], 'reference' => 'TEAM-FEE-REFUND-'.$fee->id,
                'reversal_of_id' => $original->id,
            ]);
            $fee->update(['status' => 'cancelled', 'collector_id' => $request->user()->id]);
            ClubAuditLog::record($team->club, $request->user(), 'club.team_fee.refunded', $fee, [
                'team_id' => $team->id, 'finance_entry_id' => $fee->club_finance_entry_id,
            ]);

            return $fee;
        });

        return response()->json(['data' => $this->feePayload($fee->load(['member', 'collector', 'penaltyRule']))]);
    }

    private function validatedRuleData(Request $request, bool $updating = false): array
    {
        return $request->validate([
            'title' => [$updating ? 'sometimes' : 'required', 'string', 'max:255'],
            'trigger' => ['sometimes', Rule::in(TeamPenaltyRule::TRIGGERS)],
            'calculation_type' => ['sometimes', Rule::in(TeamPenaltyRule::CALCULATION_TYPES)],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'currency' => ['sometimes', Rule::in(['EUR'])],
            'threshold_minutes' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'max_amount' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'unit_label' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
        ]);
    }

    /** @return list<int> */
    private function visibleUserIdsForViewer(User $user, Team $team): array
    {
        $childIds = GuardianChildRelationship::query()
            ->where('status', GuardianChildRelationship::STATUS_ACCEPTED)
            ->where('guardian_user_id', $user->id)
            ->when($team->club_id, fn ($query) => $query->where('club_id', $team->club_id))
            ->pluck('child_user_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return array_values(array_unique(array_merge([(int) $user->id], $childIds)));
    }

    private function notifyPenaltyAssigned(Team $team, TeamFee $fee, User $actor): void
    {
        $recipientIds = [];
        if ((int) $fee->user_id !== (int) $actor->id) {
            $recipientIds[] = (int) $fee->user_id;
        }

        $guardianIds = GuardianChildRelationship::query()
            ->where('status', GuardianChildRelationship::STATUS_ACCEPTED)
            ->where('child_user_id', $fee->user_id)
            ->when($team->club_id, fn ($query) => $query->where('club_id', $team->club_id))
            ->whereNotNull('guardian_user_id')
            ->pluck('guardian_user_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        foreach ($guardianIds as $guardianId) {
            if ($guardianId !== (int) $actor->id) {
                $recipientIds[] = $guardianId;
            }
        }

        $recipientIds = array_values(array_unique($recipientIds));
        if ($recipientIds === []) {
            return;
        }

        $label = $fee->note ?: 'Teamstrafe';
        $amountLabel = $fee->amount > 0
            ? number_format((float) $fee->amount, 2, ',', '.').' '.$fee->currency
            : 'Sachstrafe';

        foreach ($recipientIds as $recipientId) {
            AppNotification::send($recipientId, 'team.penalty_assigned', [
                'title' => $team->name.': Neue Buchung in der Teamkasse',
                'body' => $label.' ('.$amountLabel.')',
                'team_id' => $team->id,
                'team_fee_id' => $fee->id,
                'member_id' => $fee->user_id,
                'amount' => $fee->amount,
                'currency' => $fee->currency,
            ]);
        }
    }

    private function ensureCanViewTeamPenalties(Request $request, Team $team): void
    {
        abort_unless(
            Team::visibleTo($request->user())->whereKey($team->id)->exists(),
            404
        );
    }

    private function ensureCanManageTeamCashbox(Request $request, Team $team): void
    {
        abort_unless($this->canManageTeamCashbox($request->user(), $team), 403);
    }

    private function canManageTeamCashbox(User $user, Team $team): bool
    {
        return ClubPermissions::allowsForTeam($team, $user, ClubPermissions::TEAM_CASHBOX_MANAGE)
            || (! ClubPermissions::explicitlyDenies($team->club, $user, ClubPermissions::TEAM_CASHBOX_MANAGE)
                && ($user->can('update', $team)
                    || TeamRoles::hasAnyRole($team, $user, TeamRoles::TEAM_FINANCE_ROLES)));
    }

    private function ensureRuleBelongsToTeam(Team $team, TeamPenaltyRule $rule): void
    {
        abort_unless($rule->team_id === $team->id, 404);
    }

    private function ensureFeeBelongsToTeam(Team $team, TeamFee $fee): void
    {
        abort_unless($fee->team_id === $team->id, 404);
    }

    private function rulePayload(TeamPenaltyRule $rule): array
    {
        return [
            'id' => $rule->id,
            'team_id' => $rule->team_id,
            'title' => $rule->title,
            'trigger' => $rule->trigger,
            'calculation_type' => $rule->calculation_type,
            'amount' => $rule->amount,
            'currency' => $rule->currency,
            'threshold_minutes' => $rule->threshold_minutes,
            'max_amount' => $rule->max_amount,
            'unit_label' => $rule->unit_label,
            'description' => $rule->description,
            'is_active' => $rule->is_active,
            'sort_order' => $rule->sort_order,
        ];
    }

    private function feePayload(TeamFee $fee): array
    {
        return [
            'club_finance_entry_id' => $fee->club_finance_entry_id,
            'id' => $fee->id,
            'team_id' => $fee->team_id,
            'user_id' => $fee->user_id,
            'collector_id' => $fee->collector_id,
            'penalty_rule_id' => $fee->penalty_rule_id,
            'event_id' => $fee->event_id,
            'category' => $fee->category,
            'amount' => $fee->amount,
            'currency' => $fee->currency,
            'status' => $fee->status,
            'note' => $fee->note,
            'cancel_reason' => $fee->cancel_reason,
            'due_date' => $fee->due_date?->toDateString(),
            'paid_at' => $fee->paid_at?->toDateString(),
            'member' => $fee->relationLoaded('member') && $fee->member ? [
                'id' => $fee->member->id,
                'name' => $fee->member->name,
                'email' => $fee->member->email,
            ] : null,
            'collector' => $fee->relationLoaded('collector') && $fee->collector ? [
                'id' => $fee->collector->id,
                'name' => $fee->collector->name,
                'email' => $fee->collector->email,
            ] : null,
            'rule' => $fee->relationLoaded('penaltyRule') && $fee->penaltyRule
                ? $this->rulePayload($fee->penaltyRule)
                : null,
        ];
    }
}
