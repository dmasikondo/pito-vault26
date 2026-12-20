<?php

namespace App\Enums;

enum ReportStatusEnum: string
{
    case SUBMITTED = 'submitted';
    case RECEIVED = 'received';
    case UNDER_REVIEW = 'under_review';
    case INVESTIGATING = 'investigating';
    case RESOLVED = 'resolved';
    case CLOSED = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::SUBMITTED => __('Submitted'),
            self::RECEIVED => __('Received'),
            self::UNDER_REVIEW => __('Under Review'),
            self::INVESTIGATING => __('Investigating'),
            self::RESOLVED => __('Resolved'),
            self::CLOSED => __('Closed'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::SUBMITTED => 'zinc',
            self::RECEIVED => 'blue',
            self::UNDER_REVIEW => 'amber',
            self::INVESTIGATING => 'violet',
            self::RESOLVED => 'green',
            self::CLOSED => 'zinc',
        };
    }

    /**
     * A plain explanation of the stage, shown to reporters on the tracking page.
     */
    public function reporterDescription(): string
    {
        return match ($this) {
            self::SUBMITTED => __('Your report has been sent and is waiting to be picked up by staff.'),
            self::RECEIVED => __('A member of staff has opened your report.'),
            self::UNDER_REVIEW => __('Staff are assessing the information to decide on the next steps.'),
            self::INVESTIGATING => __('A formal investigation is under way.'),
            self::RESOLVED => __('The investigation is complete and the case has been concluded.'),
            self::CLOSED => __('The case has been closed. This can happen when a report is a duplicate, outside our remit, or cannot be taken further.'),
        };
    }

    /**
     * A short note on what the stage means for case handlers, shown on the staff case page.
     */
    public function staffDescription(): string
    {
        return match ($this) {
            self::SUBMITTED => 'Waiting to be opened by a case handler.',
            self::RECEIVED => 'Opened by staff. Waiting for the review to begin.',
            self::UNDER_REVIEW => 'Assess the report and decide whether to investigate or close it.',
            self::INVESTIGATING => 'Formal investigation under way. Record findings in the case log.',
            self::RESOLVED => 'Concluded with a recorded outcome. Can be reopened if new information arrives.',
            self::CLOSED => 'Closed without resolution. Can be reopened for review.',
        };
    }

    public function isActive(): bool
    {
        return ! in_array($this, [self::RESOLVED, self::CLOSED]);
    }

    /**
     * Statuses a case may move to from this status.
     *
     * Forward steps follow the timeline; any open case may be closed
     * (dismissed without resolution); resolved or closed cases may be
     * reopened for further work.
     *
     * @return array<int, self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::SUBMITTED => [self::RECEIVED, self::CLOSED],
            self::RECEIVED => [self::UNDER_REVIEW, self::CLOSED],
            self::UNDER_REVIEW => [self::INVESTIGATING, self::CLOSED],
            self::INVESTIGATING => [self::RESOLVED, self::CLOSED],
            self::RESOLVED => [self::INVESTIGATING],
            self::CLOSED => [self::UNDER_REVIEW],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), strict: true);
    }

    /**
     * Closing a case or reopening a finished one is a supervisory decision;
     * investigators may only move their own cases forward.
     */
    public function transitionRequiresSupervisor(self $target): bool
    {
        return $target === self::CLOSED || ! $this->isActive();
    }

    /** Ordered steps for the timeline (all statuses in workflow order). */
    public static function timeline(): array
    {
        return [
            self::SUBMITTED,
            self::RECEIVED,
            self::UNDER_REVIEW,
            self::INVESTIGATING,
            self::RESOLVED,
        ];
    }
}
