<?php

namespace App\Policies;

use App\Enums\ReportStatusEnum;
use App\Models\Report;
use App\Models\User;

/**
 * Case-handling permissions for investigating staff.
 *
 * Admins and superadmins see and manage every case, including unassigned
 * ones. Supervisors see and manage only cases assigned to themselves or to
 * an investigator in their team. Investigators see and work only the cases
 * assigned to them.
 */
class ReportPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSupervisor() || $user->isInvestigator();
    }

    public function view(User $user, Report $report): bool
    {
        return $user->oversees($report) || $report->isAssignedTo($user);
    }

    /**
     * Turning automatic case assignment on or off is an admin task.
     */
    public function configureAutoAssignment(User $user): bool
    {
        return $user->isAdmin();
    }

    /**
     * Assigning and reassigning cases is a supervisory task, limited to the
     * cases the user oversees.
     */
    public function assign(User $user, Report $report): bool
    {
        return $user->oversees($report);
    }

    public function changePriority(User $user, Report $report): bool
    {
        return $user->oversees($report);
    }

    /**
     * Whoever oversees the case may make any valid transition. The assigned
     * investigator may move the case forward but not close or reopen it.
     */
    public function changeStatus(User $user, Report $report, ReportStatusEnum $target): bool
    {
        if (! $report->status->canTransitionTo($target)) {
            return false;
        }

        if ($user->oversees($report)) {
            return true;
        }

        return $report->isAssignedTo($user)
            && ! $report->status->transitionRequiresSupervisor($target);
    }

    public function addNote(User $user, Report $report): bool
    {
        return $this->view($user, $report);
    }

    /**
     * Everyone handling the case may write to the reporter while it is open.
     */
    public function sendMessage(User $user, Report $report): bool
    {
        return $report->isOpen() && $this->view($user, $report);
    }
}
