{{--
    <x-staff.account-fields
        :roles="$this->creatableRoles"
        :role="$role"
        :departments="$this->departments"
        :requires-department="$this->roleRequiresDepartment"
        :supervisors="$this->supervisors"
        :team-balance="$this->teamBalance"
    />

    Name, email, role, department and supervisor fields for the add and edit
    staff pages, grouped into Personal information, System access and
    Organisation. Role comes before organisation because it decides whether
    a department and supervisor are needed.
    The inputs bind to the properties of App\Traits\StaffAccountForm.
    Pass role-locked with a reason to show the role but stop it being changed.
--}}
@props([
    'roles',
    'role',
    'departments',
    'requiresDepartment',
    'supervisors',
    'teamBalance',
    'roleLocked' => null,
])

<fieldset class="flex flex-col gap-6 rounded-xl border border-zinc-200 bg-white p-4 sm:p-6 dark:border-zinc-700 dark:bg-zinc-900">
    <legend class="sr-only">{{ __('Personal information') }}</legend>
    <div aria-hidden="true">
        <flux:heading size="lg">{{ __('Personal information') }}</flux:heading>
        <flux:text class="mt-0.5 text-sm">{{ __('Who this person is and where their invitation and notifications go.') }}</flux:text>
    </div>
    <div class="grid gap-6 sm:grid-cols-2">
        <flux:input wire:model="first_name" :label="__('First name')" required autofocus />
        <flux:input wire:model="last_name" :label="__('Last name')" required />
    </div>

    <flux:input wire:model.blur="email" :label="__('Email address')" type="email" required />
</fieldset>

<fieldset class="flex flex-col gap-6 rounded-xl border border-zinc-200 bg-white p-4 sm:p-6 dark:border-zinc-700 dark:bg-zinc-900">
    <legend class="sr-only">{{ __('System access') }}</legend>
    <div aria-hidden="true">
        <flux:heading size="lg">{{ __('System access') }}</flux:heading>
        <flux:text class="mt-0.5 text-sm">{{ __('What this person can see and do in PitoVault.') }}</flux:text>
    </div>
    <flux:radio.group wire:model.live="role" :label="__('Role')">
        @foreach ($roles as $roleOption)
            <flux:radio
                wire:key="role-{{ $roleOption->value }}"
                :value="$roleOption->value"
                :label="$roleOption->label()"
                :description="$roleOption->description()"
                :disabled="filled($roleLocked)"
            />
        @endforeach
    </flux:radio.group>

    @if (filled($roleLocked))
        <flux:text class="-mt-4 text-sm">{{ $roleLocked }}</flux:text>
    @endif
</fieldset>

@if ($requiresDepartment || ($role === App\Enums\RoleEnum::INVESTIGATOR->value && $supervisors->isNotEmpty()))
    <fieldset class="flex flex-col gap-6 rounded-xl border border-zinc-200 bg-white p-4 sm:p-6 dark:border-zinc-700 dark:bg-zinc-900">
        <legend class="sr-only">{{ __('Organisation') }}</legend>
        <div aria-hidden="true">
            <flux:heading size="lg">{{ __('Organisation') }}</flux:heading>
            <flux:text class="mt-0.5 text-sm">{{ __('Department and team, used when cases are assigned.') }}</flux:text>
        </div>
        @if ($requiresDepartment)
            <flux:field>
                <flux:label>{{ __('Department') }}</flux:label>
                <flux:select wire:model.live="department_id" :placeholder="__('Choose a department')" required>
                    @foreach ($departments as $department)
                        <flux:select.option wire:key="department-{{ $department->id }}" :value="$department->id">{{ $department->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:description>{{ __('Used to avoid assigning this person cases about their own department.') }}</flux:description>
                <flux:error name="department_id" />
            </flux:field>
        @endif

        @if ($role === App\Enums\RoleEnum::INVESTIGATOR->value && $supervisors->isNotEmpty())
            <flux:field>
                <flux:label badge="{{ __('Optional') }}">{{ __('Supervisor') }}</flux:label>
                <flux:select wire:model="supervisor_id">
                    <flux:select.option value="">{{ __('No supervisor yet') }}</flux:select.option>
                    @foreach ($supervisors as $supervisor)
                        <flux:select.option wire:key="supervisor-{{ $supervisor->id }}" :value="$supervisor->id">{{ $teamBalance->optionLabel($supervisor) }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:description>{{ __('Fair share is :fair investigators each. You can also change this later on the Teams page.', ['fair' => $teamBalance->fairShareLabel()]) }}</flux:description>
                <flux:error name="supervisor_id" />
            </flux:field>
        @endif
    </fieldset>
@endif
