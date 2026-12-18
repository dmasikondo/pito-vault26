<?php

namespace App\Traits;

use App\Actions\Staff\ChangeStaffAccountStatus;
use App\Actions\Staff\CreateStaffMember;
use App\Actions\Staff\ResetStaffSignIn;
use App\Models\Report;
use App\Models\User;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Throwable;

/**
 * Account actions shared by the Livewire pages that show <x-staff.member-menu>
 * and <x-staff.account-action-modal>. Every action is confirmed first:
 * confirmAccountAction() opens the confirmation modal and
 * performAccountAction() carries it out. Both check permission on the server.
 *
 * Accounts are looked up by uuid so the numeric user ids never appear in the page.
 */
trait ManagesStaffAccounts
{
    /**
     * The action waiting for confirmation: deactivate, reactivate, resend or reset.
     */
    #[Locked]
    public string $accountAction = '';

    #[Locked]
    public string $accountActionUuid = '';

    /** Why the last action could not be completed, shown in the error modal. */
    #[Locked]
    public string $accountActionError = '';

    /**
     * The policy ability each action needs.
     *
     * @var array<string, string>
     */
    private const ACCOUNT_ACTION_ABILITIES = [
        'deactivate' => 'deactivate',
        'reactivate' => 'deactivate',
        'resend' => 'resendInvitation',
        'reset' => 'editStaffAccount',
    ];

    public function confirmAccountAction(string $action, string $userUuid): void
    {
        $user = $this->findStaffAccount($userUuid);

        if ($reason = $this->accountActionRefusal($action, $user)) {
            $this->showAccountActionError($reason);

            return;
        }

        $this->accountAction = $action;
        $this->accountActionUuid = $user->uuid;
        unset($this->accountActionTarget, $this->accountActionOpenCases);

        Flux::modal('staff-account-action')->show();
    }

    public function performAccountAction(
        ChangeStaffAccountStatus $changeStaffAccountStatus,
        CreateStaffMember $createStaffMember,
        ResetStaffSignIn $resetStaffSignIn,
    ): void {
        $action = $this->accountAction;
        $user = $this->findStaffAccount($this->accountActionUuid);

        $this->cancelAccountAction();
        Flux::modal('staff-account-action')->close();

        if ($reason = $this->accountActionRefusal($action, $user)) {
            $this->showAccountActionError($reason);

            return;
        }

        try {
            $message = match ($action) {
                'deactivate' => $this->deactivateAccount($user, $changeStaffAccountStatus),
                'reactivate' => $this->reactivateAccount($user, $changeStaffAccountStatus),
                'resend' => $this->resendAccountInvitation($user, $createStaffMember),
                'reset' => $this->resetAccountSignIn($user, $resetStaffSignIn),
            };
        } catch (Throwable $exception) {
            report($exception);

            $this->showAccountActionError(match ($action) {
                'resend' => __('The invitation to :email could not be sent. Check the mail settings or try again in a few minutes.', ['email' => $user->email]),
                'reset' => __('Sign-in was reset, but the set-password email to :email could not be sent. Check the mail settings and reset sign-in again.', ['email' => $user->email]),
                default => __('Something went wrong and the account was not changed. Try again.'),
            });

            return;
        }

        unset($this->accountActionTarget, $this->accountActionOpenCases);

        Flux::toast(variant: 'success', text: $message);
    }

    public function cancelAccountAction(): void
    {
        $this->accountAction = '';
        $this->accountActionUuid = '';
    }

    /**
     * The account the confirmation modal is about.
     */
    #[Computed]
    public function accountActionTarget(): ?User
    {
        if ($this->accountActionUuid === '') {
            return null;
        }

        return User::with('roles')->where('uuid', $this->accountActionUuid)->first();
    }

    /**
     * Open cases still assigned to the account being deactivated. They stay
     * assigned and need reassigning, so the confirmation lists them.
     *
     * @return Collection<int, Report>
     */
    #[Computed]
    public function accountActionOpenCases(): Collection
    {
        if ($this->accountAction !== 'deactivate' || $this->accountActionTarget === null) {
            return new Collection;
        }

        return $this->accountActionTarget->assignedReports()
            ->open()
            ->orderByDesc('priority')
            ->latest()
            ->get();
    }

    /**
     * Why the viewer may not take this action on this account, or null when they may.
     */
    private function accountActionRefusal(string $action, User $user): ?string
    {
        $ability = self::ACCOUNT_ACTION_ABILITIES[$action] ?? null;

        if ($ability === null || Auth::user()->cannot($ability, $user)) {
            return __('You do not have permission to do this.');
        }

        return match (true) {
            $action === 'deactivate' && ! $user->is_active => __(':name is already deactivated.', ['name' => $user->full_name]),
            $action === 'reactivate' && $user->is_active => __(':name is already active.', ['name' => $user->full_name]),
            default => null,
        };
    }

    private function showAccountActionError(string $reason): void
    {
        $this->accountActionError = $reason;

        Flux::modal('staff-account-error')->show();
    }

    private function deactivateAccount(User $user, ChangeStaffAccountStatus $changeStaffAccountStatus): string
    {
        $changeStaffAccountStatus->deactivate($user, Auth::user());

        return __(':name has been deactivated and signed out.', ['name' => $user->full_name]);
    }

    private function reactivateAccount(User $user, ChangeStaffAccountStatus $changeStaffAccountStatus): string
    {
        $changeStaffAccountStatus->reactivate($user, Auth::user());

        return __(':name can sign in again.', ['name' => $user->full_name]);
    }

    private function resendAccountInvitation(User $user, CreateStaffMember $createStaffMember): string
    {
        $createStaffMember->resendInvitation($user, Auth::user());

        return __('Set-password link sent to :email.', ['email' => $user->email]);
    }

    /**
     * For someone who lost their phone or passkey and can no longer sign in.
     */
    private function resetAccountSignIn(User $user, ResetStaffSignIn $resetStaffSignIn): string
    {
        $resetStaffSignIn->handle($user, Auth::user());

        return __('Sign-in reset. A set-password link was sent to :email.', ['email' => $user->email]);
    }

    /**
     * A malformed value is treated as not found rather than sent to the uuid column,
     * which the database would reject.
     */
    private function findStaffAccount(string $userUuid): User
    {
        if (! Str::isUuid($userUuid)) {
            throw (new ModelNotFoundException)->setModel(User::class);
        }

        return User::with('roles')->where('uuid', $userUuid)->firstOrFail();
    }
}
