{{--
    <x-staff.account-action-modal
        :action="$accountAction"
        :member="$this->accountActionTarget"
        :open-cases="$this->accountActionOpenCases"
        :error="$accountActionError"
    />

    The confirmation modal for staff account actions (deactivate, reactivate,
    resend invitation, reset sign-in) and the modal that explains when one
    could not be done. Both are opened from App\Traits\ManagesStaffAccounts;
    the confirm button calls performAccountAction().
--}}
@props(['action', 'member', 'openCases', 'error'])

@php
    $passwordBroker = config('auth.defaults.passwords');
    $linkLifetime = Carbon\CarbonInterval::minutes((int) config("auth.passwords.{$passwordBroker}.expire", 60))->cascade()->forHumans();
@endphp

<flux:modal name="staff-account-action" class="w-[calc(100vw-2rem)] max-w-md">
    @if ($member !== null && $action !== '')
        <div class="flex flex-col gap-5">
            <div class="flex items-start gap-3">
                <div @class([
                    'flex size-10 shrink-0 items-center justify-center rounded-full',
                    'bg-red-100 text-red-600 dark:bg-red-950/50 dark:text-red-300' => in_array($action, ['deactivate', 'reset'], strict: true),
                    'bg-brand-50 text-brand-700 dark:bg-brand-950/40 dark:text-brand-300' => ! in_array($action, ['deactivate', 'reset'], strict: true),
                ])>
                    <flux:icon :name="match ($action) {
                        'deactivate' => 'no-symbol',
                        'reactivate' => 'arrow-path',
                        'resend' => 'paper-airplane',
                        default => 'key',
                    }" variant="outline" class="size-5" />
                </div>

                <div class="min-w-0 flex-1">
                    <flux:heading size="lg">
                        {{ match ($action) {
                            'deactivate' => __('Deactivate :name?', ['name' => $member->full_name]),
                            'reactivate' => __('Reactivate :name?', ['name' => $member->full_name]),
                            'resend' => __('Resend the invitation?'),
                            default => __('Reset sign-in for :name?', ['name' => $member->full_name]),
                        } }}
                    </flux:heading>

                    <div class="mt-2 flex flex-col gap-2">
                        @switch($action)
                            @case('deactivate')
                                <flux:text>{{ __('They lose access to PitoVault straight away and are signed out on every device.') }}</flux:text>
                                <flux:text>{{ __('Their reports, case notes and account history are kept. You can reactivate the account later.') }}</flux:text>
                                @break
                            @case('reactivate')
                                <flux:text>{{ __('They can sign in again with their existing password and second sign-in step.') }}</flux:text>
                                @if ($member->last_login_at === null)
                                    <flux:text>{{ __('They never accepted their invitation. Resend it once the account is active again.') }}</flux:text>
                                @endif
                                @break
                            @case('resend')
                                <flux:text>
                                    {{ __('A new set-password link will be emailed to :email. It works for :lifetime and replaces any earlier link.', ['email' => $member->email, 'lifetime' => $linkLifetime]) }}
                                </flux:text>
                                @break
                            @default
                                <flux:text>{{ __('They will be signed out. Their password, authenticator app and passkeys will stop working, and they will get an email to set a new password.') }}</flux:text>
                        @endswitch
                    </div>
                </div>
            </div>

            @if ($action === 'deactivate' && $openCases->isNotEmpty())
                <flux:callout icon="exclamation-triangle" color="amber">
                    <flux:callout.heading>
                        {{ trans_choice('{1} They hold :count open case|[2,*] They hold :count open cases', $openCases->count(), ['count' => $openCases->count()]) }}
                    </flux:callout.heading>
                    <flux:callout.text>{{ __('The cases stay assigned to them. Reassign each one from its case page so it keeps moving.') }}</flux:callout.text>
                    <ul class="mt-2 flex flex-col gap-1 text-sm">
                        @foreach ($openCases->take(5) as $case)
                            <li wire:key="deactivate-case-{{ $case->id }}" class="flex min-w-0 items-baseline gap-2">
                                <flux:link :href="route('staff.reports.show', $case)" wire:navigate class="shrink-0 font-mono">{{ $case->reference }}</flux:link>
                                <span class="truncate text-zinc-600 dark:text-zinc-400">{{ $case->category->label() }}</span>
                            </li>
                        @endforeach
                    </ul>
                    @if ($openCases->count() > 5)
                        <flux:callout.text class="mt-1">{{ __('and :count more, listed on their profile.', ['count' => $openCases->count() - 5]) }}</flux:callout.text>
                    @endif
                </flux:callout>
            @endif

            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <flux:modal.close>
                    <flux:button variant="ghost" class="w-full sm:w-auto" wire:click="cancelAccountAction">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button
                    :variant="in_array($action, ['deactivate', 'reset'], strict: true) ? 'danger' : 'primary'"
                    class="w-full sm:w-auto"
                    wire:click="performAccountAction"
                    wire:loading.attr="disabled"
                    wire:target="performAccountAction"
                >
                    {{ match ($action) {
                        'deactivate' => __('Deactivate account'),
                        'reactivate' => __('Reactivate account'),
                        'resend' => __('Send invitation'),
                        default => __('Reset sign-in'),
                    } }}
                </flux:button>
            </div>
        </div>
    @endif
</flux:modal>

<flux:modal name="staff-account-error" class="w-[calc(100vw-2rem)] max-w-md">
    <div class="flex flex-col gap-5">
        <div class="flex items-start gap-3">
            <div class="flex size-10 shrink-0 items-center justify-center rounded-full bg-red-100 text-red-600 dark:bg-red-950/50 dark:text-red-300">
                <flux:icon.exclamation-triangle variant="outline" class="size-5" />
            </div>
            <div class="min-w-0 flex-1">
                <flux:heading size="lg">{{ __('That could not be done') }}</flux:heading>
                <flux:text class="mt-2" role="alert">{{ $error }}</flux:text>
            </div>
        </div>
        <div class="flex justify-end">
            <flux:modal.close>
                <flux:button variant="primary" class="w-full sm:w-auto">{{ __('OK') }}</flux:button>
            </flux:modal.close>
        </div>
    </div>
</flux:modal>
