<x-layouts::public title="{{ __('Submit a report') }}">

<div class="mx-auto max-w-3xl px-4 pb-28 pt-10">

    {{-- ── Page header ── --}}
    <header class="mb-8">
        <nav aria-label="{{ __('Breadcrumb') }}" class="mb-4">
            <ol class="flex items-center gap-1.5 text-sm text-zinc-500 dark:text-zinc-400" role="list">
                <li><a href="{{ route('home') }}" class="hover:text-brand-700 hover:underline dark:hover:text-brand-300">{{ __('Home') }}</a></li>
                <li aria-hidden="true"><flux:icon.chevron-right variant="micro" class="size-4" /></li>
                <li aria-current="page" class="font-medium text-zinc-800 dark:text-zinc-200">{{ __('Submit a report') }}</li>
            </ol>
        </nav>

        <p class="text-sm font-semibold uppercase tracking-wider text-brand-700 dark:text-brand-300">{{ __('Anonymous report') }}</p>
        <h1 class="mt-1 text-3xl font-bold tracking-tight text-zinc-900 dark:text-white sm:text-4xl">{{ __('Submit a report') }}</h1>
        <p class="mt-2 max-w-2xl text-zinc-600 dark:text-zinc-400">
            {{ __('Tell us what happened in three short steps. You will get a private tracking token at the end so you can follow your report\'s progress.') }}
        </p>

        <ul class="mt-4 flex flex-wrap gap-2" role="list">
            <li class="inline-flex items-center gap-1.5 rounded-full bg-brand-50 px-3 py-1 text-xs font-semibold text-brand-800 ring-1 ring-brand-100 dark:bg-brand-950/50 dark:text-brand-200 dark:ring-brand-900">
                <flux:icon.eye-slash variant="micro" class="size-4" /> {{ __('No name needed') }}
            </li>
            <li class="inline-flex items-center gap-1.5 rounded-full bg-brand-50 px-3 py-1 text-xs font-semibold text-brand-800 ring-1 ring-brand-100 dark:bg-brand-950/50 dark:text-brand-200 dark:ring-brand-900">
                <flux:icon.lock-closed variant="micro" class="size-4" /> {{ __('Encrypted on arrival') }}
            </li>
            <li class="inline-flex items-center gap-1.5 rounded-full bg-gold-50 px-3 py-1 text-xs font-semibold text-gold-800 ring-1 ring-gold-200 dark:bg-gold-900/30 dark:text-gold-200 dark:ring-gold-800">
                <flux:icon.clock variant="micro" class="size-4" /> {{ __('About 5 minutes') }}
            </li>
        </ul>
    </header>

    {{-- ── Wizard ── --}}
    <form
        method="POST"
        action="{{ route('report.store') }}"
        enctype="multipart/form-data"
        @submit.prevent="submit()"
        @keydown.escape.window="escapePressed()"
        x-data="{
            step: {{ $errors->any() ? 2 : 1 }},
            totalSteps: 3,
            selectedCategory: '{{ old('category') }}',
            subject: @js((string) old('subject')),
            body: @js((string) old('body')),
            incidentYear: @js((string) old('incident_year')),
            incidentMonth: @js((string) old('incident_month')),
            incidentOngoing: @js((bool) old('incident_ongoing')),
            monthNames: @js(collect(range(1, 12))->map(fn ($month) => \Illuminate\Support\Facades\Date::create(2000, $month)->translatedFormat('F'))),
            t: @js([
                'before' => __('Before :year'),
                'ongoingSuffix' => __(':when (ongoing)'),
                'ongoing' => __('Ongoing'),
                'listAnd' => __(':items and :last'),
                'identityWarning' => __('Your report seems to include :list. Details like this could identify you. Remove them unless you are happy to be identified. If you want to be contacted, use the optional contact field instead.'),
                'notGiven' => __('Not given'),
                'notSpecified' => __('Not specified'),
                'previewNote' => __('Preview only. This file has not been sent yet.'),
                'previewFile' => __('Preview :name'),
                'tooLarge' => __('Your files are too large to upload. Each file must be 2 MB or smaller.'),
                'tooManyReports' => trans_choice('Too many reports have been sent from your connection. Your report has not been sent. Keep this page open and try again in about :count minute.|Too many reports have been sent from your connection. Your report has not been sent. Keep this page open and try again in about :count minutes.', 1, ['count' => ':count']),
                'tooManyReportsPlural' => trans_choice('Too many reports have been sent from your connection. Your report has not been sent. Keep this page open and try again in about :count minute.|Too many reports have been sent from your connection. Your report has not been sent. Keep this page open and try again in about :count minutes.', 2, ['count' => ':count']),
                'sessionExpired' => __('Your session expired. Refresh the page and submit again.'),
                'failed' => __('Something went wrong while submitting. Please try again.'),
                'uploadFailed' => __('The upload failed. Check your connection and try again.'),
                'category' => __('Please select a report category.'),
                'subjectRequired' => __('A brief subject line is required.'),
                'subjectMin' => __('The subject must be at least 10 characters.'),
                'bodyRequired' => __('Please describe the incident.'),
                'bodyMin' => __('Please provide more detail (at least 50 characters).'),
                'futureDate' => __('The incident date can\'t be in the future.'),
                'atLeast50' => __('At least 50 characters'),
                'uploadingFiles' => __('Uploading files…'),
                'sendingReport' => __('Sending report…'),
                'encrypting' => __('Encrypting your report…'),
            ]),
            oldestYear: {{ min(\App\Http\Requests\StoreReportRequest::incidentYears()) }},
            categoryLabels: @js(collect(\App\Enums\ReportCategoryEnum::cases())->mapWithKeys(fn ($case) => [$case->value => $case->label()])),
            ...evidenceFiles({
                maxFiles: {{ (int) config('pitovault.attachments.max_files') }},
                maxBytes: {{ (int) config('pitovault.attachments.max_kilobytes') * 1024 }},
                messages: @js(\App\Support\EvidenceMessages::all()),
            }),
            uploading: false,
            uploadPercent: 0,
            submitError: '',
            {{-- Offline at submit: the report waits in this page's memory (never on the device) and is sent when the connection returns. --}}
            waitingForConnection: false,
            offline: !navigator.onLine,
            errors: {},
            leaving: false,
            lastEscape: 0,
            quickExitUrl: @js(config('pitovault.quick_exit_url')),
            {{-- Checked in the browser only: the draft is never sent anywhere to be checked. --}}
            identityPatterns: @js(\App\Support\IdentifyingDetails::patterns()),

            init() {
                window.addEventListener('beforeunload', (event) => {
                    if (!this.leaving && !this.uploading && this.hasUnsavedInput()) {
                        event.preventDefault();
                        event.returnValue = '';
                    }
                });
                window.addEventListener('pagehide', () => this.files.forEach((entry) => URL.revokeObjectURL(entry.previewUrl)));
                window.addEventListener('online', () => {
                    this.offline = false;
                    if (this.waitingForConnection) this.submit();
                });
                window.addEventListener('offline', () => this.offline = true);

                this.$watch('selectedCategory', () => this.clearError('category'));
                this.$watch('incidentYear', () => {
                    if (!this.hasRealYear()) this.incidentMonth = '';
                    this.clearError('incident_year');
                    this.clearError('incident_month');
                });
            },
            hasUnsavedInput() {
                const typed = ['incident_location', 'organisation_involved', 'contact_hint']
                    .some((id) => document.getElementById(id)?.value.trim());

                return typed || this.subject.trim() !== '' || this.body.trim() !== '' || this.incidentYear !== ''
                    || this.incidentOngoing || this.files.length > 0 || this.selectedCategory !== '';
            },
            hasRealYear() {
                return this.incidentYear !== '' && this.incidentYear !== 'earlier';
            },
            {{-- Mirrors StoreReportRequest::incidentDate() so the review shows what will be saved. --}}
            incidentDateText() {
                let when = null;
                if (this.incidentYear === 'earlier') {
                    when = this.t.before.replace(':year', this.oldestYear);
                } else if (this.hasRealYear()) {
                    when = (this.incidentMonth ? this.monthNames[this.incidentMonth - 1] + ' ' : '') + this.incidentYear;
                }

                if (when && this.incidentOngoing) return this.t.ongoingSuffix.replace(':when', when);
                if (this.incidentOngoing) return this.t.ongoing;

                return when;
            },
            isFutureMonth() {
                const now = new Date();

                return Number(this.incidentYear) === now.getFullYear() && Number(this.incidentMonth) > now.getMonth() + 1;
            },
            clearError(name) {
                delete this.errors[name];
            },
            identityHints(text) {
                return Object.entries(this.identityPatterns)
                    .filter(([, pattern]) => new RegExp(pattern, 'i').test(text))
                    .map(([label]) => label);
            },
            identityWarning(text) {
                const found = this.identityHints(text);
                if (!found.length) return '';

                const list = found.length === 1 ? found[0] : this.t.listAnd.replace(':items', found.slice(0, -1).join(', ')).replace(':last', found[found.length - 1]);

                return this.t.identityWarning.replace(':list', list);
            },
            reviewIdentityWarning() {
                const optional = ['incident_location', 'organisation_involved']
                    .map((id) => document.getElementById(id)?.value ?? '');

                return this.identityWarning([this.subject, this.body, ...optional].join('\n'));
            },
            fieldValue(id) {
                return document.getElementById(id)?.value.trim() || this.t.notGiven;
            },
            preview(index) {
                this.previewFile(index, this.t.previewNote);
            },
            quickExit() {
                this.leaving = true;
                this.waitingForConnection = false;
                this.clearFiles();
                this.$el.reset();

                // Don't tell the exit site where the visitor came from.
                const noReferrer = document.createElement('meta');
                noReferrer.name = 'referrer';
                noReferrer.content = 'no-referrer';
                document.head.append(noReferrer);

                window.location.replace(this.quickExitUrl);
            },
            escapePressed() {
                // The first Esc closes an open preview.
                if (document.querySelector('dialog[open]')) return;

                const now = Date.now();
                if (now - this.lastEscape < 800) this.quickExit();
                this.lastEscape = now;
            },
            fieldError(name) {
                return (this.errors[name] ?? [])[0] ?? '';
            },
            attachmentErrors() {
                return Object.entries(this.errors)
                    .filter(([key]) => key === 'attachments' || key.startsWith('attachments.'))
                    .map(([, messages]) => messages[0]);
            },
            waitForConnection() {
                this.uploading = false;
                this.submitError = '';
                this.waitingForConnection = true;
            },
            cancelWaiting() {
                this.waitingForConnection = false;
            },
            submit() {
                if (this.uploading) return;

                this.waitingForConnection = false;

                if (!navigator.onLine) {
                    this.waitForConnection();
                    return;
                }

                const data = new FormData(this.$el);
                this.appendFilesTo(data);

                const xhr = new XMLHttpRequest();
                xhr.open('POST', this.$el.action);
                xhr.setRequestHeader('Accept', 'application/json');
                xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');

                xhr.upload.onprogress = (event) => {
                    if (event.lengthComputable) {
                        this.uploadPercent = Math.round((event.loaded / event.total) * 100);
                    }
                };
                xhr.onload = () => {
                    let response = {};
                    try { response = JSON.parse(xhr.responseText); } catch (e) {}

                    if (xhr.status === 200 && response.redirect) {
                        this.leaving = true;
                        window.location.href = response.redirect;
                        return;
                    }

                    this.uploading = false;

                    if (xhr.status === 422) {
                        this.errors = response.errors ?? {};
                        const onlyCategory = Object.keys(this.errors).every((key) => key === 'category');
                        this.goTo(onlyCategory ? 1 : 2);
                    } else if (xhr.status === 413) {
                        this.submitError = this.t.tooLarge;
                    } else if (xhr.status === 429) {
                        const minutes = Math.max(1, Math.ceil(Number(xhr.getResponseHeader('Retry-After')) / 60));
                        this.submitError = (minutes === 1 ? this.t.tooManyReports : this.t.tooManyReportsPlural).replace(':count', minutes);
                    } else if (xhr.status === 419) {
                        this.submitError = this.t.sessionExpired;
                    } else {
                        this.submitError = this.t.failed;
                    }
                };
                xhr.onerror = () => {
                    if (!navigator.onLine) {
                        this.waitForConnection();
                        return;
                    }

                    this.uploading = false;
                    this.submitError = this.t.uploadFailed;
                };

                this.errors = {};
                this.submitError = '';
                this.uploadPercent = 0;
                this.uploading = true;
                xhr.send(data);
            },
            departmentName() {
                const select = document.getElementById('department_id');
                return select && select.value ? select.options[select.selectedIndex].text.trim() : this.t.notSpecified;
            },

            next() {
                if (this.validate()) this.goTo(this.step + 1);
            },
            prev() {
                this.goTo(this.step - 1);
            },
            goTo(step, fieldId = null) {
                this.step = step;
                window.scrollTo(0, 0);
                this.$nextTick(() => document.getElementById(fieldId ?? `step-${step}-title`)?.focus({ preventScroll: !fieldId }));
            },
            {{-- Same rules and messages as StoreReportRequest, checked before moving on so problems show next to the field. --}}
            validate() {
                if (this.step === 1) {
                    if (this.selectedCategory) return true;

                    this.errors = { ...this.errors, category: [this.t.category] };
                    this.$nextTick(() => document.getElementById('step-1-title')?.focus());
                    return false;
                }

                if (this.step === 2) {
                    const problems = {};
                    const subject = this.subject.trim();
                    const body = this.body.trim();

                    if (subject === '') problems.subject = [this.t.subjectRequired];
                    else if (subject.length < 10) problems.subject = [this.t.subjectMin];

                    if (body === '') problems.body = [this.t.bodyRequired];
                    else if (body.length < 50) problems.body = [this.t.bodyMin];

                    if (this.isFutureMonth()) problems.incident_month = [this.t.futureDate];

                    this.errors = { ...this.errors, ...problems };
                    const firstProblem = ['subject', 'body', 'incident_month'].find((field) => problems[field]);
                    if (firstProblem) {
                        document.getElementById(firstProblem)?.focus();
                        return false;
                    }
                }

                return true;
            },
        }"
    >
        @csrf

        <div x-show="offline && !waitingForConnection" style="display: none" role="status" class="mb-4 flex gap-3 rounded-xl border border-gold-300 bg-gold-50 p-4 text-sm dark:border-gold-800 dark:bg-gold-900/30">
            <flux:icon.signal-slash variant="mini" class="size-5 shrink-0 text-gold-700 dark:text-gold-300" />
            <p class="text-gold-900 dark:text-gold-100">
                <span class="font-semibold">{{ __('You\'re offline.') }}</span>
                {{ __('You can keep writing. Your report can\'t be sent until you\'re back online, and it isn\'t saved on your device, so keep this page open.') }}
            </p>
        </div>

        <div class="rounded-2xl bg-white dark:bg-zinc-900 card-stack ring-1 ring-zinc-200 dark:ring-zinc-800 p-6 sm:p-8">

            {{-- ──────────────────────────────────────────────────────────── --}}
            {{-- Step 1: Category                                             --}}
            {{-- ──────────────────────────────────────────────────────────── --}}
            <div x-show="step === 1" x-transition.opacity>
                <x-report.step-header
                    :step="1"
                    :total="3"
                    title="{{ __('Select a category') }}"
                    description="{{ __('Choose the type of misconduct you want to report. Your identity is never disclosed.') }}"
                />

                @if ($errors->has('category'))
                    <div class="mb-4">
                        <x-report.field-error name="category" />
                    </div>
                @endif
                <p x-show="fieldError('category')" x-text="fieldError('category')" style="display: none" class="mb-4 text-xs text-red-600 dark:text-red-400" role="alert"></p>

                <div class="grid grid-cols-2 gap-x-4 gap-y-5 sm:grid-cols-3">
                    @foreach (\App\Enums\ReportCategoryEnum::cases() as $category)
                        <x-report.category-card
                            :category="$category"
                            :selected="old('category') === $category->value"
                        />
                    @endforeach
                </div>

                {{-- Hidden input kept in sync with Alpine selectedCategory --}}
                <input type="hidden" name="category" :value="selectedCategory" />

                <div class="mt-8 flex justify-end">
                    <flux:button
                        type="button"
                        variant="primary"
                        @click="next()"
                        class="px-6"
                        icon:trailing="arrow-right"
                    >
                        {{ __('Continue') }}
                    </flux:button>
                </div>
            </div>

            {{-- ──────────────────────────────────────────────────────────── --}}
            {{-- Step 2: Report details                                       --}}
            {{-- ──────────────────────────────────────────────────────────── --}}
            <div x-show="step === 2" x-transition.opacity>
                <x-report.step-header
                    :step="2"
                    :total="3"
                    title="{{ __('Report details') }}"
                    description="{{ __('Provide as much detail as you can. The more specific, the easier it is to investigate.') }}"
                />

                {{-- Subject --}}
                <div class="mb-5">
                    <label for="subject" class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">
                        {{ __('Subject') }} <span class="text-red-500">*</span>
                    </label>
                    <input
                        id="subject"
                        name="subject"
                        type="text"
                        maxlength="200"
                        value="{{ old('subject') }}"
                        x-model="subject"
                        @input="clearError('subject')"
                        aria-describedby="subject-count"
                        placeholder="{{ __('Brief summary of what happened…') }}"
                        class="w-full rounded-lg border @error('subject') border-red-400 dark:border-red-600 @else border-zinc-300 dark:border-zinc-700 @enderror bg-white dark:bg-zinc-800 px-3.5 py-2.5 text-sm text-zinc-900 dark:text-zinc-100 placeholder:text-zinc-400 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 outline-none transition"
                    />
                    <p id="subject-count" x-show="true" style="display: none" class="mt-1 text-right text-xs tabular-nums text-zinc-500 dark:text-zinc-400" x-text="subject.length + ' / 200'"></p>
                    <x-report.field-error name="subject" />
                    <p x-show="fieldError('subject')" x-text="fieldError('subject')" style="display: none" class="mt-1 text-xs text-red-600 dark:text-red-400" role="alert"></p>
                </div>

                {{-- Body --}}
                <div class="mb-5">
                    <label for="body" class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">
                        {{ __('Full description') }} <span class="text-red-500">*</span>
                    </label>
                    <x-rich-text
                        id="body"
                        name="body"
                        :value="(string) old('body')"
                        x-model="body"
                        x-on:input="clearError('body')"
                        rows="7"
                        maxlength="10000"
                        :counter="false"
                        :invalid="$errors->has('body')"
                        describedby="body-count"
                        placeholder="{{ __('Describe what happened, who was involved, when, and where. Stick to facts you observed or have evidence of.') }}"
                    />
                    <p id="body-count" x-show="true" style="display: none" class="mt-1 flex justify-between gap-3 text-xs tabular-nums text-zinc-500 dark:text-zinc-400">
                        <span x-text="body.trim().length < 50 ? t.atLeast50 : ''"></span>
                        <span x-text="body.length.toLocaleString() + ' / 10,000'"></span>
                    </p>
                    <x-report.field-error name="body" />
                    <p x-show="fieldError('body')" x-text="fieldError('body')" style="display: none" class="mt-1 text-xs text-red-600 dark:text-red-400" role="alert"></p>
                    <div role="status" data-identity-warning>
                        <p x-show="identityWarning(subject + '\n' + body)" style="display: none" class="mt-2 flex items-start gap-1.5 text-xs text-amber-700 dark:text-amber-400">
                            <flux:icon.exclamation-triangle variant="micro" class="mt-0.5 shrink-0" />
                            <span x-text="identityWarning(subject + '\n' + body)"></span>
                        </p>
                    </div>
                </div>

                {{-- Where it happened --}}
                <div class="mb-5 grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="department_id" class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">
                            {{ __('Department') }}
                        </label>
                        <select
                            id="department_id"
                            name="department_id"
                            class="w-full rounded-lg border @error('department_id') border-red-400 dark:border-red-600 @else border-zinc-300 dark:border-zinc-700 @enderror bg-white dark:bg-zinc-800 px-3.5 py-2.5 text-sm text-zinc-900 dark:text-zinc-100 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 outline-none transition"
                        >
                            <option value="">{{ __('Select a department (optional)') }}</option>
                            @foreach ($departments as $department)
                                <option value="{{ $department->id }}" @selected((string) old('department_id') === (string) $department->id)>
                                    {{ $department->name }}
                                </option>
                            @endforeach
                            <option value="">{{ __('Other / not listed') }}</option>
                        </select>
                        <x-report.field-error name="department_id" />
                        <p x-show="fieldError('department_id')" x-text="fieldError('department_id')" style="display: none" class="mt-1 text-xs text-red-600 dark:text-red-400" role="alert"></p>
                    </div>
                    <div>
                        <label for="incident_location" class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">
                            {{ __('Specific place') }}
                            <span class="text-xs font-normal text-zinc-400">{{ __('(optional)') }}</span>
                        </label>
                        <input
                            id="incident_location"
                            name="incident_location"
                            type="text"
                            maxlength="200"
                            value="{{ old('incident_location') }}"
                            placeholder="{{ __('e.g. Block C, Room 4') }}"
                            class="w-full rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-3.5 py-2.5 text-sm text-zinc-900 dark:text-zinc-100 placeholder:text-zinc-400 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 outline-none transition"
                        />
                        <x-report.field-error name="incident_location" />
                        <p x-show="fieldError('incident_location')" x-text="fieldError('incident_location')" style="display: none" class="mt-1 text-xs text-red-600 dark:text-red-400" role="alert"></p>
                    </div>
                    <p class="flex items-start gap-1.5 text-xs text-zinc-500 dark:text-zinc-400 sm:col-span-2">
                        <flux:icon.information-circle variant="micro" class="mt-px size-4 shrink-0" />
                        {{ __('Share only what is needed. In a small department, a few extra details can identify you.') }}
                    </p>
                </div>

                <div class="mb-5 grid gap-4 sm:grid-cols-2">
                    @php
                        $selectClass = 'w-full rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-3.5 py-2.5 text-sm text-zinc-900 dark:text-zinc-100 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 outline-none transition disabled:cursor-not-allowed disabled:opacity-50';
                    @endphp
                    <fieldset>
                        <legend class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">
                            {{ __('Approximate date of incident') }}
                        </legend>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label for="incident_month" class="sr-only">{{ __('Month') }}</label>
                                <select id="incident_month" name="incident_month" x-model="incidentMonth" x-bind:disabled="!hasRealYear()" @change="clearError('incident_month')" class="{{ $selectClass }}">
                                    <option value="">{{ __('Month not sure') }}</option>
                                    @foreach (range(1, 12) as $month)
                                        <option value="{{ $month }}" @selected((string) old('incident_month') === (string) $month)>{{ \Illuminate\Support\Facades\Date::create(2000, $month)->translatedFormat('F') }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="incident_year" class="sr-only">{{ __('Year') }}</label>
                                <select id="incident_year" name="incident_year" x-model="incidentYear" class="{{ $selectClass }}">
                                    <option value="">{{ __('Year not sure') }}</option>
                                    @foreach (\App\Http\Requests\StoreReportRequest::incidentYears() as $year)
                                        <option value="{{ $year }}" @selected((string) old('incident_year') === (string) $year)>{{ $year }}</option>
                                    @endforeach
                                    <option value="earlier" @selected(old('incident_year') === 'earlier')>{{ __('Earlier') }}</option>
                                </select>
                            </div>
                        </div>
                        <label class="mt-2 flex items-start gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                            <input type="checkbox" name="incident_ongoing" value="1" x-model="incidentOngoing" @checked(old('incident_ongoing')) class="mt-0.5 size-4 rounded border-zinc-300 text-brand-600 focus:ring-brand-500 dark:border-zinc-600 dark:bg-zinc-800" />
                            {{ __('It is still happening or happened more than once') }}
                        </label>
                        <p class="mt-1.5 text-xs text-zinc-500 dark:text-zinc-400">{{ __('A month and year is enough. Choose a year first to pick a month.') }}</p>
                        <x-report.field-error name="incident_year" />
                        <x-report.field-error name="incident_month" />
                        <p x-show="fieldError('incident_year')" x-text="fieldError('incident_year')" style="display: none" class="mt-1 text-xs text-red-600 dark:text-red-400" role="alert"></p>
                        <p x-show="fieldError('incident_month')" x-text="fieldError('incident_month')" style="display: none" class="mt-1 text-xs text-red-600 dark:text-red-400" role="alert"></p>
                    </fieldset>
                    <div>
                        <label for="organisation_involved" class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">
                            {{ __('Person or office involved') }}
                        </label>
                        <input
                            id="organisation_involved"
                            name="organisation_involved"
                            type="text"
                            maxlength="200"
                            value="{{ old('organisation_involved') }}"
                            placeholder="{{ __('e.g. a job title, office or company') }}"
                            class="w-full rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-3.5 py-2.5 text-sm text-zinc-900 dark:text-zinc-100 placeholder:text-zinc-400 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 outline-none transition"
                        />
                        <x-report.field-error name="organisation_involved" />
                        <p x-show="fieldError('organisation_involved')" x-text="fieldError('organisation_involved')" style="display: none" class="mt-1 text-xs text-red-600 dark:text-red-400" role="alert"></p>
                    </div>
                </div>

                {{-- Evidence attachments --}}
                <div class="mb-5">
                    <label for="attachments" class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">
                        {{ __('Evidence') }}
                        <span class="text-xs font-normal text-zinc-400">{{ __('(optional — up to :count files, 2 MB each)', ['count' => config('pitovault.attachments.max_files')]) }}</span>
                    </label>
                    <x-report.evidence-picker id="attachments" disabled="uploading" :invalid="$errors->has('attachments') || $errors->has('attachments.*')" />

                    <template x-for="message in attachmentErrors()" :key="message">
                        <p class="mt-1 text-xs text-red-600 dark:text-red-400" x-text="message"></p>
                    </template>
                    <div class="mt-2 space-y-1 text-xs text-zinc-500 dark:text-zinc-400">
                        <p>{{ __('Photos (JPG, PNG, WEBP) or PDF documents. Files are encrypted as soon as they arrive.') }}</p>
                        <p>{{ __('Hidden photo details such as GPS location, phone model and the time taken are removed automatically.') }}</p>
                        <p class="text-amber-700 dark:text-amber-400">{{ __('PDFs can contain the author\'s name or computer account. Check the document properties before attaching one.') }}</p>
                    </div>
                    <x-report.field-error name="attachments" />
                    @foreach ($errors->get('attachments.*') as $messages)
                        <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $messages[0] }}</p>
                    @endforeach
                    @if ($errors->any())
                        <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">{{ __('For your security, attached files are not kept when the form is returned with a problem — please attach them again.') }}</p>
                    @endif
                </div>

                <div class="mb-2">
                    <label for="contact_hint" class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">
                        {{ __('Preferred contact method') }}
                        <span class="text-xs font-normal text-zinc-400">{{ __('(optional — for follow-up only)') }}</span>
                    </label>
                    <input
                        id="contact_hint"
                        name="contact_hint"
                        type="text"
                        maxlength="200"
                        value="{{ old('contact_hint') }}"
                        placeholder="{{ __('e.g. Signal username, encrypted email — never your real name') }}"
                        class="w-full rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-3.5 py-2.5 text-sm text-zinc-900 dark:text-zinc-100 placeholder:text-zinc-400 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 outline-none transition"
                    />
                    <p class="mt-1.5 text-xs text-zinc-400">
                        {{ __('Stored encrypted, visible only to investigators. Do not use identifying details.') }}
                    </p>
                    <x-report.field-error name="contact_hint" />
                    <p x-show="fieldError('contact_hint')" x-text="fieldError('contact_hint')" style="display: none" class="mt-1 text-xs text-red-600 dark:text-red-400" role="alert"></p>
                </div>

                <div class="mt-8 flex justify-between gap-3">
                    <flux:button type="button" variant="ghost" @click="prev()" icon="arrow-left">
                        {{ __('Back') }}
                    </flux:button>
                    <flux:button type="button" variant="primary" @click="next()" class="px-6" icon:trailing="arrow-right">
                        {{ __('Review report') }}
                    </flux:button>
                </div>
            </div>

            {{-- ──────────────────────────────────────────────────────────── --}}
            {{-- Step 3: Review & submit                                      --}}
            {{-- ──────────────────────────────────────────────────────────── --}}
            <div x-show="step === 3" x-transition.opacity>
                <x-report.step-header
                    :step="3"
                    :total="3"
                    title="{{ __('Review and submit') }}"
                    description="{{ __('Read through your report before submitting. Once submitted you cannot edit it.') }}"
                />

                <div x-show="step === 3 && reviewIdentityWarning()" style="display: none" role="status" class="mb-4 flex gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm dark:border-amber-800 dark:bg-amber-950/30">
                    <flux:icon.exclamation-triangle class="mt-0.5 size-5 shrink-0 text-amber-600 dark:text-amber-400" />
                    <p class="text-amber-800 dark:text-amber-300" x-text="step === 3 ? reviewIdentityWarning() : ''"></p>
                </div>

                {{-- Review card (reads live form values). "Edit" jumps back to the field. --}}
                @php
                    $reviewLabel = 'mt-0.5 w-28 shrink-0 text-xs font-semibold uppercase tracking-wider text-zinc-400';
                    $editLink = 'ml-auto shrink-0 rounded text-xs font-medium text-brand-700 hover:underline focus-visible:outline-2 focus-visible:outline-brand-500 dark:text-brand-300';
                @endphp
                <div class="mb-6 divide-y divide-zinc-100 dark:divide-zinc-800 rounded-xl border border-zinc-200 dark:border-zinc-700 overflow-hidden">
                    <div class="flex items-start gap-3 px-4 py-3 bg-zinc-50 dark:bg-zinc-800/50">
                        <span class="{{ $reviewLabel }}">{{ __('Category') }}</span>
                        <span class="text-sm text-zinc-800 dark:text-zinc-200 font-medium"
                              x-text="selectedCategory ? (categoryLabels[selectedCategory] ?? selectedCategory) : '—'"></span>
                        <button type="button" class="{{ $editLink }}" x-on:click="goTo(1)" x-bind:disabled="uploading">{{ __('Edit') }}<span class="sr-only"> {{ __('category') }}</span></button>
                    </div>
                    <div class="flex items-start gap-3 px-4 py-3">
                        <span class="{{ $reviewLabel }}">{{ __('Department') }}</span>
                        <span class="text-sm text-zinc-800 dark:text-zinc-200"
                              x-text="step === 3 ? departmentName() : ''"></span>
                        <button type="button" class="{{ $editLink }}" x-on:click="goTo(2, 'department_id')" x-bind:disabled="uploading">{{ __('Edit') }}<span class="sr-only"> {{ __('department') }}</span></button>
                    </div>
                    <div class="flex items-start gap-3 px-4 py-3 bg-zinc-50 dark:bg-zinc-800/50">
                        <span class="{{ $reviewLabel }}">{{ __('Subject') }}</span>
                        <span class="min-w-0 break-words text-sm text-zinc-800 dark:text-zinc-200"
                              x-text="step === 3 ? (document.getElementById('subject')?.value || '—') : ''"></span>
                        <button type="button" class="{{ $editLink }}" x-on:click="goTo(2, 'subject')" x-bind:disabled="uploading">{{ __('Edit') }}<span class="sr-only"> {{ __('subject') }}</span></button>
                    </div>
                    <div class="flex items-start gap-3 px-4 py-3">
                        <span class="{{ $reviewLabel }}">{{ __('Description') }}</span>
                        <div class="max-h-64 min-w-0 overflow-y-auto break-words text-sm text-zinc-800 dark:text-zinc-200 [&_li]:mt-0.5 [&_ol]:list-decimal [&_ol]:ps-5 [&_ul]:list-disc [&_ul]:ps-5 [&>*+*]:mt-2"
                             x-html="step === 3 ? (richTextFormat.toHtml(body) || '—') : ''"></div>
                        <button type="button" class="{{ $editLink }}" x-on:click="goTo(2, 'body')" x-bind:disabled="uploading">{{ __('Edit') }}<span class="sr-only"> {{ __('description') }}</span></button>
                    </div>
                    <div class="flex items-start gap-3 px-4 py-3 bg-zinc-50 dark:bg-zinc-800/50">
                        <span class="{{ $reviewLabel }}">{{ __('When') }}</span>
                        <span class="text-sm text-zinc-800 dark:text-zinc-200"
                              x-text="incidentDateText() ?? t.notGiven"></span>
                        <button type="button" class="{{ $editLink }}" x-on:click="goTo(2, 'incident_year')" x-bind:disabled="uploading">{{ __('Edit') }}<span class="sr-only"> {{ __('date of incident') }}</span></button>
                    </div>
                    <div class="flex items-start gap-3 px-4 py-3">
                        <span class="{{ $reviewLabel }}">{{ __('Place') }}</span>
                        <span class="min-w-0 break-words text-sm text-zinc-800 dark:text-zinc-200"
                              x-text="step === 3 ? fieldValue('incident_location') : ''"></span>
                        <button type="button" class="{{ $editLink }}" x-on:click="goTo(2, 'incident_location')" x-bind:disabled="uploading">{{ __('Edit') }}<span class="sr-only"> {{ __('specific place') }}</span></button>
                    </div>
                    <div class="flex items-start gap-3 px-4 py-3 bg-zinc-50 dark:bg-zinc-800/50">
                        <span class="{{ $reviewLabel }}">{{ __('Involved') }}</span>
                        <span class="min-w-0 break-words text-sm text-zinc-800 dark:text-zinc-200"
                              x-text="step === 3 ? fieldValue('organisation_involved') : ''"></span>
                        <button type="button" class="{{ $editLink }}" x-on:click="goTo(2, 'organisation_involved')" x-bind:disabled="uploading">{{ __('Edit') }}<span class="sr-only"> {{ __('person or office involved') }}</span></button>
                    </div>
                    <div class="flex items-start gap-3 px-4 py-3">
                        <span class="{{ $reviewLabel }}">{{ __('Evidence') }}</span>
                        <span x-show="!files.length" class="text-sm text-zinc-800 dark:text-zinc-200">{{ __('None') }}</span>
                        <ul x-show="files.length" style="display: none" class="flex min-w-0 flex-wrap gap-3">
                            <template x-for="(entry, index) in files" :key="'review-' + entry.file.name + index">
                                <li>
                                    <button type="button" x-on:click="preview(index)" class="flex items-center gap-2 rounded text-left hover:underline focus-visible:outline-2 focus-visible:outline-brand-500" :aria-label="t.previewFile.replace(':name', entry.file.name)">
                                        <template x-if="entry.isImage">
                                            <img :src="entry.previewUrl" alt="" class="size-10 rounded object-cover ring-1 ring-zinc-200 dark:ring-zinc-700" />
                                        </template>
                                        <template x-if="!entry.isImage">
                                            <flux:icon.document-text class="size-6 text-red-500/80" />
                                        </template>
                                        <span class="max-w-40 truncate text-sm text-zinc-800 dark:text-zinc-200" x-text="entry.file.name"></span>
                                    </button>
                                </li>
                            </template>
                        </ul>
                        <button type="button" class="{{ $editLink }}" x-on:click="goTo(2, 'attachments')" x-bind:disabled="uploading">{{ __('Edit') }}<span class="sr-only"> {{ __('evidence') }}</span></button>
                    </div>
                    <div class="flex items-start gap-3 px-4 py-3 bg-zinc-50 dark:bg-zinc-800/50">
                        <span class="{{ $reviewLabel }}">{{ __('Contact') }}</span>
                        <span class="min-w-0 break-words text-sm text-zinc-800 dark:text-zinc-200"
                              x-text="step === 3 ? fieldValue('contact_hint') : ''"></span>
                        <button type="button" class="{{ $editLink }}" x-on:click="goTo(2, 'contact_hint')" x-bind:disabled="uploading">{{ __('Edit') }}<span class="sr-only"> {{ __('contact method') }}</span></button>
                    </div>
                </div>

                {{-- Privacy notice --}}
                <div class="mb-6 flex gap-3 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800 p-4">
                    <flux:icon.lock-closed class="mt-0.5 size-5 shrink-0 text-amber-600 dark:text-amber-400" />
                    <div class="text-sm">
                        <p class="font-medium text-amber-800 dark:text-amber-300">{{ __('Your anonymity is protected') }}</p>
                        <p class="mt-0.5 text-amber-700 dark:text-amber-400">
                            {{ __('We do not log IP addresses or browser fingerprints. No personal data is collected unless you voluntarily provided a contact method.') }}
                        </p>
                    </div>
                </div>

                {{-- Upload progress --}}
                <div x-show="uploading" style="display: none" class="mb-6" role="status" aria-live="polite">
                    <div class="mb-1.5 flex justify-between text-sm">
                        <span class="font-medium text-zinc-700 dark:text-zinc-300"
                              x-text="uploadPercent < 100 ? (files.length ? t.uploadingFiles : t.sendingReport) : t.encrypting"></span>
                        <span class="tabular-nums text-zinc-500 dark:text-zinc-400" x-text="uploadPercent + '%'"></span>
                    </div>
                    <div class="h-2 overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-700">
                        <div class="h-full rounded-full bg-brand-600 transition-all duration-200"
                             :class="uploadPercent === 100 && 'animate-pulse'"
                             :style="'width: ' + uploadPercent + '%'"></div>
                    </div>
                </div>

                <p x-show="submitError" x-text="submitError" style="display: none" class="mb-4 text-sm text-red-600 dark:text-red-400" role="alert"></p>

                <div x-show="waitingForConnection" style="display: none" role="status" class="mb-4 rounded-xl border border-gold-300 bg-gold-50 p-4 text-sm dark:border-gold-800 dark:bg-gold-900/30">
                    <p class="font-semibold text-gold-900 dark:text-gold-100">{{ __('You\'re offline. Your report will be sent when your connection returns.') }}</p>
                    <p class="mt-1 text-gold-800 dark:text-gold-200">
                        {{ __('Keep this page open. Your report is only held in this page, not saved on your device, so closing or reloading the page will lose it.') }}
                    </p>
                    <button type="button" @click="cancelWaiting()" class="mt-3 text-sm font-semibold text-gold-900 underline underline-offset-4 hover:no-underline dark:text-gold-100">
                        {{ __('Cancel and keep editing') }}
                    </button>
                </div>

                <div class="flex justify-between gap-3">
                    <flux:button type="button" variant="ghost" @click="prev()" icon="arrow-left" x-bind:disabled="uploading || waitingForConnection">
                        {{ __('Back') }}
                    </flux:button>
                    <flux:button type="submit" variant="primary" class="px-6" icon="paper-airplane" x-bind:disabled="uploading || waitingForConnection">
                        <span x-text="uploading ? @js(__('Submitting…')) : (waitingForConnection ? @js(__('Waiting for connection…')) : @js(__('Submit report')))">{{ __('Submit report') }}</span>
                    </flux:button>
                </div>
            </div>

        </div>

        <x-report.file-preview-dialog note="Preview only. This file has not been sent yet." />

        <x-report.quick-exit />

        <p class="mt-6 text-center text-xs text-zinc-400 dark:text-zinc-600">
            @if (config('pitovault.policy_url'))
                {!! __('Reports are handled confidentially under our :policy.', [
                    'policy' => '<a href="'.e(config('pitovault.policy_url')).'" target="_blank" rel="noopener noreferrer" class="underline hover:text-zinc-600 dark:hover:text-zinc-400">'.e(__('Whistleblower Policy')).'</a>',
                ]) !!}
            @else
                {{ __('Reports are handled confidentially.') }}
            @endif
            {{ __('Retaliation against reporters is prohibited.') }}
        </p>
        @if (config('pitovault.outside_contact'))
            <p class="mt-2 text-center text-xs text-zinc-500 dark:text-zinc-400" data-outside-contact>
                {{ __('Prefer to report outside the organisation?') }} {{ config('pitovault.outside_contact') }}
            </p>
        @endif

    </form>
</div>

</x-layouts::public>
