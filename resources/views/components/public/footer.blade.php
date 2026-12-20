<footer class="bg-zinc-950 py-8 text-sm text-zinc-400">
    <div class="mx-auto flex max-w-6xl flex-col gap-4 px-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
        <p class="flex items-center gap-2">
            <x-app-logo-icon class="size-4 text-brand-400" />
            {{ __('PitoVault, open-source whistleblowing infrastructure') }}
        </p>
        <nav aria-label="{{ __('Footer') }}" class="flex flex-wrap gap-x-5 gap-y-2">
            <a href="{{ route('home') }}" class="hover:text-white">{{ __('Home') }}</a>
            <a href="{{ route('report.create') }}" class="hover:text-white">{{ __('Submit a report') }}</a>
            <a href="{{ route('report.track') }}" class="hover:text-white">{{ __('Track a report') }}</a>
            <a href="{{ route('login') }}" class="hover:text-white">{{ __('Staff login') }}</a>
            <a href="{{ config('pitovault.docs_url') }}" class="hover:text-white" rel="noopener" target="_blank">{{ __('Help') }}</a>
            @if ($helpBackupUrl = \App\Support\HelpSite::backupUrl())
                <a href="{{ $helpBackupUrl }}" class="hover:text-white">{{ __('Help (backup copy)') }}</a>
            @endif
            @if (config('pitovault.ai.help_assistant_enabled'))
                <a href="{{ route('help.ask') }}" class="hover:text-white">{{ __('Ask a question') }}</a>
            @endif
            <a href="https://github.com/dmasikondo/pito-vault26" class="hover:text-white" rel="noopener" target="_blank">{{ __('Source code') }}</a>
        </nav>
    </div>
</footer>
