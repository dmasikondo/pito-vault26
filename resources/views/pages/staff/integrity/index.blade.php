<?php

use App\Enums\IntegrityProblemKindEnum;
use App\Enums\IntegrityRecordTypeEnum;
use App\Models\IntegritySeal;
use App\Support\Integrity\IntegrityCheckHistory;
use App\Support\Integrity\IntegrityCheckRunner;
use App\Support\Integrity\IntegrityMonitoring;
use Flux\Flux;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Record integrity')] class extends Component {
    use WithPagination;

    /** Case reference, seal number or words in the finding. */
    #[Url(as: 'q')]
    public string $search = '';

    /** An IntegrityRecordTypeEnum value, "chain" for findings about the chain itself, or empty. */
    #[Url]
    public string $type = '';

    /** An IntegrityProblemKindEnum value, or empty. */
    #[Url]
    public string $kind = '';

    /** reports: findings grouped by case reference | list: every finding in seal order. */
    #[Url]
    public string $view = 'reports';

    /** Why the last check from this page could not run, shown in the error modal. */
    #[Locked]
    public string $checkError = '';

    /** Only one check started from this page at a time; a check only reads, so this is about load. */
    private const LOCK = 'integrity-check-page';

    /** No completed check for this long means the daily check is overdue. */
    private const OVERDUE_HOURS = 26;

    public function mount(): void
    {
        $this->authorize('viewAny', IntegritySeal::class);

        if (! in_array($this->view, ['reports', 'list'], true)) {
            $this->view = 'reports';
        }
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'type', 'kind', 'view'], true)) {
            $this->resetPage('findings');
            $this->resetPage('groups');
        }
    }

    public function filterBy(string $filter, string $value): void
    {
        if (in_array($filter, ['type', 'kind'], true)) {
            $this->{$filter} = $this->{$filter} === $value ? '' : $value;
            $this->updated($filter);
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'type', 'kind');
        $this->updated('search');
    }

    /**
     * Run the existing chain check now. With $includeFiles it also reads every
     * evidence file. Nothing is changed by a check.
     */
    public function runCheck(IntegrityCheckRunner $runner, bool $includeFiles = false): void
    {
        $this->authorize('viewAny', IntegritySeal::class);
        Flux::modal('confirm-file-check')->close();

        $lock = Cache::lock(self::LOCK, 3600);

        if (! $lock->get()) {
            $this->showCheckError(__('A check started from this page is already running. Wait for it to finish, then refresh the page.'));

            return;
        }

        try {
            ['result' => $result] = $runner->run($includeFiles, Auth::user(), IntegrityCheckHistory::SOURCE_PAGE);
        } catch (Throwable $exception) {
            report($exception);
            $this->forgetCheck();
            $this->showCheckError(__('The check could not be completed, so no result was recorded as current. The failure is listed in the verification history. Try again, and tell your technical administrator if it keeps failing.'));

            return;
        } finally {
            $lock->release();
        }

        $this->forgetCheck();
        $this->resetPage('findings');
        $this->resetPage('groups');

        $result->passed()
            ? Flux::toast(variant: 'success', text: __('Check complete. All :count sealed records are unchanged.', ['count' => number_format($result->sealsChecked)]))
            : Flux::toast(variant: 'danger', text: trans_choice('Check complete. :count discrepancy was found.|Check complete. :count discrepancies were found.', count($result->problems), ['count' => count($result->problems)]));
    }

    private function showCheckError(string $message): void
    {
        $this->checkError = $message;

        Flux::modal('integrity-check-error')->show();
    }

    private function forgetCheck(): void
    {
        unset($this->lastCheck, $this->runs, $this->status, $this->latestSeal, $this->allProblems, $this->recordSummary);
    }

    // ── Data ──────────────────────────────────────────────────────────────

    /**
     * The latest completed check, from this page, the command line or the daily schedule.
     *
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function lastCheck(): ?array
    {
        return app(IntegrityCheckHistory::class)->latest();
    }

    /**
     * Recent runs, newest first, including runs that did not complete.
     *
     * @return list<array<string, mixed>>
     */
    #[Computed]
    public function runs(): array
    {
        return app(IntegrityCheckHistory::class)->runs();
    }

    /**
     * The overall state. A failed check stays failed until a later check
     * passes; a run that did not complete or a missing daily check never
     * shows as verified.
     *
     * @return array{state: 'verified'|'failed'|'attention'|'unchecked', reason: ?string}
     */
    #[Computed]
    public function status(): array
    {
        $check = $this->lastCheck;
        $lastRun = $this->runs[0] ?? null;
        $lastRunFailed = ($lastRun['outcome'] ?? null) === 'error';

        return match (true) {
            $check === null && ! $lastRunFailed => ['state' => 'unchecked', 'reason' => null],
            $check !== null && $check['problems'] !== [] => ['state' => 'failed', 'reason' => $lastRunFailed ? 'incomplete' : null],
            $lastRunFailed => ['state' => 'attention', 'reason' => 'incomplete'],
            Date::parse($check['checked_at'])->lessThan(now()->subHours(self::OVERDUE_HOURS)) => ['state' => 'attention', 'reason' => 'overdue'],
            default => ['state' => 'verified', 'reason' => null],
        };
    }

    /**
     * The newest seal in the chain as it stands now (not only at the last check).
     */
    #[Computed]
    public function latestSeal(): ?IntegritySeal
    {
        return IntegritySeal::query()->orderByDesc('sequence')->first(['sequence', 'hash', 'sealed_at']);
    }

    #[Computed]
    public function schedule(): ?array
    {
        return app(IntegrityMonitoring::class)->schedule();
    }

    /**
     * Every finding of the latest check, labelled for display.
     *
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function allProblems(): Collection
    {
        return collect($this->lastCheck['problems'] ?? [])->values()->map(fn (array $problem, int $index): array => [
            ...$problem,
            'index' => $index,
            'kind_enum' => IntegrityProblemKindEnum::tryFrom((string) ($problem['kind'] ?? '')),
            'type_enum' => IntegrityRecordTypeEnum::tryFrom((string) ($problem['record_type'] ?? '')),
            // Findings saved before they were labelled have no kind.
            'labelled' => array_key_exists('kind', $problem),
        ]);
    }

    /**
     * Whether the latest check labelled its findings (checks saved before
     * labelling existed only have the sentences).
     */
    #[Computed]
    public function labelled(): bool
    {
        return $this->allProblems->isEmpty() || $this->allProblems->every(fn (array $problem): bool => $problem['labelled']);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function filteredProblems(): Collection
    {
        $search = mb_strtolower(trim($this->search));

        return $this->allProblems
            ->when($this->type === 'chain', fn (Collection $problems) => $problems->filter(fn (array $problem): bool => $problem['labelled'] && $problem['type_enum'] === null))
            ->when(IntegrityRecordTypeEnum::tryFrom($this->type), fn (Collection $problems, IntegrityRecordTypeEnum $type) => $problems->filter(fn (array $problem): bool => $problem['type_enum'] === $type))
            ->when(IntegrityProblemKindEnum::tryFrom($this->kind), fn (Collection $problems, IntegrityProblemKindEnum $kind) => $problems->filter(fn (array $problem): bool => $problem['kind_enum'] === $kind))
            ->when($search !== '', fn (Collection $problems) => $problems->filter(fn (array $problem): bool => str_contains(mb_strtolower(implode(' ', [
                $problem['message'],
                $problem['case_reference'] ?? '',
                isset($problem['sequence']) ? '#'.$problem['sequence'] : '',
            ])), $search)))
            ->values();
    }

    /**
     * Finding counts per record type, chain-wide findings as "chain".
     *
     * @return array<string, int>
     */
    #[Computed]
    public function typeCounts(): array
    {
        return $this->allProblems
            ->filter(fn (array $problem): bool => $problem['labelled'])
            ->countBy(fn (array $problem): string => $problem['type_enum']?->value ?? 'chain')
            ->all();
    }

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function kindCounts(): array
    {
        return $this->allProblems
            ->filter(fn (array $problem): bool => $problem['kind_enum'] !== null)
            ->countBy(fn (array $problem): string => $problem['kind_enum']->value)
            ->all();
    }

    /**
     * Findings in seal order, a page at a time.
     */
    #[Computed]
    public function findingsPage(): LengthAwarePaginator
    {
        return $this->paginate($this->filteredProblems, 25, 'findings');
    }

    /**
     * Findings grouped by case reference, largest groups first; findings not
     * tied to a report come last. A page of groups at a time.
     */
    #[Computed]
    public function groupsPage(): LengthAwarePaginator
    {
        $groups = $this->filteredProblems
            ->groupBy(fn (array $problem): string => $problem['case_reference'] ?? '')
            ->map(fn (Collection $problems, string $reference): array => [
                'reference' => $reference === '' ? null : $reference,
                'report_uuid' => $problems->first()['report_uuid'] ?? null,
                'problems' => $problems->values(),
                'types' => $problems->countBy(fn (array $problem): string => $problem['type_enum']?->label() ?? ($problem['labelled'] ? __('Chain and seals') : __('Not labelled'))),
            ])
            ->sortBy([fn (array $a, array $b): int => ($a['reference'] === null) <=> ($b['reference'] === null), fn (array $a, array $b): int => $b['problems']->count() <=> $a['problems']->count()])
            ->values();

        return $this->paginate($groups, 10, 'groups');
    }

    /**
     * When each listed seal was sealed, for the findings on screen.
     *
     * @param  iterable<array<string, mixed>>  $problems
     * @return array<int, string>
     */
    public function sealTimes(iterable $problems): array
    {
        $sequences = collect($problems)->pluck('sequence')->filter()->unique()->values();

        return $sequences->isEmpty() ? [] : IntegritySeal::query()
            ->whereIn('sequence', $sequences)
            ->get(['sequence', 'sealed_at'])
            ->mapWithKeys(fn (IntegritySeal $seal): array => [$seal->sequence => $seal->sealed_at->format('j M Y, H:i')])
            ->all();
    }

    /**
     * How many sealed records the findings touch, out of all sealed records
     * checked. Findings are counted per seal, so a record with several
     * findings counts once. Records with no seal, and findings about the
     * chain as a whole (missing seals, end of chain), are not part of the
     * sealed total and are counted separately. Null for checks saved before
     * findings were labelled, which have no seal numbers.
     *
     * @return array{total: int, affected: int, matched: int, unsealed: int, chain: int}|null
     */
    #[Computed]
    public function recordSummary(): ?array
    {
        if ($this->lastCheck === null || $this->allProblems->isEmpty() || ! $this->labelled) {
            return null;
        }

        $sealKinds = [
            IntegrityProblemKindEnum::RECORD_CHANGED,
            IntegrityProblemKindEnum::RECORD_DELETED,
            IntegrityProblemKindEnum::FILE_MISMATCH,
            IntegrityProblemKindEnum::SEAL_ALTERED,
            IntegrityProblemKindEnum::LINK_BROKEN,
        ];

        $total = (int) $this->lastCheck['seals_checked'];
        $affected = min($total, $this->allProblems
            ->filter(fn (array $problem): bool => $problem['sequence'] !== null && in_array($problem['kind_enum'], $sealKinds, true))
            ->pluck('sequence')
            ->unique()
            ->count());

        return [
            'total' => $total,
            'affected' => $affected,
            'matched' => $total - $affected,
            'unsealed' => $this->allProblems->where('kind_enum', IntegrityProblemKindEnum::RECORD_UNSEALED)->count(),
            'chain' => $this->allProblems->filter(fn (array $problem): bool => in_array($problem['kind_enum'], [IntegrityProblemKindEnum::SEALS_MISSING, IntegrityProblemKindEnum::CHAIN_END], true))->count(),
        ];
    }

    #[Computed]
    public function hasFilters(): bool
    {
        return $this->search !== '' || $this->type !== '' || $this->kind !== '';
    }

    public static function duration(?int $milliseconds): string
    {
        return match (true) {
            $milliseconds === null => __('Not recorded'),
            $milliseconds < 1000 => __('Under 1 s'),
            $milliseconds < 60_000 => __(':seconds s', ['seconds' => (int) round($milliseconds / 1000)]),
            default => __(':minutes min :seconds s', ['minutes' => intdiv($milliseconds, 60_000), 'seconds' => (int) round(($milliseconds % 60_000) / 1000)]),
        };
    }

    public static function startedBy(array $run): string
    {
        // Names saved before names were capitalised are capitalised for display too.
        return App\Support\PersonName::format($run['checked_by'] ?? null) ?? match ($run['source'] ?? null) {
            IntegrityCheckHistory::SOURCE_COMMAND => ($run['notified'] ?? false) ? __('Automatic or command line, emailed') : __('Command line'),
            default => __('The daily automatic check'),
        };
    }

    /**
     * @param  Collection<int, mixed>  $items
     */
    private function paginate(Collection $items, int $perPage, string $pageName): LengthAwarePaginator
    {
        $page = max(1, min($this->getPage($pageName), (int) max(1, ceil($items->count() / $perPage))));

        return new LengthAwarePaginator($items->forPage($page, $perPage)->values(), $items->count(), $perPage, $page, ['pageName' => $pageName]);
    }
}; ?>

<div class="flex flex-col gap-6">
    @php
        $check = $this->lastCheck;
        $status = $this->status;
        $problemCount = count($check['problems'] ?? []);
        $checkedAt = $check ? Illuminate\Support\Facades\Date::parse($check['checked_at']) : null;
        $lastRun = $this->runs[0] ?? null;
        $lastFileRun = collect($this->runs)->first(fn (array $run): bool => $run['files_checked'] && $run['outcome'] !== 'error');
        $types = [
            App\Enums\IntegrityRecordTypeEnum::REPORT->value => ['label' => __('Report submissions'), 'icon' => 'document-text'],
            App\Enums\IntegrityRecordTypeEnum::ACTIVITY->value => ['label' => __('Case activities'), 'icon' => 'clipboard-document-list'],
            App\Enums\IntegrityRecordTypeEnum::ATTACHMENT->value => ['label' => __('Evidence files'), 'icon' => 'paper-clip'],
            App\Enums\IntegrityRecordTypeEnum::MESSAGE->value => ['label' => __('Messages'), 'icon' => 'chat-bubble-left-right'],
            'chain' => ['label' => __('Chain and seals'), 'icon' => 'link'],
        ];
        $statusStyle = match ($status['state']) {
            'verified' => ['icon' => 'check-badge', 'tone' => 'green', 'label' => __('Verified')],
            'failed' => ['icon' => 'shield-exclamation', 'tone' => 'red', 'label' => __('Verification failed')],
            'attention' => ['icon' => 'exclamation-triangle', 'tone' => 'amber', 'label' => __('Attention required')],
            default => ['icon' => 'question-mark-circle', 'tone' => 'zinc', 'label' => __('Not checked')],
        };
    @endphp

    {{-- ── Header ───────────────────────────────────────────────────── --}}
    <div class="flex max-w-4xl flex-col gap-3">
        <flux:heading size="xl" level="1">{{ __('Record integrity') }}</flux:heading>
        <flux:text>{{ __('Every report, evidence file, message and case update is protected by a cryptographic integrity seal when saved. Each seal is linked to the preceding seal, creating a verifiable chain of records.') }}</flux:text>
        <flux:text>{{ __('Integrity checks recalculate these seals and compare them with the stored values, helping detect records that have been changed, deleted or introduced outside normal PitoVault workflows.') }}</flux:text>

        <details class="group rounded-lg border border-zinc-200 bg-white text-sm dark:border-zinc-700 dark:bg-zinc-900">
            <summary class="flex cursor-pointer items-center gap-2 px-4 py-2.5 font-medium text-zinc-700 select-none focus-visible:outline-2 focus-visible:outline-brand-600 dark:text-zinc-200">
                <flux:icon.chevron-right variant="micro" class="size-4 text-zinc-400 transition-transform group-open:rotate-90" aria-hidden="true" />
                {{ __('How record integrity works') }}
            </summary>
            <div class="flex flex-col gap-2 border-t border-zinc-100 px-4 py-3 text-zinc-600 dark:border-zinc-800 dark:text-zinc-400">
                <p>{{ __('When a record is saved, PitoVault stores a seal for it: a keyed fingerprint (HMAC-SHA256) of the parts of the record that must never change, the seal\'s number, the time, and the hash of the seal before it. The seal itself is then hashed (SHA-256). A report\'s status, priority and assignee are left out because they change during handling; each of those changes is sealed as a case activity.') }}</p>
                <p>{{ __('A check walks the chain from the first seal: it recalculates each seal\'s hash and the fingerprint of each record, confirms every seal links to the one before, that no numbers are missing, that the end of the chain matches, and that no record exists without a seal. The evidence file check also reads each stored file and compares it with the fingerprint taken when it was uploaded.') }}</p>
                <p>{{ __('Checks only read. They never change, repair or re-seal a record.') }}</p>
                <p>{{ __('Limits: sealing makes changes detectable, it does not prevent them. Someone with full access to both the database and the encryption key could rebuild the whole chain. That is why the latest seal code is emailed to administrators every day and reporters keep a receipt code: a rebuilt chain would no longer match them.') }}</p>
            </div>
        </details>
    </div>

    {{-- ── Status ───────────────────────────────────────────────────── --}}
    <section aria-labelledby="integrity-status-heading" data-integrity-status="{{ match ($status['state']) { 'verified' => 'passed', 'failed' => 'failed', 'attention' => 'attention', default => 'none' } }}" @class([
        'overflow-hidden rounded-xl border bg-white dark:bg-zinc-900',
        'border-green-300 dark:border-green-800' => $status['state'] === 'verified',
        'border-red-300 dark:border-red-800' => $status['state'] === 'failed',
        'border-amber-300 dark:border-amber-800' => $status['state'] === 'attention',
        'border-zinc-200 dark:border-zinc-700' => $status['state'] === 'unchecked',
    ])>
        <div @class([
            'flex items-start gap-4 px-4 py-4 sm:px-5',
            'bg-green-50 dark:bg-green-950/30' => $status['state'] === 'verified',
            'bg-red-50 dark:bg-red-950/30' => $status['state'] === 'failed',
            'bg-amber-50 dark:bg-amber-950/30' => $status['state'] === 'attention',
            'bg-zinc-50 dark:bg-zinc-800/40' => $status['state'] === 'unchecked',
        ])>
            <span @class([
                'flex size-11 shrink-0 items-center justify-center rounded-full',
                'bg-green-100 text-green-700 dark:bg-green-900/60 dark:text-green-300' => $status['state'] === 'verified',
                'bg-red-100 text-red-700 dark:bg-red-900/60 dark:text-red-300' => $status['state'] === 'failed',
                'bg-amber-100 text-amber-700 dark:bg-amber-900/60 dark:text-amber-300' => $status['state'] === 'attention',
                'bg-zinc-200 text-zinc-600 dark:bg-zinc-700 dark:text-zinc-300' => $status['state'] === 'unchecked',
            ])>
                <flux:icon :name="$statusStyle['icon']" class="size-6" aria-hidden="true" />
            </span>
            <div class="min-w-0 flex-1">
                <p class="text-xs font-semibold tracking-wider uppercase text-zinc-500 dark:text-zinc-400">{{ $statusStyle['label'] }}</p>
                <h2 id="integrity-status-heading" class="mt-0.5 text-lg font-semibold text-zinc-900 dark:text-white">
                    @switch($status['state'])
                        @case('verified')
                            {{ __('All records are unchanged') }}
                            @break
                        @case('failed')
                            {{ trans_choice(':count integrity discrepancy detected|:count integrity discrepancies detected', $problemCount, ['count' => number_format($problemCount)]) }}
                            @break
                        @case('attention')
                            {{ $status['reason'] === 'incomplete' ? __('The most recent check did not complete') : __('The daily check is overdue') }}
                            @break
                        @default
                            {{ __('No check has been run yet') }}
                    @endswitch
                </h2>
                <p class="mt-1 text-sm text-zinc-700 dark:text-zinc-300">
                    @switch($status['state'])
                        @case('verified')
                            {{ __('All :count sealed records matched their seals', ['count' => number_format($check['seals_checked'])]) }}{{ $check['files_checked'] ? __(', including the evidence files') : '' }}.
                            @break
                        @case('failed')
                            {{ __('Some records no longer match their stored integrity seals. Technical investigation is required.') }}
                            @break
                        @case('attention')
                            {{ $status['reason'] === 'incomplete'
                                ? __('No result could be recorded for it, so the records have not been confirmed since. Run a check again; if it keeps failing, tell your technical administrator.')
                                : __('No completed check in the last :hours hours. Run a check now and ask your technical administrator to confirm the scheduler is running.', ['hours' => 26]) }}
                            @break
                        @default
                            {{ __('Run a check below. Records are also checked automatically when the scheduler is running.') }}
                    @endswitch
                </p>
                @if ($status['state'] === 'failed' && $this->recordSummary)
                    @php
                        $summary = $this->recordSummary;
                        $affectedShare = $summary['total'] > 0 ? $summary['affected'] / $summary['total'] * 100 : 0;
                    @endphp
                    <div class="mt-3 flex flex-col gap-2" data-record-summary>
                        <div class="flex flex-wrap items-baseline gap-x-4 gap-y-1 text-sm">
                            <span class="font-semibold text-red-800 dark:text-red-300">
                                {{ trans_choice('{1} :affected of :total sealed record affected|[2,*] :affected of :total sealed records affected', $summary['total'], ['affected' => number_format($summary['affected']), 'total' => number_format($summary['total'])]) }}
                                <span class="font-normal">({{ $affectedShare > 0 && $affectedShare < 1 ? '<1' : round($affectedShare) }}%)</span>
                            </span>
                            <span class="font-semibold text-green-800 dark:text-green-300">
                                {{ trans_choice('{0} No sealed record matched its seal|{1} :count sealed record matched its seal|[2,*] :count sealed records matched their seals', $summary['matched'], ['count' => number_format($summary['matched'])]) }}
                            </span>
                        </div>
                        <div class="flex h-2 overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-700" role="img" aria-label="{{ __(':affected affected and :matched matched, out of :total sealed records', ['affected' => $summary['affected'], 'matched' => $summary['matched'], 'total' => $summary['total']]) }}">
                            @if ($summary['matched'] > 0)
                                <span class="h-full bg-green-600 dark:bg-green-500" style="width: {{ round($summary['matched'] / max(1, $summary['total']) * 100, 2) }}%"></span>
                            @endif
                            @if ($summary['affected'] > 0)
                                <span class="h-full bg-red-600 dark:bg-red-500 {{ $summary['matched'] > 0 ? 'border-s-2 border-white dark:border-zinc-900' : '' }}" style="width: {{ round($affectedShare, 2) }}%"></span>
                            @endif
                        </div>
                        <ul class="flex flex-col gap-0.5 text-xs text-zinc-600 dark:text-zinc-400">
                            <li>{{ __('A record counts once however many findings it has, so this can be lower than the number of discrepancies.') }}</li>
                            @if ($summary['unsealed'] > 0)
                                <li>{{ trans_choice('{1} Also found: 1 record with no seal, added outside PitoVault (not part of the sealed total).|[2,*] Also found: :count records with no seal, added outside PitoVault (not part of the sealed total).', $summary['unsealed'], ['count' => number_format($summary['unsealed'])]) }}</li>
                            @endif
                            @if ($summary['chain'] > 0)
                                <li>{{ trans_choice('{1} Also found: 1 problem with the chain itself (missing seals or a changed end of chain), so records may also be missing from the total.|[2,*] Also found: :count problems with the chain itself (missing seals or a changed end of chain), so records may also be missing from the total.', $summary['chain'], ['count' => number_format($summary['chain'])]) }}</li>
                            @endif
                            @unless ($check['files_checked'])
                                <li>{{ __('Evidence file contents were not checked in this run; their records and seals were.') }}</li>
                            @endunless
                        </ul>
                    </div>
                @endif
                @if ($status['state'] === 'failed' && $status['reason'] === 'incomplete')
                    <p class="mt-2 flex items-center gap-1.5 text-sm font-medium text-amber-800 dark:text-amber-300">
                        <flux:icon.exclamation-triangle variant="micro" class="size-4" aria-hidden="true" />
                        {{ __('The most recent check did not complete; these findings are from the last check that did.') }}
                    </p>
                @endif
            </div>
        </div>

        @if ($check !== null)
            <dl class="grid grid-cols-2 gap-px bg-zinc-100 text-sm sm:grid-cols-3 lg:grid-cols-6 dark:bg-zinc-800">
                @foreach ([
                    ['label' => __('Status'), 'icon' => $statusStyle['icon'], 'value' => $statusStyle['label']],
                    ['label' => __('Discrepancies'), 'icon' => 'exclamation-circle', 'value' => number_format($problemCount)],
                    ['label' => __('Last completed check'), 'icon' => 'clock', 'value' => $checkedAt->format('j M Y, H:i'), 'hint' => $checkedAt->diffForHumans()],
                    ['label' => __('Started by'), 'icon' => 'user', 'value' => $this->startedBy($check)],
                    ['label' => __('Evidence files'), 'icon' => 'paper-clip', 'value' => $check['files_checked'] ? __('Included') : __('Not included')],
                    ['label' => __('Duration'), 'icon' => 'bolt', 'value' => $this->duration($check['duration_ms'] ?? null)],
                ] as $fact)
                    <div wire:key="fact-{{ $loop->index }}" class="min-w-0 bg-white px-4 py-3 dark:bg-zinc-900">
                        <dt class="text-xs text-zinc-500 dark:text-zinc-400"><x-detail-label :icon="$fact['icon']">{{ $fact['label'] }}</x-detail-label></dt>
                        <dd class="mt-0.5 font-medium break-words text-zinc-900 dark:text-white" @isset($fact['hint']) title="{{ $fact['hint'] }}" @endisset>{{ $fact['value'] }}</dd>
                        @isset($fact['hint'])
                            <dd class="text-xs text-zinc-500">{{ $fact['hint'] }}</dd>
                        @endisset
                    </div>
                @endforeach
            </dl>
        @endif
    </section>

    {{-- Phones: controls first, then findings, seal and monitoring. Desktop: findings left, the rest right. --}}
    {{-- Without findings there is no main column, so the panels sit side by side. --}}
    <div @class(['grid items-start gap-6', 'xl:grid-cols-[minmax(0,1fr)_22rem]' => $problemCount > 0, 'md:grid-cols-2 xl:grid-cols-3' => $problemCount === 0])>
        @if ($problemCount > 0)
        {{-- ── Main column ──────────────────────────────────────────── --}}
        <div class="flex min-w-0 flex-col gap-6 xl:col-start-1 xl:row-span-3 xl:row-start-1">
                {{-- Discrepancies --}}
                <section aria-labelledby="findings-heading" class="flex flex-col gap-3">
                    <div>
                        <flux:heading size="lg" level="2" id="findings-heading">{{ __('What was found') }}</flux:heading>
                        <flux:text class="mt-0.5 text-sm">{{ __('Findings of the last completed check. Messages name seal numbers and case references only, never report content.') }}</flux:text>
                    </div>

                    @if ($this->labelled)
                        {{-- Summary by record type and by kind --}}
                        <div class="flex flex-col gap-2">
                            <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5" role="group" aria-label="{{ __('Filter by record type') }}">
                                @foreach ($types as $typeKey => $typeInfo)
                                    @php $typeCount = $this->typeCounts[$typeKey] ?? 0; @endphp
                                    <button
                                        type="button"
                                        wire:key="type-{{ $typeKey }}"
                                        wire:click="filterBy('type', '{{ $typeKey }}')"
                                        aria-pressed="{{ $type === $typeKey ? 'true' : 'false' }}"
                                        @disabled($typeCount === 0)
                                        @class([
                                            'flex flex-col items-start rounded-lg border px-3 py-2 text-start transition focus-visible:outline-2 focus-visible:outline-brand-600 disabled:cursor-default disabled:opacity-60',
                                            'border-brand-600 bg-brand-50 ring-1 ring-brand-600 dark:bg-brand-950/30' => $type === $typeKey,
                                            'border-zinc-200 bg-white hover:border-zinc-300 dark:border-zinc-700 dark:bg-zinc-900' => $type !== $typeKey,
                                        ])
                                    >
                                        <span class="flex items-center gap-1.5 text-xs text-zinc-600 dark:text-zinc-400">
                                            <flux:icon :name="$typeInfo['icon']" variant="micro" class="size-3.5 shrink-0" aria-hidden="true" />
                                            {{ $typeInfo['label'] }}
                                        </span>
                                        <span @class(['text-xl font-semibold tabular-nums', 'text-red-700 dark:text-red-300' => $typeCount > 0, 'text-zinc-400' => $typeCount === 0])>{{ number_format($typeCount) }}</span>
                                    </button>
                                @endforeach
                            </div>
                            <div class="flex flex-wrap gap-1.5" role="group" aria-label="{{ __('Filter by kind of discrepancy') }}">
                                @foreach (App\Enums\IntegrityProblemKindEnum::cases() as $kindOption)
                                    @if (($this->kindCounts[$kindOption->value] ?? 0) > 0)
                                        <button
                                            type="button"
                                            wire:key="kind-{{ $kindOption->value }}"
                                            wire:click="filterBy('kind', '{{ $kindOption->value }}')"
                                            aria-pressed="{{ $kind === $kindOption->value ? 'true' : 'false' }}"
                                            title="{{ $kindOption->description() }}"
                                            @class([
                                                'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs transition focus-visible:outline-2 focus-visible:outline-brand-600',
                                                'border-brand-600 bg-brand-50 font-medium text-brand-800 dark:bg-brand-950/40 dark:text-brand-200' => $kind === $kindOption->value,
                                                'border-zinc-200 bg-white text-zinc-700 hover:border-zinc-300 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300' => $kind !== $kindOption->value,
                                            ])
                                        >
                                            <flux:icon :name="$kindOption->icon()" variant="micro" class="size-3.5" aria-hidden="true" />
                                            {{ $kindOption->label() }}
                                            <span class="tabular-nums text-zinc-500">{{ $this->kindCounts[$kindOption->value] }}</span>
                                        </button>
                                    @endif
                                @endforeach
                            </div>
                        </div>
                    @else
                        <flux:callout icon="information-circle" color="zinc">
                            <flux:callout.text>{{ __('This check was saved before findings were labelled by record type, so only the case references and descriptions are available. Run a check to see the breakdown.') }}</flux:callout.text>
                        </flux:callout>
                    @endif

                    {{-- Search and view --}}
                    <div class="flex flex-wrap items-center gap-2">
                        <div class="w-full sm:w-72">
                            <flux:input size="sm" wire:model.live.debounce.300ms="search" icon="magnifying-glass" clearable :placeholder="__('Case reference, seal number or words')" :aria-label="__('Search the findings')" />
                        </div>
                        <div class="inline-flex rounded-lg border border-zinc-200 p-0.5 dark:border-zinc-700" role="group" aria-label="{{ __('Show findings') }}">
                            @foreach (['reports' => __('By report'), 'list' => __('All findings')] as $viewOption => $viewLabel)
                                <button type="button" wire:key="view-{{ $viewOption }}" wire:click="$set('view', '{{ $viewOption }}')" aria-pressed="{{ $view === $viewOption ? 'true' : 'false' }}" @class([
                                    'rounded-md px-2.5 py-1 text-xs font-medium transition focus-visible:outline-2 focus-visible:outline-brand-600',
                                    'bg-zinc-100 text-zinc-900 dark:bg-zinc-700 dark:text-white' => $view === $viewOption,
                                    'text-zinc-500 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white' => $view !== $viewOption,
                                ])>{{ $viewLabel }}</button>
                            @endforeach
                        </div>
                        <div class="ms-auto flex items-center gap-2">
                            <flux:text size="sm" class="tabular-nums">{{ __(':shown of :total', ['shown' => number_format($this->filteredProblems->count()), 'total' => number_format($problemCount)]) }}</flux:text>
                            @if ($this->hasFilters)
                                <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="clearFilters">{{ __('Clear filters') }}</flux:button>
                            @endif
                        </div>
                    </div>

                    <div class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900" wire:loading.class="opacity-60" wire:target="search,type,kind,view,filterBy,clearFilters,gotoPage,nextPage,previousPage">
                        @if ($this->filteredProblems->isEmpty())
                            <div class="flex flex-col items-center gap-3 px-4 py-10 text-center">
                                <flux:icon.magnifying-glass class="size-7 text-zinc-300 dark:text-zinc-600" />
                                <flux:text>{{ __('No findings match these filters.') }}</flux:text>
                                <flux:button size="sm" wire:click="clearFilters">{{ __('Clear filters') }}</flux:button>
                            </div>
                        @elseif ($view === 'reports')
                            @php $sealTimes = $this->sealTimes($this->groupsPage->getCollection()->flatMap(fn (array $group) => $group['problems'])); @endphp
                            <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                                @foreach ($this->groupsPage as $group)
                                    <li wire:key="group-{{ $group['reference'] ?? 'chain' }}">
                                        <details class="group/report">
                                            <summary class="flex cursor-pointer flex-wrap items-center gap-x-3 gap-y-1.5 px-4 py-3 select-none hover:bg-zinc-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand-600 dark:hover:bg-zinc-800/50">
                                                <flux:icon.chevron-right variant="micro" class="size-4 shrink-0 text-zinc-400 transition-transform group-open/report:rotate-90" aria-hidden="true" />
                                                <span class="min-w-0 font-mono text-sm font-medium text-zinc-900 dark:text-white">{{ $group['reference'] ?? __('Not tied to one report') }}</span>
                                                <flux:badge size="sm" color="red">{{ trans_choice(':count finding|:count findings', $group['problems']->count(), ['count' => $group['problems']->count()]) }}</flux:badge>
                                                <span class="flex basis-full flex-wrap gap-x-3 gap-y-0.5 ps-7 text-xs text-zinc-500 sm:ms-auto sm:basis-auto sm:ps-0 dark:text-zinc-400">
                                                    @foreach ($group['types'] as $typeLabel => $typeCount)
                                                        <span wire:key="group-type-{{ $loop->index }}">{{ $typeLabel }}: <span class="font-medium tabular-nums text-zinc-700 dark:text-zinc-200">{{ $typeCount }}</span></span>
                                                    @endforeach
                                                </span>
                                            </summary>
                                            <div class="border-t border-zinc-100 bg-zinc-50/60 dark:border-zinc-800 dark:bg-zinc-800/30">
                                                @if ($group['report_uuid'])
                                                    <div class="px-4 pt-2.5 sm:ps-11">
                                                        <flux:link :href="route('staff.reports.show', $group['report_uuid'])" wire:navigate class="text-sm">{{ __('Open case :reference', ['reference' => $group['reference']]) }}</flux:link>
                                                    </div>
                                                @endif
                                                <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                                                    @foreach ($group['problems'] as $problem)
                                                        <x-integrity.finding :problem="$problem" :sealed-at="$sealTimes[$problem['sequence'] ?? 0] ?? null" :show-reference="false" wire:key="finding-{{ $problem['index'] }}" class="sm:ps-11" />
                                                    @endforeach
                                                </ul>
                                            </div>
                                        </details>
                                    </li>
                                @endforeach
                            </ul>
                            @if ($this->groupsPage->hasPages())
                                <div class="border-t border-zinc-100 px-4 py-2 dark:border-zinc-800"><flux:pagination :paginator="$this->groupsPage" /></div>
                            @endif
                        @else
                            @php $sealTimes = $this->sealTimes($this->findingsPage->getCollection()); @endphp
                            <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                                @foreach ($this->findingsPage as $problem)
                                    <x-integrity.finding :problem="$problem" :sealed-at="$sealTimes[$problem['sequence'] ?? 0] ?? null" wire:key="finding-{{ $problem['index'] }}" />
                                @endforeach
                            </ul>
                            @if ($this->findingsPage->hasPages())
                                <div class="border-t border-zinc-100 px-4 py-2 dark:border-zinc-800"><flux:pagination :paginator="$this->findingsPage" /></div>
                            @endif
                        @endif
                    </div>
                </section>

                {{-- What to do next --}}
                <section aria-labelledby="next-steps-heading" class="rounded-xl border border-red-200 bg-white p-4 sm:p-5 dark:border-red-900 dark:bg-zinc-900">
                    <flux:heading size="lg" level="2" id="next-steps-heading" class="flex items-center gap-2">
                        <flux:icon.clipboard-document-check class="size-5 text-red-600 dark:text-red-400" aria-hidden="true" />
                        {{ __('What to do next') }}
                    </flux:heading>
                    <ol class="mt-3 flex list-decimal flex-col gap-1.5 ps-5 text-sm text-zinc-700 dark:text-zinc-300">
                        <li>{{ __('Do not attempt to correct the affected records yourself.') }}</li>
                        <li>{{ __('Notify your technical administrator immediately and share these findings. The same details are in the daily integrity email.') }}</li>
                        <li>{{ __('Preserve these verification results: do not run anything that would remove or rewrite them.') }}</li>
                        <li>{{ __('Keep the daily integrity emails.') }}</li>
                        <li>{{ __('Keep a note of the latest seal codes and the verification history below.') }}</li>
                        <li>{{ __('Do not edit, delete or recreate the affected records or evidence files.') }}</li>
                        <li>{{ __('Let authorised technical staff investigate.') }}</li>
                    </ol>
                    <flux:callout icon="information-circle" color="zinc" class="mt-4">
                        <flux:callout.text>{{ __('A mismatch shows that a record no longer matches its seal. On its own it does not show who caused the change or whether it was intentional.') }}</flux:callout.text>
                    </flux:callout>
                </section>
        </div>
        @endif

        {{-- ── Side column ──────────────────────────────────────────── --}}
        <div @class(['flex flex-col gap-4', 'order-first xl:order-none xl:col-start-2 xl:row-start-1' => $problemCount > 0]) role="region" aria-label="{{ __('Run a check') }}">
            {{-- Verify records --}}
            <section class="flex flex-col gap-3 rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900" aria-labelledby="verify-records-heading">
                <div>
                    <flux:heading level="2" id="verify-records-heading" class="flex items-center gap-2"><flux:icon.shield-check class="size-5 text-brand-600" aria-hidden="true" />{{ __('Verify record integrity') }}</flux:heading>
                    <flux:text class="mt-1 text-sm">{{ __('Recalculate record seals and verify the integrity chain. This operation reads the records and does not modify them.') }}</flux:text>
                </div>
                @if ($lastRun)
                    <p class="flex flex-wrap items-center gap-2 text-xs text-zinc-500 dark:text-zinc-400">
                        {{ __('Last run :when', ['when' => Illuminate\Support\Facades\Date::parse($lastRun['checked_at'])->diffForHumans()]) }}
                        <x-integrity.run-result :run="$lastRun" />
                    </p>
                @endif
                <flux:button variant="primary" icon="shield-check" class="w-full" wire:click="runCheck" wire:loading.attr="disabled" wire:target="runCheck">
                    <span wire:loading.remove wire:target="runCheck">{{ __('Check now') }}</span>
                    <span wire:loading wire:target="runCheck">{{ __('Checking… keep this page open') }}</span>
                </flux:button>
            </section>

            {{-- Verify evidence files --}}
            <section class="flex flex-col gap-3 rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900" aria-labelledby="verify-files-heading">
                <div>
                    <flux:heading level="2" id="verify-files-heading" class="flex items-center gap-2"><flux:icon.paper-clip class="size-5 text-brand-600" aria-hidden="true" />{{ __('Verify evidence files') }}</flux:heading>
                    <flux:text class="mt-1 text-sm">{{ __('Read stored evidence files and compare their contents against the original integrity information. This operation may take longer.') }}</flux:text>
                    <flux:text class="mt-1 text-xs">{{ __('It also runs the full record check. The record check alone does not open evidence files.') }}</flux:text>
                </div>
                <p class="text-xs text-zinc-500 dark:text-zinc-400">
                    {{ $lastFileRun
                        ? __('Files last verified :when', ['when' => Illuminate\Support\Facades\Date::parse($lastFileRun['checked_at'])->diffForHumans()])
                        : (($check['files_checked'] ?? false) ? __('Files last verified :when', ['when' => $checkedAt->diffForHumans()]) : __('Evidence files have not been verified yet.')) }}
                </p>
                <flux:modal.trigger name="confirm-file-check">
                    <flux:button icon="paper-clip" class="w-full" wire:loading.attr="disabled" wire:target="runCheck">{{ __('Verify evidence files') }}</flux:button>
                </flux:modal.trigger>
            </section>

        </div>

            {{-- Latest seal --}}
            <section @class(['flex flex-col gap-3 rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900', 'xl:col-start-2' => $problemCount > 0]) aria-labelledby="latest-seal-heading" x-data="{ copied: false }">
                <flux:heading level="2" id="latest-seal-heading" class="flex items-center gap-2"><flux:icon.finger-print class="size-5 text-brand-600" aria-hidden="true" />{{ __('Latest seal') }}</flux:heading>
                @if ($this->latestSeal)
                    <dl class="flex flex-col gap-2 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-zinc-500">{{ __('Seal number') }}</dt><dd class="font-medium tabular-nums">#{{ number_format($this->latestSeal->sequence) }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-zinc-500">{{ __('Sealed') }}</dt><dd><x-timestamp :at="$this->latestSeal->sealed_at" format="j M Y, H:i" /></dd></div>
                        <div class="flex flex-col gap-1">
                            <dt class="text-zinc-500">{{ __('Seal code') }}</dt>
                            <dd class="flex items-start gap-2 rounded-lg bg-zinc-50 p-2 dark:bg-zinc-800">
                                <code class="min-w-0 flex-1 font-mono text-xs leading-relaxed break-all text-zinc-900 dark:text-zinc-100" data-seal-code>{{ $this->latestSeal->hash }}</code>
                                <flux:button
                                    size="sm"
                                    variant="ghost"
                                    icon="clipboard-document"
                                    class="shrink-0 max-md:size-10"
                                    :aria-label="__('Copy the seal code')"
                                    x-on:click="navigator.clipboard.writeText({{ Illuminate\Support\Js::from($this->latestSeal->hash) }}).then(() => { copied = true; $flux.toast({ text: {{ Illuminate\Support\Js::from(__('Seal code copied.')) }}, variant: 'success' }); setTimeout(() => copied = false, 2000) }).catch(() => $flux.toast({ text: {{ Illuminate\Support\Js::from(__('Could not copy. Select the code and copy it by hand.')) }}, variant: 'danger' }))"
                                />
                            </dd>
                        </div>
                    </dl>
                    @if ($check !== null && $check['latest_sequence'] !== null && $check['latest_sequence'] < $this->latestSeal->sequence)
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ trans_choice(':count record has been sealed since the last completed check.|:count records have been sealed since the last completed check.', $this->latestSeal->sequence - $check['latest_sequence'], ['count' => number_format($this->latestSeal->sequence - $check['latest_sequence'])]) }}</p>
                    @endif
                    <flux:text class="text-xs">{{ __('This is the latest integrity seal recorded by PitoVault. Daily integrity emails also contain the latest seal code. Comparing historical seal codes can help technical administrators investigate when a discrepancy may have occurred. The latest seal alone does not prove the earlier chain is intact; only a check does.') }}</flux:text>
                @else
                    <flux:text class="text-sm">{{ __('No records have been sealed yet.') }}</flux:text>
                @endif
            </section>

            {{-- Automatic monitoring --}}
            @php
                $schedule = $this->schedule;
                $lastCommandRun = collect($this->runs)->first(fn (array $run): bool => ($run['source'] ?? null) === App\Support\Integrity\IntegrityCheckHistory::SOURCE_COMMAND);
            @endphp
            <section @class(['flex flex-col gap-3 rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900', 'xl:col-start-2' => $problemCount > 0]) aria-labelledby="monitoring-heading">
                <flux:heading level="2" id="monitoring-heading" class="flex items-center gap-2"><flux:icon.calendar-days class="size-5 text-brand-600" aria-hidden="true" />{{ __('Automatic integrity monitoring') }}</flux:heading>
                @if ($schedule)
                    <dl class="flex flex-col gap-2 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-zinc-500">{{ __('Schedule') }}</dt><dd class="text-end">{{ $schedule['description'] }} <span class="text-xs text-zinc-500">({{ $schedule['timezone'] }})</span></dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-zinc-500">{{ __('Next run') }}</dt><dd class="text-end">{{ $schedule['next_run']->format('j M Y, H:i') }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-zinc-500">{{ __('Email to administrators') }}</dt><dd>{{ $schedule['emails'] ? __('On') : __('Off') }}</dd></div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-zinc-500">{{ __('Last automatic or command-line run') }}</dt>
                            <dd class="text-end">
                                @if ($lastCommandRun)
                                    {{ Illuminate\Support\Facades\Date::parse($lastCommandRun['checked_at'])->format('j M, H:i') }}
                                    <span class="block"><x-integrity.run-result :run="$lastCommandRun" /></span>
                                @else
                                    <span class="text-zinc-400">{{ __('None recorded') }}</span>
                                @endif
                            </dd>
                        </div>
                    </dl>
                    @if ($lastCommandRun && $lastCommandRun['notified'])
                        <flux:text class="text-xs">{{ trans_choice('That run queued the result email for :count administrator. PitoVault queues emails; it cannot confirm they were delivered.|That run queued the result email for :count administrators. PitoVault queues emails; it cannot confirm they were delivered.', $lastCommandRun['notified_count'], ['count' => $lastCommandRun['notified_count']]) }}</flux:text>
                    @endif
                    <flux:text class="text-xs">{{ __('Runs only while the server\'s scheduler is running. If no check appears here for more than a day, ask your technical administrator.') }}</flux:text>
                @else
                    <flux:text class="text-sm">{{ __('No automatic check is scheduled, or the schedule could not be read. Ask your technical administrator to confirm the daily check is set up.') }}</flux:text>
                @endif
            </section>
    </div>

        {{-- Verification history --}}
        <section aria-labelledby="history-heading" class="flex flex-col gap-3">
            <div>
                <flux:heading size="lg" level="2" id="history-heading">{{ __('Verification history') }}</flux:heading>
                <flux:text class="mt-0.5 text-sm">{{ __('The last :count runs, newest first, from this page, the command line and the daily schedule.', ['count' => App\Support\Integrity\IntegrityCheckHistory::LOG_LIMIT]) }}</flux:text>
            </div>

            @if ($this->runs === [])
                <div class="rounded-xl border border-dashed border-zinc-300 px-4 py-6 text-center text-sm text-zinc-500 dark:border-zinc-700">
                    {{ $check === null ? __('No checks have run yet.') : __('History starts with the next check. Earlier checks were not kept, apart from the last completed one shown above.') }}
                </div>
            @else
                <div x-data="{ all: false }" class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
                    <table class="hidden w-full text-sm md:table">
                        <thead class="border-b border-zinc-200 bg-zinc-50 text-xs text-zinc-500 dark:border-zinc-700 dark:bg-zinc-800/60 dark:text-zinc-400">
                            <tr>
                                <th scope="col" class="px-4 py-2 text-start font-medium">{{ __('When') }}</th>
                                <th scope="col" class="px-3 py-2 text-start font-medium">{{ __('Type') }}</th>
                                <th scope="col" class="px-3 py-2 text-start font-medium">{{ __('Started by') }}</th>
                                <th scope="col" class="px-3 py-2 text-start font-medium">{{ __('Result') }}</th>
                                <th scope="col" class="px-3 py-2 text-end font-medium">{{ __('Records') }}</th>
                                <th scope="col" class="px-3 py-2 text-end font-medium">{{ __('Discrepancies') }}</th>
                                <th scope="col" class="px-4 py-2 text-end font-medium">{{ __('Duration') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                            @foreach ($this->runs as $run)
                                <tr wire:key="run-{{ $loop->index }}" @if ($loop->index >= 10) x-show="all" x-cloak @endif>
                                    <td class="px-4 py-2.5 whitespace-nowrap"><x-timestamp :at="Illuminate\Support\Facades\Date::parse($run['checked_at'])" class="text-zinc-700 dark:text-zinc-300" /></td>
                                    <td class="px-3 py-2.5">{{ $run['files_checked'] ? __('Records and evidence files') : __('Records') }}</td>
                                    <td class="px-3 py-2.5">{{ $this->startedBy($run) }}</td>
                                    <td class="px-3 py-2.5"><x-integrity.run-result :run="$run" /></td>
                                    <td class="px-3 py-2.5 text-end tabular-nums">{{ $run['seals_checked'] === null ? '—' : number_format($run['seals_checked']) }}</td>
                                    <td class="px-3 py-2.5 text-end tabular-nums">{{ $run['problems'] === null ? '—' : number_format($run['problems']) }}</td>
                                    <td class="px-4 py-2.5 text-end whitespace-nowrap">{{ $this->duration($run['duration_ms']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>

                    <ul class="divide-y divide-zinc-100 md:hidden dark:divide-zinc-800">
                        @foreach ($this->runs as $run)
                            <li wire:key="run-card-{{ $loop->index }}" class="flex flex-col gap-1.5 px-4 py-3 text-sm" @if ($loop->index >= 10) x-show="all" x-cloak @endif>
                                <div class="flex items-start justify-between gap-2">
                                    <x-timestamp :at="Illuminate\Support\Facades\Date::parse($run['checked_at'])" format="j M Y, H:i" class="text-zinc-700 dark:text-zinc-300" />
                                    <x-integrity.run-result :run="$run" />
                                </div>
                                <div class="text-xs text-zinc-500 dark:text-zinc-400">
                                    {{ $run['files_checked'] ? __('Records and evidence files') : __('Records') }} · {{ $this->startedBy($run) }} · {{ $this->duration($run['duration_ms']) }}
                                </div>
                                @if ($run['seals_checked'] !== null)
                                    <div class="text-xs text-zinc-500 dark:text-zinc-400">
                                        {{ trans_choice(':count record checked|:count records checked', $run['seals_checked'], ['count' => number_format($run['seals_checked'])]) }} · {{ trans_choice(':count discrepancy|:count discrepancies', $run['problems'], ['count' => number_format($run['problems'])]) }}
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>

                    @if (count($this->runs) > 10)
                        <div class="border-t border-zinc-100 px-4 py-2 dark:border-zinc-800">
                            <flux:button size="sm" variant="ghost" x-on:click="all = ! all" x-text="all ? {{ Illuminate\Support\Js::from(__('Show the 10 most recent')) }} : {{ Illuminate\Support\Js::from(__('Show all :count runs', ['count' => count($this->runs)])) }}" />
                        </div>
                    @endif
                </div>
            @endif
        </section>


    {{-- ── Dialogs ──────────────────────────────────────────────────── --}}
    <flux:modal name="confirm-file-check" class="w-[calc(100vw-2rem)] max-w-md">
        <div class="flex flex-col gap-5">
            <div>
                <flux:heading size="lg">{{ __('Verify every evidence file?') }}</flux:heading>
                <flux:text class="mt-2">{{ __('This reads and decrypts every stored evidence file and compares it with the fingerprint taken at upload, as well as checking every record. It can take several minutes with many files; keep this page open until it finishes.') }}</flux:text>
                <flux:text class="mt-2">{{ __('Nothing is changed. Evidence files are only read.') }}</flux:text>
            </div>
            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <flux:modal.close><flux:button variant="ghost" class="w-full sm:w-auto">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button variant="primary" icon="paper-clip" class="w-full sm:w-auto" wire:click="runCheck(true)" wire:loading.attr="disabled" wire:target="runCheck">
                    <span wire:loading.remove wire:target="runCheck">{{ __('Start verification') }}</span>
                    <span wire:loading wire:target="runCheck">{{ __('Verifying…') }}</span>
                </flux:button>
            </div>
        </div>
    </flux:modal>

    <flux:modal name="integrity-check-error" class="w-[calc(100vw-2rem)] max-w-md">
        <div class="flex flex-col gap-5">
            <div class="flex items-start gap-3">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-full bg-red-100 text-red-600 dark:bg-red-950/50 dark:text-red-300">
                    <flux:icon.exclamation-triangle variant="outline" class="size-5" />
                </div>
                <div class="min-w-0 flex-1">
                    <flux:heading size="lg">{{ __('The check did not run') }}</flux:heading>
                    <flux:text class="mt-2" role="alert">{{ $checkError }}</flux:text>
                </div>
            </div>
            <div class="flex justify-end">
                <flux:modal.close><flux:button variant="primary" class="w-full sm:w-auto">{{ __('OK') }}</flux:button></flux:modal.close>
            </div>
        </div>
    </flux:modal>
</div>
