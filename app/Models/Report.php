<?php

namespace App\Models;

use App\Casts\EncryptedWithReportKey;
use App\Enums\ReportActivityTypeEnum;
use App\Enums\ReportCategoryEnum;
use App\Enums\ReportStatusEnum;
use App\Events\CaseUpdated;
use App\Support\Integrity\IntegrityChain;
use Carbon\CarbonInterface;
use Database\Factories\ReportFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class Report extends Model
{
    /** @use HasFactory<ReportFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /** @var array<int, int> */
    public const PRIORITIES = [1, 2, 3];

    /**
     * Characters used in case references: no 0/O or 1/I, so a reference
     * can be read out over the phone without confusion.
     */
    private const REFERENCE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /**
     * Mirror the column defaults so a freshly created model is usable
     * without reloading it from the database.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'submitted',
        'priority' => 2,
    ];

    protected $fillable = [
        'tracking_token',
        'category',
        'department_id',
        'status',
        'subject',
        'body',
        'incident_date',
        'incident_location',
        'organisation_involved',
        'contact_hint',
        'assigned_to',
        'internal_notes',
        'priority',
    ];

    protected function casts(): array
    {
        return [
            'category' => ReportCategoryEnum::class,
            'department_id' => 'integer',
            'subject' => EncryptedWithReportKey::class,
            'body' => EncryptedWithReportKey::class,
            'incident_date' => EncryptedWithReportKey::class,
            'incident_location' => EncryptedWithReportKey::class,
            'organisation_involved' => EncryptedWithReportKey::class,
            'contact_hint' => EncryptedWithReportKey::class,
            'internal_notes' => EncryptedWithReportKey::class,
            'status' => ReportStatusEnum::class,
            'priority' => 'integer',
            'assigned_to' => 'integer',
        ];
    }

    // ── Route key: random uuid instead of the numeric id ─────────────────

    /**
     * The numeric id stays the primary key; the uuid column is filled automatically
     * and used in URLs instead, so case links cannot be guessed or enumerated.
     *
     * @return array<int, string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /**
     * Fully random (version 4) so the identifier does not reveal when the report was filed.
     */
    public function newUniqueId(): string
    {
        return (string) Str::uuid();
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    // ── Boot: auto-generate tracking token and case reference ────────────

    protected static function booted(): void
    {
        static::creating(function (Report $report) {
            if (empty($report->tracking_token)) {
                $report->tracking_token = strtoupper(Str::random(8).'-'.Str::random(8));
            }

            if (empty($report->reference)) {
                $report->reference = self::generateUniqueReference();
            }
        });

        static::created(fn (Report $report): IntegritySeal => app(IntegrityChain::class)->seal($report));
    }

    /**
     * A short random reference such as WB-7K3QXM. Staff use it to refer to a
     * case; it reveals nothing about case volume and, unlike the tracking
     * token, gives no access to the public tracking page.
     */
    public static function generateUniqueReference(): string
    {
        do {
            $code = '';

            for ($i = 0; $i < 6; $i++) {
                $code .= self::REFERENCE_ALPHABET[random_int(0, strlen(self::REFERENCE_ALPHABET) - 1)];
            }

            $reference = 'WB-'.$code;
        } while (self::withTrashed()->where('reference', $reference)->exists());

        return $reference;
    }

    // ── Relationships ─────────────────────────────────────────────────────

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ReportAttachment::class)->orderBy('id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(ReportActivity::class)->latest()->latest('id');
    }

    /**
     * The conversation with the reporter, oldest first.
     */
    public function messages(): HasMany
    {
        return $this->hasMany(ReportMessage::class)->orderBy('id');
    }

    // ── Status helpers ────────────────────────────────────────────────────

    public function isOpen(): bool
    {
        return $this->status->isActive();
    }

    public function isClosed(): bool
    {
        return ! $this->status->isActive();
    }

    /**
     * When the case last reached each status, keyed by status value.
     * Submitted is the creation time; the rest come from the activity log.
     *
     * @return array<string, CarbonInterface>
     */
    public function statusTimeline(): array
    {
        $reachedAt = [ReportStatusEnum::SUBMITTED->value => $this->created_at];

        $this->activities()
            ->reorder()
            ->where('type', ReportActivityTypeEnum::STATUS_CHANGED)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['to_value', 'created_at'])
            ->each(function (ReportActivity $activity) use (&$reachedAt): void {
                $reachedAt[$activity->to_value] = $activity->created_at;
            });

        return $reachedAt;
    }

    /**
     * When the case moved into its current status. Uses the value added by
     * scopeWithStatusChangedAt() when present, so lists avoid extra queries.
     */
    public function statusChangedAt(): CarbonInterface
    {
        if ($this->getAttribute('status_changed_at') !== null) {
            return Date::parse($this->getAttribute('status_changed_at'));
        }

        return $this->statusTimeline()[$this->status->value] ?? $this->created_at;
    }

    /**
     * An open case whose status has not changed for the configured number of days.
     */
    public function isStale(): bool
    {
        return $this->isOpen()
            && $this->statusChangedAt()->lte(now()->subDays((int) config('pitovault.stale_case_days')));
    }

    /**
     * An open case where the reporter wrote the last message.
     */
    public function needsReply(): bool
    {
        if (! $this->isOpen()) {
            return false;
        }

        return array_key_exists('reply_needed', $this->attributes)
            ? (bool) $this->attributes['reply_needed']
            : (bool) $this->messages()->reorder()->latest('id')->value('from_reporter');
    }

    public function isAssignedTo(User $user): bool
    {
        return $this->assigned_to !== null && $this->assigned_to === $user->id;
    }

    /**
     * Whether the case is assigned to the supervisor or to an investigator in their team.
     */
    public function isAssignedToTeamOf(User $supervisor): bool
    {
        if ($this->assigned_to === null) {
            return false;
        }

        return $this->isAssignedTo($supervisor) || $this->assignee?->supervisor_id === $supervisor->id;
    }

    public function advance(): void
    {
        $timeline = ReportStatusEnum::timeline();
        $current = array_search($this->status, $timeline, strict: true);

        if ($current !== false && isset($timeline[$current + 1])) {
            $this->update(['status' => $timeline[$current + 1]]);
        }
    }

    // ── Case workflow actions (each one is recorded in the activity log) ──

    /**
     * Move the case to a new status. Authorization is the caller's job;
     * this only enforces that the transition itself is valid.
     */
    public function transitionTo(ReportStatusEnum $target, User $actor, ?string $reason = null): void
    {
        DB::transaction(function () use ($target, $actor, $reason): void {
            $this->lockForChange();

            if (! $this->status->canTransitionTo($target)) {
                throw new InvalidArgumentException(
                    "A report cannot move from {$this->status->label()} to {$target->label()}."
                );
            }

            $this->recordChange(
                type: ReportActivityTypeEnum::STATUS_CHANGED,
                actor: $actor,
                attributes: ['status' => $target],
                fromValue: $this->status->value,
                toValue: $target->value,
                body: $reason,
            );
        });
    }

    /**
     * Assign the case to a staff member, or pass null to unassign it.
     * An optional reason is kept in the case log, e.g. why someone from the
     * case's own department was chosen.
     */
    public function assignTo(?User $assignee, ?User $actor, ?string $reason = null): void
    {
        DB::transaction(function () use ($assignee, $actor, $reason): void {
            $this->lockForChange();

            if ($assignee?->id === $this->assigned_to) {
                return;
            }

            $this->recordChange(
                type: ReportActivityTypeEnum::ASSIGNED,
                actor: $actor,
                attributes: ['assigned_to' => $assignee?->id],
                fromValue: $this->assigned_to,
                toValue: $assignee?->id,
                body: $reason,
            );
        });
    }

    public function changePriority(int $priority, User $actor): void
    {
        if (! in_array($priority, self::PRIORITIES, strict: true)) {
            throw new InvalidArgumentException("Invalid priority [{$priority}].");
        }

        DB::transaction(function () use ($priority, $actor): void {
            $this->lockForChange();

            if ($priority === $this->priority) {
                return;
            }

            $this->recordChange(
                type: ReportActivityTypeEnum::PRIORITY_CHANGED,
                actor: $actor,
                attributes: ['priority' => $priority],
                fromValue: $this->priority,
                toValue: $priority,
            );
        });
    }

    public function addNote(string $body, User $actor): ReportActivity
    {
        return $this->activities()->create([
            'user_id' => $actor->id,
            'type' => ReportActivityTypeEnum::NOTE_ADDED,
            'body' => $body,
        ]);
    }

    /**
     * Update the report and write the matching activity entry atomically.
     * A null actor means the system made the change.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function recordChange(
        ReportActivityTypeEnum $type,
        ?User $actor,
        array $attributes,
        string|int|null $fromValue,
        string|int|null $toValue,
        ?string $body = null,
    ): void {
        $activity = DB::transaction(function () use ($type, $actor, $attributes, $fromValue, $toValue, $body): ReportActivity {
            $this->update($attributes);

            return $this->activities()->create([
                'user_id' => $actor?->id,
                'is_automatic' => $actor === null,
                'type' => $type,
                'from_value' => $fromValue,
                'to_value' => $toValue,
                'body' => $body,
            ]);
        });

        // Listeners run only once the surrounding transaction has committed.
        CaseUpdated::dispatch($this, $activity);
    }

    /**
     * Lock the row and reload the case-handling fields, so a change is checked
     * against the latest saved state rather than what this instance last saw.
     * Must be called inside a transaction.
     */
    private function lockForChange(): void
    {
        $latest = static::query()
            ->whereKey($this->getKey())
            ->lockForUpdate()
            ->firstOrFail(['status', 'assigned_to', 'priority']);

        $this->forceFill($latest->only(['status', 'assigned_to', 'priority']))->syncOriginalAttributes(['status', 'assigned_to', 'priority']);
    }

    // ── Priority helpers ──────────────────────────────────────────────────

    public static function labelForPriority(int $priority): string
    {
        return match ($priority) {
            1 => 'Low',
            3 => 'High',
            default => 'Medium',
        };
    }

    public function priorityLabel(): string
    {
        return self::labelForPriority($this->priority);
    }

    public function priorityColor(): string
    {
        return match ($this->priority) {
            1 => 'zinc',
            3 => 'red',
            default => 'amber',
        };
    }

    // ── Scopes ────────────────────────────────────────────────────────────

    public function scopeOpen($query)
    {
        return $query->whereNotIn('status', [
            ReportStatusEnum::RESOLVED->value,
            ReportStatusEnum::CLOSED->value,
        ]);
    }

    public function scopeClosed($query)
    {
        return $query->whereIn('status', [
            ReportStatusEnum::RESOLVED->value,
            ReportStatusEnum::CLOSED->value,
        ]);
    }

    public function scopeUnassigned($query)
    {
        return $query->whereNull('assigned_to');
    }

    /**
     * Cases held by a supervisor's team: the supervisor's own cases and those of
     * investigators currently in their team (the rule behind TeamCaseMetrics::TEAM_OF).
     */
    public function scopeAssignedToTeam(Builder $query, User $supervisor): Builder
    {
        return $query->whereIn('reports.assigned_to', User::query()
            ->select('id')
            ->whereKey($supervisor->id)
            ->orWhere('supervisor_id', $supervisor->id));
    }

    public function scopeForCategory($query, ReportCategoryEnum $category)
    {
        return $query->where('category', $category->value);
    }

    public function scopeHighPriority($query)
    {
        return $query->where('priority', 3);
    }

    /**
     * Add a status_changed_at column: when each case last changed status,
     * falling back to when it was submitted.
     */
    public function scopeWithStatusChangedAt(Builder $query): Builder
    {
        $lastStatusChange = self::lastStatusChangeQuery();

        return $query
            ->select('reports.*')
            ->selectRaw('COALESCE(('.$lastStatusChange->toSql().'), reports.created_at) as status_changed_at', $lastStatusChange->getBindings());
    }

    /**
     * Open cases whose status has not changed for the configured number of
     * days: the same rule as isStale(), for use in queries.
     */
    public function scopeStale(Builder $query): Builder
    {
        $lastStatusChange = self::lastStatusChangeQuery();

        return $query
            ->open()
            ->whereRaw(
                'COALESCE(('.$lastStatusChange->toSql().'), reports.created_at) <= ?',
                [...$lastStatusChange->getBindings(), now()->subDays((int) config('pitovault.stale_case_days'))],
            );
    }

    /**
     * Add a reply_needed column for needsReply(), so lists avoid a query per case.
     */
    public function scopeWithReplyNeeded(Builder $query): Builder
    {
        return $query->addSelect(['reply_needed' => self::lastMessageFromReporterQuery()]);
    }

    /**
     * Open cases where the reporter wrote the last message: the same rule as
     * needsReply(), for use in queries.
     */
    public function scopeReplyNeeded(Builder $query): Builder
    {
        return $query->open()->whereRaw('('.self::lastMessageFromReporterQuery()->toSql().')');
    }

    /**
     * Whether the reporter wrote the last message on each case, as a subquery
     * correlated on reports.id. It has no bindings.
     *
     * @return Builder<ReportMessage>
     */
    private static function lastMessageFromReporterQuery(): Builder
    {
        return ReportMessage::query()
            ->select('from_reporter')
            ->whereColumn('report_messages.report_id', 'reports.id')
            ->orderByDesc('id')
            ->limit(1);
    }

    /**
     * When each case last changed status, as a subquery correlated on reports.id.
     *
     * @return Builder<ReportActivity>
     */
    private static function lastStatusChangeQuery(): Builder
    {
        return ReportActivity::query()
            ->select('created_at')
            ->whereColumn('report_activities.report_id', 'reports.id')
            ->where('type', ReportActivityTypeEnum::STATUS_CHANGED->value)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(1);
    }

    /**
     * The cases a set of notifications refer to, keyed by uuid, limited to
     * the ones the given staff member may still see.
     *
     * @param  iterable<DatabaseNotification>  $notifications
     * @return Collection<string, Report>
     */
    public static function forNotifications(iterable $notifications, User $user): Collection
    {
        $uuids = collect($notifications)->pluck('data.report_uuid')->filter()->unique();

        if ($uuids->isEmpty()) {
            return collect();
        }

        return self::query()->visibleTo($user)->whereIn('uuid', $uuids)->get()->keyBy('uuid');
    }

    /**
     * Limit the query to reports the given staff member may see: admins see
     * every case (including unassigned ones), team supervisors the cases
     * assigned to them or their team, investigators only their own.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isAdmin()) {
            return $query;
        }

        if ($user->isTeamSupervisor()) {
            return $query->where(fn (Builder $query) => $query
                ->where('assigned_to', $user->id)
                ->orWhereIn('assigned_to', User::query()->select('id')->where('supervisor_id', $user->id)));
        }

        return $query->where('assigned_to', $user->id);
    }
}
