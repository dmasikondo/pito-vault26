<?php

namespace Database\Seeders;

use App\Actions\Reports\AutoAssignReport;
use App\Actions\Reports\SendReportMessage;
use App\Actions\Reports\StoreReportAttachment;
use App\Enums\ReportCategoryEnum;
use App\Enums\ReportStatusEnum;
use App\Models\Department;
use App\Models\Report;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Made-up cases for local demos and the help-site screenshots.
 *
 * Builds two supervisor teams from the DemoStaffSeeder accounts, then creates
 * eight invented reports and replays their case history (assignment, status
 * changes, notes, messages) through the normal workflow methods, with the clock set back
 * so the history spans the last few weeks. Every record is sealed in the
 * integrity chain as it would be in real use.
 *
 * Runs only in local or testing environments and only on a database with no
 * reports, so it never mixes invented cases with real ones.
 */
class DemoReportSeeder extends Seeder
{
    /**
     * Team members for each demo supervisor. The last two demo investigators
     * are left without a supervisor, to show that state on the Teams page.
     *
     * @var array<string, list<string>>
     */
    public const TEAMS = [
        'Chipo Mutasa' => ['Tendai Moyo', 'Tatenda Chikwanha', 'Kudakwashe Mhlanga', 'Tinashe Dube', 'Tafadzwa Mapfumo'],
        'Farai Ndlovu' => ['Rudo Ncube', 'Nyasha Sibanda', 'Rutendo Makoni', 'Vimbai Chirwa', 'Chiedza Nyathi'],
    ];

    public const REPORT_COUNT = 8;

    private SendReportMessage $sendMessage;

    /** @var array<string, User> */
    private array $staff = [];

    public function run(StoreReportAttachment $storeAttachment, SendReportMessage $sendMessage): void
    {
        $this->sendMessage = $sendMessage;

        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Demo reports are only seeded in local or testing environments.');
        }

        if (Report::withTrashed()->exists()) {
            $this->command?->warn('Reports already exist, so no demo reports were added. Use an empty database for demo data.');

            return;
        }

        $this->call(DemoStaffSeeder::class);
        $this->loadStaff();
        $this->formTeams();

        try {
            $this->seedReports($storeAttachment);
        } finally {
            Date::setTestNow();
        }

        $this->command?->info(self::REPORT_COUNT.' demo reports seeded.');
    }

    private function loadStaff(): void
    {
        $names = [...DemoStaffSeeder::SUPERVISORS, ...DemoStaffSeeder::INVESTIGATORS];

        foreach ($names as [$firstName, $lastName]) {
            $this->staff["{$firstName} {$lastName}"] = User::query()
                ->where('email', strtolower("{$firstName}.{$lastName}@pitovault.test"))
                ->firstOrFail();
        }
    }

    private function formTeams(): void
    {
        foreach (self::TEAMS as $supervisor => $members) {
            foreach ($members as $member) {
                $this->staff[$member]->update(['supervisor_id' => $this->staff[$supervisor]->id]);
            }
        }
    }

    private function seedReports(StoreReportAttachment $storeAttachment): void
    {
        $quotes = $this->report(25, [
            'subject' => 'Quotes for workshop tools appear to be inflated',
            'body' => 'Three quotations for the new workshop tools were submitted in October. Two of the suppliers share the same address and phone number, and all three prices are well above what the same tools cost in town. The order was approved within a day without the usual committee meeting.',
            'category' => ReportCategoryEnum::PROCUREMENT_FRAUD,
            'department' => 'Administration',
            'incident_location' => 'Main workshop',
            'incident_date' => $this->monthsAgo(2),
            'contact_hint' => 'Signal: @quiet.reporter',
            'priority' => 3,
        ]);
        $this->at(25, fn () => $storeAttachment->handle($quotes, $this->demoImage()));
        $this->autoAssign($quotes, 'Tendai Moyo');

        $hostel = $this->report(24, [
            'subject' => 'Hostel rooms allocated to relatives first',
            'body' => 'At the start of term, rooms in Block C were given to relatives of the hostel office staff before the published waiting list was used. Students at the top of the list were told no rooms were left.',
            'category' => ReportCategoryEnum::NEPOTISM,
            'department' => 'Central Maintenance',
            'incident_location' => 'Block C hostel office',
            'incident_date' => $this->monthsAgo(3),
        ]);
        $this->autoAssign($hostel, 'Tinashe Dube');

        $this->at(23, fn () => $hostel->transitionTo(ReportStatusEnum::RECEIVED, $this->staff['Tinashe Dube']));
        $this->at(23, fn () => $quotes->transitionTo(ReportStatusEnum::RECEIVED, $this->staff['Tendai Moyo'], 'Marked as received when first opened.'));
        $this->at(22, fn () => $quotes->addNote('Read the report and checked the details against the records we hold.', $this->staff['Tendai Moyo']));
        $this->at(20, fn () => $hostel->transitionTo(ReportStatusEnum::UNDER_REVIEW, $this->staff['Tinashe Dube']));

        $exam = $this->report(19, [
            'subject' => 'Exam paper shared before the mid-term test',
            'body' => 'Copies of the mid-term accounting paper were being passed around on a class group two days before the test. The questions matched the real paper exactly.',
            'category' => ReportCategoryEnum::ACADEMIC_MISCONDUCT,
            'department' => 'Applied Arts',
            'incident_date' => $this->monthsAgo(1),
        ]);
        $this->autoAssign($exam, 'Tendai Moyo');

        $this->at(18, fn () => $quotes->transitionTo(ReportStatusEnum::UNDER_REVIEW, $this->staff['Tendai Moyo']));
        $this->at(17, fn () => $exam->transitionTo(ReportStatusEnum::RECEIVED, $this->staff['Tendai Moyo']));
        $this->at(16, fn () => $quotes->transitionTo(ReportStatusEnum::INVESTIGATING, $this->staff['Tendai Moyo']));
        $this->at(16, fn () => $quotes->addNote('Requested the purchase file and supplier registration documents from the procurement office.', $this->staff['Tendai Moyo']));
        $this->at(15, fn () => $hostel->transitionTo(ReportStatusEnum::INVESTIGATING, $this->staff['Tinashe Dube']));
        $this->at(14, fn () => $exam->transitionTo(ReportStatusEnum::UNDER_REVIEW, $this->staff['Tendai Moyo']));

        $overtime = $this->report(12, [
            'subject' => 'Overtime claimed for hours not worked',
            'body' => 'Overtime sheets for the weekend of the open day list hours for staff who were not on campus. The same sheets were signed off without the gate register being checked.',
            'category' => ReportCategoryEnum::FRAUD,
            'department' => 'Finance',
            'incident_date' => $this->monthsAgo(1),
        ]);
        $this->autoAssign($overtime, 'Rudo Ncube');
        $this->at(11, fn () => $overtime->transitionTo(ReportStatusEnum::RECEIVED, $this->staff['Rudo Ncube']));

        $vehicle = $this->report(9, [
            'subject' => 'College vehicle used for private trips at weekends',
            'body' => 'The college pickup truck leaves campus most Friday evenings and comes back on Monday morning. The trip log shows no official journeys on those weekends.',
            'category' => ReportCategoryEnum::MISUSE_OF_FUNDS,
            'department' => 'Automotive Engineering',
            'incident_location' => 'Vehicle yard',
            'incident_date' => $this->monthsAgo(1).' (ongoing)',
        ]);
        $this->autoAssign($vehicle, 'Kudakwashe Mhlanga');

        $transcript = $this->report(8, [
            'subject' => 'Payment asked for to release a transcript',
            'body' => 'A clerk said my transcript would only be ready in time for my job application if I paid an extra fee in cash. No receipt was offered and the fee is not on the published fee schedule.',
            'category' => ReportCategoryEnum::CORRUPTION,
            'department' => 'Commerce',
            'incident_date' => $this->monthsAgo(0),
        ]);
        $this->autoAssign($transcript, 'Tendai Moyo');

        // Left unassigned, to show a case waiting for someone to pick it up.
        $this->report(7, [
            'subject' => 'Fire exit in the hostel block kept locked',
            'body' => 'The ground-floor fire exit next to the canteen kitchen has been chained shut for several weeks. Staff say it stops deliveries going missing.',
            'category' => ReportCategoryEnum::HEALTH_AND_SAFETY,
            'department' => 'Canteen',
            'incident_location' => 'Canteen kitchen, ground floor',
            'incident_date' => $this->monthsAgo(0).' (ongoing)',
        ]);

        $this->at(7, fn () => $transcript->transitionTo(ReportStatusEnum::RECEIVED, $this->staff['Tendai Moyo']));
        $this->at(7, fn () => $vehicle->transitionTo(ReportStatusEnum::RECEIVED, $this->staff['Kudakwashe Mhlanga']));
        $this->at(7, fn () => $hostel->transitionTo(ReportStatusEnum::RESOLVED, $this->staff['Tinashe Dube'], 'Rooms reallocated from the waiting list and the hostel office staff given a written warning.'));
        $this->at(6, fn () => $transcript->changePriority(3, $this->staff['Chipo Mutasa']));
        $this->at(6, fn () => $transcript->transitionTo(ReportStatusEnum::UNDER_REVIEW, $this->staff['Tendai Moyo']));
        $this->at(6, fn () => $overtime->transitionTo(ReportStatusEnum::CLOSED, $this->staff['Farai Ndlovu'], 'Duplicate of an earlier report about the same overtime claims.'));
        $this->at(4, fn () => $transcript->transitionTo(ReportStatusEnum::INVESTIGATING, $this->staff['Tendai Moyo']));

        $this->at(15, fn () => $this->sendMessage->fromStaff($quotes, $this->staff['Tendai Moyo'], 'Thank you for this report. Do you remember which two suppliers shared an address?'));
        $this->at(13, fn () => $this->sendMessage->fromReporter($quotes, 'Yes. Both quotations had the same street address at the top, and the phone numbers were the same.', (string) Str::uuid()));
        $this->at(12, fn () => $this->sendMessage->fromStaff($quotes, $this->staff['Tendai Moyo'], 'That helps. We have asked for the supplier registration records. You do not need to do anything else for now.'));
        $this->at(5, fn () => $this->sendMessage->fromStaff($transcript, $this->staff['Tendai Moyo'], 'Were you told how much to pay, and was anything put in writing?'));
        $this->at(2, fn () => $this->sendMessage->fromReporter($transcript, 'I was told 20 dollars in cash. Nothing was written down, but the fee was mentioned in front of other students.', (string) Str::uuid()));

        $attendance = $this->report(3, [
            'subject' => 'Attendance registers signed for absent staff',
            'body' => 'Lecturers who were away on a trip were marked present in the staff attendance register for the whole week, so their leave days were not used.',
            'category' => ReportCategoryEnum::OTHER,
            'department' => 'Construction Engineering',
            'incident_date' => $this->monthsAgo(0),
        ]);
        $this->autoAssign($attendance, 'Chiedza Nyathi');
        $this->at(2, fn () => $attendance->transitionTo(ReportStatusEnum::RECEIVED, $this->staff['Chiedza Nyathi']));
    }

    /**
     * Create a report as if it had been submitted the given number of days ago.
     *
     * @param  array{subject: string, body: string, category: ReportCategoryEnum, department: string, incident_date: string, incident_location?: string, contact_hint?: string, priority?: int}  $details
     */
    private function report(int $daysAgo, array $details): Report
    {
        return $this->at($daysAgo, fn (): Report => Report::create([
            'subject' => $details['subject'],
            'body' => $details['body'],
            'category' => $details['category'],
            'department_id' => Department::where('name', $details['department'])->value('id'),
            'incident_date' => $details['incident_date'],
            'incident_location' => $details['incident_location'] ?? null,
            'contact_hint' => $details['contact_hint'] ?? null,
            'priority' => $details['priority'] ?? $details['category']->defaultPriority(),
        ]));
    }

    /**
     * Assign the case as automatic assignment would, at the moment it was submitted.
     */
    private function autoAssign(Report $report, string $investigator): void
    {
        Date::setTestNow($report->created_at);

        try {
            $report->assignTo($this->staff[$investigator], actor: null, reason: AutoAssignReport::REASON);
        } finally {
            Date::setTestNow();
        }
    }

    /**
     * Run the callback with the clock set to the given number of days ago.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    private function at(int $daysAgo, callable $callback): mixed
    {
        Date::setTestNow(Carbon::now()->subDays($daysAgo)->subHour());

        try {
            return $callback();
        } finally {
            Date::setTestNow();
        }
    }

    private function monthsAgo(int $months): string
    {
        return Carbon::now()->startOfMonth()->subMonths($months)->format('F Y');
    }

    /**
     * A small plain image used as demo evidence.
     */
    private function demoImage(): UploadedFile
    {
        $image = imagecreatetruecolor(160, 120);
        imagefill($image, 0, 0, imagecolorallocate($image, 213, 239, 247));
        imagefilledrectangle($image, 20, 30, 140, 90, imagecolorallocate($image, 37, 150, 190));

        $path = tempnam(sys_get_temp_dir(), 'demo-evidence');
        imagepng($image, $path);
        imagedestroy($image);

        return new UploadedFile($path, 'evidence.png', 'image/png', test: true);
    }
}
