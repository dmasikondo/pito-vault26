<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        <flux:sidebar
            sticky
            collapsible
            id="app-sidebar"
            data-label-expand="{{ __('Expand sidebar') }}"
            data-label-collapse="{{ __('Collapse sidebar') }}"
            data-label-open="{{ __('Open menu') }}"
            data-label-close="{{ __('Close menu') }}"
            class="overflow-x-hidden border-e border-zinc-200 bg-zinc-50 print:hidden dark:border-zinc-700 dark:bg-zinc-900"
        >
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
                <flux:sidebar.collapse />
            </flux:sidebar.header>

            <flux:sidebar.nav>
                <x-sidebar-section :heading="__('Platform')">
                    <flux:sidebar.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>
                        {{ __('Dashboard') }}
                    </flux:sidebar.item>
                    <flux:sidebar.item
                        icon="bell"
                        :href="route('staff.notifications.index')"
                        :current="request()->routeIs('staff.notifications.*')"
                        :badge="auth()->user()->unreadNotifications()->count() ?: null"
                        wire:navigate
                    >
                        {{ __('Notifications') }}
                    </flux:sidebar.item>
                </x-sidebar-section>

                {{-- Case handling and staff management, shown per permission --}}
                @auth
                <x-sidebar-section :heading="__('Cases')">
                    @can('viewAny', App\Models\Report::class)
                        <flux:sidebar.item
                            icon="clipboard-document-list"
                            :href="route('staff.reports.index')"
                            :current="request()->routeIs('staff.reports.*')"
                            wire:navigate
                        >
                            {{ auth()->user()->isAdmin() ? __('All Reports') : (auth()->user()->isTeamSupervisor() ? __('Team Cases') : __('My Cases')) }}
                        </flux:sidebar.item>
                        <flux:sidebar.item
                            icon="chart-bar"
                            :href="route('staff.metrics')"
                            :current="request()->routeIs('staff.metrics')"
                            wire:navigate
                        >
                            {{ __('Metrics') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('viewAny', App\Models\User::class)
                        <flux:sidebar.item
                            icon="users"
                            :href="route('staff.users.index')"
                            :current="request()->routeIs('staff.users.*')"
                            wire:navigate
                        >
                            {{ __('Staff') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('manageTeams', App\Models\User::class)
                        <flux:sidebar.item
                            icon="user-group"
                            :href="route('staff.teams.index')"
                            :current="request()->routeIs('staff.teams.*')"
                            wire:navigate
                        >
                            {{ __('Teams') }}
                        </flux:sidebar.item>
                    @endcan

                    @can('viewAny', App\Models\IntegritySeal::class)
                        <flux:sidebar.item
                            icon="shield-check"
                            :href="route('staff.integrity')"
                            :current="request()->routeIs('staff.integrity')"
                            wire:navigate
                        >
                            {{ __('Integrity') }}
                        </flux:sidebar.item>
                    @endcan
                </x-sidebar-section>
                @endauth
            </flux:sidebar.nav>

            <flux:spacer />

            <flux:sidebar.nav>
                <flux:sidebar.item icon="folder-git-2" href="https://github.com/dmasikondo/pito-vault26" target="_blank">
                    {{ __('Repository') }}
                </flux:sidebar.item>

                <flux:sidebar.item icon="book-open-text" :href="config('pitovault.docs_url')" target="_blank">
                    {{ __('Documentation') }}
                </flux:sidebar.item>
                @if ($helpBackupUrl = \App\Support\HelpSite::backupUrl())
                    <flux:sidebar.item icon="lifebuoy" :href="$helpBackupUrl" target="_blank">
                        {{ __('Documentation (backup copy)') }}
                    </flux:sidebar.item>
                @endif

                @if (config('pitovault.ai.help_assistant_enabled'))
                    <flux:sidebar.item icon="chat-bubble-left-right" :href="route('help.ask')" target="_blank">
                        {{ __('Ask a question') }}
                    </flux:sidebar.item>
                @endif
            </flux:sidebar.nav>

            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->full_name" />
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="lg:hidden print:hidden">
            <flux:sidebar.toggle
                class="lg:hidden"
                icon="bars-2"
                inset="left"
                aria-controls="app-sidebar"
                aria-expanded="false"
            />

            <flux:spacer />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <flux:avatar
                                    :name="auth()->user()->full_name"
                                    :initials="auth()->user()->initials()"
                                />

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <flux:heading class="truncate">{{ auth()->user()->full_name }}</flux:heading>
                                    <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                            {{ __('Settings') }}
                        </flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item
                            as="button"
                            type="submit"
                            icon="arrow-right-start-on-rectangle"
                            class="w-full cursor-pointer"
                            data-test="logout-button"
                        >
                            {{ __('Log out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
