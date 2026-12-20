<?php

namespace App\Http\Requests;

use App\Enums\ReportCategoryEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\Validator;

class StoreReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Submission is open to everyone — no auth required.
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'category' => ['required', Rule::enum(ReportCategoryEnum::class)],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')],
            'subject' => ['required', 'string', 'min:10', 'max:200'],
            'body' => ['required', 'string', 'min:50', 'max:10000'],
            'incident_year' => ['nullable', Rule::in(['earlier', ...array_map('strval', self::incidentYears())])],
            'incident_month' => ['nullable', 'integer', 'between:1,12', Rule::prohibitedIf(fn (): bool => ! in_array((int) $this->input('incident_year'), self::incidentYears(), true))],
            'incident_ongoing' => ['nullable', 'boolean'],
            'incident_location' => ['nullable', 'string', 'max:200'],
            'organisation_involved' => ['nullable', 'string', 'max:200'],
            'contact_hint' => ['nullable', 'string', 'max:200'],
            ...self::attachmentRules(),
        ];
    }

    /**
     * Also used for files a reporter sends later with a message.
     *
     * @return array<string, mixed>
     */
    public static function attachmentRules(): array
    {
        return [
            'attachments' => ['nullable', 'array', 'max:'.config('pitovault.attachments.max_files')],
            'attachments.*' => [
                File::types(['jpg', 'jpeg', 'png', 'webp', 'pdf'])
                    ->max(config('pitovault.attachments.max_kilobytes')),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'category.required' => __('Please select a report category.'),
            'department_id.exists' => __('Please choose a department from the list.'),
            'subject.required' => __('A brief subject line is required.'),
            'subject.min' => __('The subject must be at least 10 characters.'),
            'body.required' => __('Please describe the incident.'),
            'body.min' => __('Please provide more detail (at least 50 characters).'),
            'incident_year.in' => __('Please choose a year from the list.'),
            'incident_month.between' => __('Please choose a month from the list.'),
            'incident_month.prohibited' => __('Choose a year before choosing a month.'),
            'attachments.max' => __('You can attach at most :max files.'),
            'attachments.*.mimes' => __('Each file must be a photo (JPG, PNG or WEBP) or a PDF.'),
            'attachments.*.mimetypes' => __('Each file must be a photo (JPG, PNG or WEBP) or a PDF.'),
            'attachments.*.max' => __('Each file must be 2 MB or smaller.'),
        ];
    }

    /**
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $year = (int) $this->input('incident_year');
                $month = (int) $this->input('incident_month');
                $now = Date::now();

                if ($year === $now->year && $month > $now->month) {
                    $validator->errors()->add('incident_month', __('The incident date can\'t be in the future.'));
                }
            },
        ];
    }

    /**
     * The years a reporter can pick for the incident, newest first. Anything
     * older is chosen as "Earlier".
     *
     * @return array<int, int>
     */
    public static function incidentYears(): array
    {
        $currentYear = Date::now()->year;

        return range($currentYear, $currentYear - 9);
    }

    /**
     * The approximate incident date as stored on the report, e.g. "March 2026",
     * "2025", "Before 2017" or "March 2026 (ongoing)". Only a month and year
     * are asked for, never a day, so the date is harder to trace to a reporter.
     * It is stored in English whatever language the reporter used, because
     * staff read it.
     */
    public function incidentDate(): ?string
    {
        $year = $this->validated('incident_year');
        $month = $this->validated('incident_month');
        $isOngoing = (bool) $this->validated('incident_ongoing');

        $when = match (true) {
            $year === 'earlier' => 'Before '.min(self::incidentYears()),
            filled($year) && filled($month) => Date::create((int) $year, (int) $month)->format('F Y'),
            filled($year) => (string) $year,
            default => null,
        };

        return match (true) {
            $when !== null && $isOngoing => "{$when} (ongoing)",
            $isOngoing => 'Ongoing',
            default => $when,
        };
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'attachments.*' => __('attachment'),
        ];
    }
}
